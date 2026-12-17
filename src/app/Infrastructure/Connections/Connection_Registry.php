<?php
declare( strict_types=1 );

// phpcs:disable WordPress.DB.PreparedSQL -- Every query below runs through $wpdb->prepare() with placeholders; the only interpolated token is table() (= $wpdb->prefix . 'uap_connections'), never user input.
namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Events\Dtos\Connection_Changed;

/**
 * CRUD surface over `uap_connections` — the plugin's per-site registry
 * of Automator Platform connections (both `legacy_*` v2 rows and `v3`
 * rows; the `platform_version` field discriminates).
 *
 * `connection_signature` (MVP Contract G, walked back to Laravel reality
 * 2026-04-29) is the platform-issued opaque static auth token the plugin
 * echoes verbatim on every /v3/* request body. Stored alongside
 * `connection_id`; nullable for `legacy_*` v2 rows that haven't been
 * promoted yet. Plugin treats it as opaque — never mints, never verifies.
 *
 * No `credentials_encrypted` field — platform owns the vault
 * (`Identity.credentials`); the plugin never duplicates token storage
 * post-lift. Pre-lift legacy credentials live in their original
 * `wp_options` home until P16 Path B (G.7) wipes them on upgrade.
 *
 * Disconnect is a HARD DELETE (G.6 + G.9), made only once the platform
 * has disconnected the connection or says it is gone (Disconnect_Service).
 * The platform keeps its record, marked disconnected, and reactivates it
 * when the same vendor account is authorized again.
 *
 * `metadata` is plaintext JSON (workspace_id, team_name, scope arrays
 * for the reconnect UI) — non-secret per G.2 ("no credentials in
 * registry").
 *
 * Every write that changes what an app's calls go through announces it on
 * the `connection_changed` event once it is done (everything but a row's
 * last-used time), so what the site keeps read through the app's connections
 * follows ({@see \Uncanny_Automator\App\Infrastructure\Cache\Picker_Cache_Trips}).
 *
 * @since 8.0.0
 */
final class Connection_Registry {

	/**
	 * How many times a status mark reads and merges a row's metadata again
	 * when another write changed it between the read and the write
	 * ({@see self::update_status_with_metadata()}).
	 *
	 * @since 8.3.0
	 */
	private const MERGE_ATTEMPTS = 5;

	/**
	 * @return string Fully-prefixed table name.
	 */
	private function table(): string {

		global $wpdb;
		return $wpdb->prefix . 'uap_connections';
	}

	/**
	 * Persist a new connection. UNIQUE constraints on `connection_id`
	 * and `(integration, identity_id)` reject duplicates; this method
	 * returns 0 in that case so callers can distinguish from a real
	 * insert id.
	 *
	 * Setting `is_default=true` demotes all other rows for the same
	 * integration to `is_default=0`, in one unit with the insert: when the
	 * row is not stored, no row or default has changed.
	 *
	 * @param array{
	 *   connection_id: string,
	 *   connection_signature?: string|null,
	 *   integration: string,
	 *   identity_id?: string|null,
	 *   platform_version?: string,
	 *   label?: string|null,
	 *   metadata?: array<string, mixed>,
	 *   status?: string,
	 *   is_default?: bool,
	 *   last_used_at?: string|null
	 * } $row
	 *
	 * @return int Insert ID on success, 0 on constraint violation.
	 */
	public function store( array $row ): int {

		return $this->store_replacing( 0, $row );
	}

	/**
	 * Persist a connection in place of a row the site holds: the row is deleted, the other defaults demoted and the
	 * new row inserted in one unit ({@see self::in_one_unit()}). When the new row is not stored the old row and every
	 * default are exactly as they were. The unique keys on `connection_id` and `(integration, identity_id)` forbid
	 * two rows for one account, so the old row can only go in the same unit as the insert.
	 *
	 * @since 8.3.0
	 *
	 * @param int                 $replaced_id The row replaced; 0 for none ({@see self::store()}).
	 * @param array<string,mixed> $row         The new row, as {@see self::store()} takes it.
	 *
	 * @return int Insert ID on success, 0 when the row was not stored (and nothing changed).
	 */
	public function store_replacing( int $replaced_id, array $row ): int {

		global $wpdb;

		$now  = current_time( 'mysql', true );
		$data = array(
			'connection_id'        => (string) $row['connection_id'],
			'connection_signature' => isset( $row['connection_signature'] ) && '' !== (string) $row['connection_signature']
				? (string) $row['connection_signature']
				: null,
			'identity_id'          => isset( $row['identity_id'] ) && '' !== (string) $row['identity_id']
				? (string) $row['identity_id']
				: null,
			'integration'          => strtolower( (string) $row['integration'] ),
			'label'                => isset( $row['label'] ) ? (string) $row['label'] : null,
			'platform_version'     => isset( $row['platform_version'] )
				? (string) $row['platform_version']
				: Connection::PLATFORM_VERSION_V2,
			'metadata'             => isset( $row['metadata'] ) && is_array( $row['metadata'] )
				? (string) wp_json_encode( $row['metadata'] )
				: null,
			'status'               => isset( $row['status'] ) ? (string) $row['status'] : Connection::STATUS_ACTIVE,
			'is_default'           => ! empty( $row['is_default'] ) ? 1 : 0,
			'created_at'           => $now,
			'updated_at'           => $now,
			'last_used_at'         => $row['last_used_at'] ?? null,
		);

		$replaced = 0 < $replaced_id ? $this->identify( $replaced_id ) : null;

		// One replacement of an integration's rows at a time: the end state read back below is only this one's.
		$lock = $this->lock_integration( $data['integration'] );
		if ( null === $lock ) {
			return 0;
		}

		try {
			$id = $this->replace_locked( $replaced_id, $data );
		} finally {
			$this->release( $lock );
		}

		if ( 0 < $id ) {
			// Announced after the lock is released: a listener never runs holding it.
			if ( null !== $replaced ) {
				$this->announce( $replaced['integration'], $replaced['connection_id'] );
			}

			$this->announce( $data['integration'], $data['connection_id'] );
		}

		return $id;
	}

	/**
	 * {@see self::store_replacing()} under the integration's lock.
	 *
	 * @param int                 $replaced_id The row replaced; 0 for none.
	 * @param array<string,mixed> $data        The new row.
	 *
	 * @return int The new row's id; 0 when it was not stored and nothing changed.
	 */
	private function replace_locked( int $replaced_id, array $data ): int {

		global $wpdb;

		$before = $this->snapshot( $replaced_id, $data['integration'] );
		if ( null === $before ) {
			// A row the database did not answer for is not an absent one: nothing is written.
			return 0;
		}
		$id = 0;

		$stored = $this->in_one_unit(
			function () use ( $wpdb, $data, $replaced_id, &$id ): bool {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table write.
				if ( 0 < $replaced_id && false === $wpdb->delete( $this->table(), array( 'id' => $replaced_id ), array( '%d' ) ) ) {
					return false;
				}
				if ( 1 === $data['is_default'] && ! $this->demote_other_defaults( $data['integration'], 0 ) ) {
					return false;
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table write.
				if ( false === $wpdb->insert( $this->table(), $data ) ) {
					return false;
				}
				$id = (int) $wpdb->insert_id;

				return 0 < $id;
			}
		);

		// wpdb reconnects and replays the query that failed when MySQL drops the connection, on a new session: the
		// transaction's earlier writes are rolled back and a replayed COMMIT succeeds on an empty one. So the unit's
		// end state is read back, not trusted: the row is there, no other default stands beside it, and the replaced
		// row is gone. Anything else is put back as it was.
		if ( ! $stored || ! $this->holds_replacement( $id, $data, $replaced_id ) ) {
			$this->restore( $id, $before, $data['integration'] );

			return 0;
		}

		return $id;
	}
	/**
	 * The integration's active default row, of either platform version, or
	 * null ({@see lookup_default()} says why).
	 *
	 * @param string $integration The integration.
	 * @return Connection|null
	 */
	public function get_default( string $integration ): ?Connection {

		return $this->lookup_default( $integration )->active_connection();
	}

	/**
	 * Resolve the integration's default connection, and when none resolves,
	 * say why ({@see Default_Connection_Lookup}).
	 *
	 * Fails closed while a site copy is mid-quarantine. The inherited rows may
	 * still be `active` for the brief window before quarantine_all()
	 * neutralizes them, but a copy must never resolve one and dispatch as the
	 * site it was cloned from. The block engages BEFORE registration and lifts
	 * only once the inherited rows are quarantined — see
	 * {@see Copy_Quarantine_State}.
	 *
	 * When no active default resolves, one more read finds why: the
	 * integration's default account in a status that resolves nothing —
	 * switched off, or needing the account connected again. With no default
	 * account at all the answer is "none", whatever other rows the integration
	 * holds: they are not the account recipes use, and nothing makes one of
	 * them the default by itself ({@see quarantine_all()}). A read the database
	 * did not answer is a failed lookup, never "no connection".
	 *
	 * The answer is about the default row whatever its platform version; a
	 * `/v3` reader reads it through
	 * {@see Default_Connection_Lookup::for_v3_dispatch()}, where a pre-lift
	 * legacy (`/v2`) default is no `/v3` connection.
	 *
	 * @since 8.0.0
	 *
	 * @param string $integration The integration slug.
	 *
	 * @return Default_Connection_Lookup
	 */
	public function lookup_default( string $integration ): Default_Connection_Lookup {

		global $wpdb;

		if ( ( new Copy_Quarantine_State() )->is_blocking() ) {
			return Default_Connection_Lookup::rechecking();
		}

		$integration = strtolower( $integration );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$default = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE integration = %s AND is_default = 1 AND status = %s LIMIT 1",
				$integration,
				Connection::STATUS_ACTIVE
			),
			ARRAY_A
		);
		if ( '' !== (string) $wpdb->last_error ) {
			return Default_Connection_Lookup::lookup_failed();
		}
		if ( is_array( $default ) ) {
			$row = $this->hydrate( $default );

			// A login a newer one replaced never acts for the site, default or not.
			return ( new Superseded_Connections() )->is_superseded( $row )
				? $this->lookup_without_default( $integration )
				: Default_Connection_Lookup::found( $row );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$explaining = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table()} WHERE integration = %s AND is_default = 1 AND status IN (%s, %s, %s, %s) ORDER BY id ASC LIMIT 1",
				$integration,
				Connection::STATUS_QUARANTINED,
				Connection::STATUS_REQUIRES_REAUTH,
				Connection::STATUS_EXPIRED,
				Connection::STATUS_REVOKED
			),
			ARRAY_A
		);
		if ( '' !== (string) $wpdb->last_error ) {
			return Default_Connection_Lookup::lookup_failed();
		}
		if ( ! is_array( $explaining ) ) {
			return $this->lookup_without_default( $integration );
		}

		$row = $this->hydrate( $explaining );
		if ( ( new Superseded_Connections() )->is_superseded( $row ) ) {
			return $this->lookup_without_default( $integration );
		}

		return $row->is_quarantined()
			? Default_Connection_Lookup::switched_off( $row )
			: Default_Connection_Lookup::inactive( $row );
	}
	/**
	 * No default row, active or explaining: the app's active `/v3` accounts
	 * are there to choose from, or there is none. A login a newer one
	 * replaced ({@see Superseded_Connections}) is no account to choose.
	 *
	 * @since 8.0.0
	 *
	 * @param string $integration The integration slug, lower case.
	 *
	 * @return Default_Connection_Lookup
	 */
	private function lookup_without_default( string $integration ): Default_Connection_Lookup {

		global $wpdb;

		$superseded = ( new Superseded_Connections() )->ids( $integration );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$choosable = (int) $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- not_in_ids() adds one %d per superseded id; the spread supplies them.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->table()} WHERE integration = %s AND status = %s AND platform_version = %s" . $this->not_in_ids( $superseded, 'id' ),
				$integration,
				Connection::STATUS_ACTIVE,
				Connection::PLATFORM_VERSION_V3,
				...$superseded
			)
		);
		if ( '' !== (string) $wpdb->last_error ) {
			return Default_Connection_Lookup::lookup_failed();
		}

		return 0 < $choosable ? Default_Connection_Lookup::unchosen() : Default_Connection_Lookup::none();
	}

	/**
	 * Whether this site holds a platform (`/v3`) connection, in any status. A
	 * read the database did not answer counts as yes: it is never taken to
	 * mean the site uses no app.
	 *
	 * @since 8.1.1
	 *
	 * @return bool
	 */
	public function may_hold_platform_connections(): bool {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$this->table()} WHERE platform_version = %s LIMIT 1",
				Connection::PLATFORM_VERSION_V3
			)
		);

		return null !== $found || '' !== (string) $wpdb->last_error;
	}

	/**
	 * Get by connection id.
	 *
	 * @param string $connection_id The connection ID.
	 * @return Connection|null
	 */
	public function get_by_connection_id( string $connection_id ): ?Connection {

		return $this->find_one( 'connection_id = %s', array( $connection_id ) );
	}

	/**
	 * Get by platform connection ID, telling a row that is not there from a
	 * read the database did not answer. {@see self::get_by_connection_id()}
	 * returns null for both; a caller that acts on "no row" (drops work) reads
	 * here, so a transient database error is never taken as an answer.
	 *
	 * @since 8.2.0
	 *
	 * @param string $connection_id The connection ID.
	 *
	 * @return Connection|null Null when the read succeeded and found no row.
	 *
	 * @throws Registry_Read_Failed_Exception When the database does not answer.
	 */
	public function read_by_connection_id( string $connection_id ): ?Connection {

		return $this->find_one( 'connection_id = %s', array( $connection_id ), true );
	}

	/**
	 * Re-auth idempotency lookup: when an OAuth callback returns a
	 * platform-issued identity_id we already have a row for, the caller
	 * resolves to that row and updates it in place rather than INSERTing
	 * a duplicate.
	 */
	public function get_by_identity( string $integration, string $identity_id ): ?Connection {

		return $this->find_one(
			'integration = %s AND identity_id = %s',
			array( strtolower( $integration ), $identity_id )
		);
	}
	/**
	 * The app's row for an account, telling a row that is not there from a
	 * read the database did not answer ({@see self::get_by_identity()}
	 * returns null for both).
	 *
	 * @since 8.3.0
	 *
	 * @param string $integration The integration slug.
	 * @param string $identity_id The platform's account id.
	 *
	 * @return Connection|null Null when the read succeeded and found no row.
	 *
	 * @throws Registry_Read_Failed_Exception When the database does not answer.
	 */
	public function read_by_identity( string $integration, string $identity_id ): ?Connection {

		return $this->find_one(
			'integration = %s AND identity_id = %s',
			array( strtolower( $integration ), $identity_id ),
			true
		);
	}

	/**
	 * Get by id.
	 *
	 * @param int $id The row ID.
	 * @return Connection|null
	 */
	public function get_by_id( int $id ): ?Connection {

		return $this->find_one( 'id = %d', array( $id ) );
	}

	/**
	 * @param string $integration
	 * @param bool   $active_only
	 * @return array<int, Connection>
	 */
	public function list_for_integration( string $integration, bool $active_only = true ): array {

		global $wpdb;

		$integration = strtolower( $integration );

		if ( $active_only ) {
			$prepared = $wpdb->prepare(
				'SELECT * FROM `' . esc_sql( $this->table() ) . '` WHERE integration = %s AND status = %s ORDER BY is_default DESC, id ASC',
				$integration,
				Connection::STATUS_ACTIVE
			);
		} else {
			$prepared = $wpdb->prepare(
				'SELECT * FROM `' . esc_sql( $this->table() ) . '` WHERE integration = %s ORDER BY is_default DESC, id ASC',
				$integration
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$rows = $wpdb->get_results( $prepared, ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( $this, 'hydrate' ), $rows );
	}

	/**
	 * Promote `$id` to default within its integration, demoting any
	 * currently-default row.
	 *
	 * @return void
	 */
	public function set_default( string $integration, int $id ): void {

		global $wpdb;

		$normalized = strtolower( $integration );
		$this->demote_other_defaults( $normalized, $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		$updated = $wpdb->update(
			$this->table(),
			array(
				'is_default' => 1,
				'updated_at' => current_time( 'mysql', true ),
			),
			array(
				'id'          => $id,
				'integration' => $normalized,
			),
			array( '%d', '%s' ),
			array( '%d', '%s' )
		);

		if ( false !== $updated ) {
			$this->announce_row( $id );
		}
	}

	/**
	 * Make the one connection of every app that has exactly one the default
	 * (Saad, 29 Oct): with one account there is nothing to choose. An app with
	 * two or more and no default is left for the admin; this never chooses
	 * among them. The row keeps its status, so a sole switched-off default
	 * still stops recipes visibly.
	 *
	 * Called once at the end of a write that changes how many connections an
	 * app has (a sync or repair, a disconnect), never per row: mid-way through
	 * a batch an app can hold one row that the batch then joins with another.
	 *
	 * A login a newer one replaced ({@see Superseded_Connections}) is never
	 * made the default: disconnecting the login kept must not put the one it
	 * replaced back in use while the platform still holds it.
	 *
	 * @since 8.0.0
	 *
	 * @return int How many rows became their app's default.
	 */
	public function default_sole_connections(): int {

		global $wpdb;

		$superseded = ( new Superseded_Connections() )->ids();

		// The apps the update can change, read first: the update itself names none.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$sole = $wpdb->get_col( "SELECT integration FROM {$this->table()} GROUP BY integration HAVING COUNT(*) = 1 AND MAX(is_default) = 0" );

		// The derived table is read in full before the update, so the same
		// table can be both read and written.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		$updated = $wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- not_in_ids() adds one %d per superseded id; the spread supplies them.
			$wpdb->prepare(
				"UPDATE {$this->table()} AS c
				INNER JOIN ( SELECT integration FROM {$this->table()} GROUP BY integration HAVING COUNT(*) = 1 AND MAX(is_default) = 0 ) AS sole ON sole.integration = c.integration
				SET c.is_default = 1, c.updated_at = %s
				WHERE 1 = 1" . $this->not_in_ids( $superseded, 'c.id' ),
				current_time( 'mysql', true ),
				...$superseded
			)
		);

		if ( false === $updated ) {
			return 0;
		}

		if ( 0 < (int) $updated ) {
			foreach ( (array) $sole as $integration ) {
				$this->announce( (string) $integration, '' );
			}
		}

		return (int) $updated;
	}

	/**
	 * Mark a connection as requiring reauth (e.g. platform returned
	 * SCOPE_INSUFFICIENT). The required + current scope arrays are
	 * persisted into `metadata` so the reconnect UI can render the diff.
	 *
	 * Per MVP G.5 the scope arrays are first-class arguments — callers
	 * MUST pass them rather than smuggling via a generic `$metadata`
	 * hash, so the discriminator is unambiguous.
	 *
	 * @param array<int, string> $required_scopes
	 * @param array<int, string> $current_scopes
	 *
	 * @return bool Whether the database took the write.
	 */
	public function mark_requires_reauth( int $id, array $required_scopes = array(), array $current_scopes = array() ): bool {

		return $this->announced(
			$id,
			$this->update_status_with_metadata(
				$id,
				Connection::STATUS_REQUIRES_REAUTH,
				array(
					'required_scopes' => array_values( $required_scopes ),
					'granted_scopes'  => array_values( $current_scopes ),
				)
			)
		);
	}

	/**
	 * Mark a connection as expired (vendor refresh-token expired, etc.).
	 * Row is preserved; status flips so dispatch routes to reconnect UX.
	 *
	 * @return bool Whether the database took the write.
	 */
	public function mark_expired( int $id ): bool {

		return $this->announced( $id, $this->update_status( $id, Connection::STATUS_EXPIRED ) );
	}

	/**
	 * Mark a connection the platform no longer holds: it refused a call made
	 * with the row, and its list names neither the connection nor an active
	 * one for the same account (flow spec §9.3). The row is preserved with its
	 * default flag and stops resolving; its metadata says why, so every later
	 * step tells the customer to connect the app again.
	 *
	 * @since 8.0.0
	 *
	 * @param int $id The row.
	 *
	 * @return bool Whether the database took the write.
	 */
	public function mark_not_on_platform( int $id ): bool {

		return $this->announced( $id, $this->update_status_with_metadata( $id, Connection::STATUS_EXPIRED, array( Connection::METADATA_NOT_ON_PLATFORM => true ) ) );
	}

	/**
	 * Mark a connection as revoked: the vendor refused its account (an
	 * IDENTITY_REVOKED answer, or a connection the platform holds down as
	 * `revoked_at_vendor`). The row records when, in the same write
	 * ({@see Connection::METADATA_REVOKED_AT}), keeping the rest of its
	 * metadata as the row holds it at the write, a sync's rebind landing
	 * meanwhile included. Per the Phase G error-mapping table, callers should also
	 * invalidate the G.8 account-info transient for this connection_id.
	 *
	 * @param int      $id         The row.
	 * @param int|null $revoked_at When it was revoked, a unix time: now when not given (a row already down
	 *                             gives when it went down).
	 *
	 * @return bool Whether the database took the write.
	 */
	public function mark_revoked( int $id, ?int $revoked_at = null ): bool {

		return $this->announced( $id, $this->update_status_with_metadata( $id, Connection::STATUS_REVOKED, array( Connection::METADATA_REVOKED_AT => $revoked_at ?? time() ) ) );
	}

	/**
	 * Quarantine every resolvable connection on this site.
	 *
	 * For the site-copy path. A cloned WordPress database brings the source
	 * site's `uap_connections` rows with it, but the platform registers the
	 * copy as a brand-new site with no bindings. Left alone, the two sides
	 * disagree: the plugin keeps resolving an active default connection that
	 * belongs to the ORIGINAL site, so actions either authorize as the wrong
	 * tenant or fail — while the UI has told the user the copy starts with no
	 * app connections.
	 *
	 * Uses the distinct {@see Connection::STATUS_QUARANTINED}, NOT `revoked`:
	 * `revoked` means the remote credential is no longer valid, but a copied
	 * connection may still be perfectly valid for the ORIGINAL site — so
	 * `revoked` would give a misleading UI and the wrong recovery. Each row is
	 * stamped `quarantine_reason=site_copy` (existing metadata preserved) so the
	 * reconnect UI can explain why. Rows already in a terminal-bad state
	 * (`quarantined`, `revoked`) are left as they are — they cannot resolve
	 * anyway and their status still carries meaning.
	 *
	 * Quarantine rather than delete: the rows stay visible so the user can see
	 * what was inherited and reconnect deliberately (reconnect binds a NEW
	 * connection), and nothing that pins a `connection_id` dangles.
	 *
	 * The default flag is left as it is. Which account an integration's
	 * recipes act on is the user's choice, and switching a row off does not
	 * change it — the same holds for every other status a row can take
	 * (`requires_reauth`, `expired`, `revoked`). A switched-off default
	 * resolves nothing, so recipes stop and say why
	 * ({@see lookup_default()}); and when the row is switched back on — an
	 * attachment or a connection sync rewrites it in place — it is the default
	 * again in that same write. No step ever has to pick an account, so none
	 * can pick another one.
	 *
	 * MUST be called only AFTER a fresh registration succeeds. Clearing first
	 * would make a transient platform failure destructive — the site would
	 * lose its connections and still be bound to the original.
	 *
	 * Fail-LOUD on any DB error. A SELECT error is NOT read as "no rows", and a
	 * failed row UPDATE is NOT counted as success — either throws a
	 * {@see Quarantine_Failed_Exception} so {@see
	 * Platform_Site_Registration::register_as_copy()} stays fail-closed instead
	 * of lifting the block over connections that were never neutralized.
	 *
	 * The sweep is NOT wrapped in an explicit transaction: it is idempotent (the
	 * status filter skips already-quarantined rows), so a mid-set UPDATE failure
	 * throws, leaves the block engaged, and the next attempt simply resumes on
	 * the rows that are still resolvable. A partially quarantined set is
	 * therefore self-healing — and an explicit `START TRANSACTION`/`COMMIT` here
	 * would wrongly commit any transaction the caller already holds (WP's own
	 * test harness wraps each test in one, and a future caller could too).
	 *
	 * @return int Rows quarantined.
	 *
	 * @throws Quarantine_Failed_Exception When a SELECT or UPDATE errors.
	 */
	public function quarantine_all(): int {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, integration, connection_id, metadata FROM {$this->table()} WHERE status NOT IN (%s, %s)",
				Connection::STATUS_QUARANTINED,
				Connection::STATUS_REVOKED
			),
			ARRAY_A
		);

		// An errored SELECT sets last_error and can return null/empty — that
		// is a FAILURE, never "nothing to quarantine".
		if ( '' !== (string) $wpdb->last_error ) {
			throw new Quarantine_Failed_Exception(
				esc_html( sprintf( 'Quarantine SELECT failed: %s', $wpdb->last_error ) )
			);
		}

		if ( ! is_array( $rows ) || array() === $rows ) {
			return 0;
		}

		$now   = current_time( 'mysql', true );
		$count = 0;
		foreach ( $rows as $row ) {

			// Merge, don't clobber: a quarantined row keeps its workspace /
			// account metadata so the reconnect UI can still name what was
			// inherited; only the reason key is added.
			$metadata = array();
			if ( ! empty( $row['metadata'] ) ) {
				$decoded = json_decode( (string) $row['metadata'], true );
				if ( is_array( $decoded ) ) {
					$metadata = $decoded;
				}
			}
			$metadata['quarantine_reason'] = 'site_copy';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
			$updated = $wpdb->update(
				$this->table(),
				array(
					'status'     => Connection::STATUS_QUARANTINED,
					'metadata'   => (string) wp_json_encode( $metadata ),
					'updated_at' => $now,
				),
				array( 'id' => (int) $row['id'] ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);

			// update() returns false ONLY on a query error (0 rows affected
			// is int 0, and updated_at always changes so a match never yields
			// 0). A failed UPDATE aborts the whole set — a silently skipped
			// row would stay active and resolvable under the new site. The
			// rows already quarantined this pass stay quarantined (safe), and
			// the caller stays fail-closed until a later retry finishes the set.
			if ( false === $updated ) {
				throw new Quarantine_Failed_Exception(
					esc_html( sprintf( 'Quarantine UPDATE failed for row %d: %s', (int) $row['id'], (string) $wpdb->last_error ) )
				);
			}
			++$count;

			$this->announce( (string) $row['integration'], (string) $row['connection_id'] );
		}

		return $count;
	}

	/**
	 * Promote a `legacy_*` v2 row to a fresh /v3 row in place
	 * (MVP plan G.7, Contract H §"v3 promotion envelope").
	 *
	 * Called when the platform's response carries `upgraded_connection_id`
	 * + `upgraded_connection_signature` + `upgraded_identity_id` (P16
	 * Path B — scope-unchanged promotion). Plugin updates the existing
	 * row in place rather than INSERTing a new one so any pinning to
	 * `connection_id` (future multi-connection UX) doesn't dangle.
	 *
	 * Idempotent at the call level: if the row's `platform_version` is
	 * already `v3` the upgrade returns early — covers the case where the
	 * platform re-emits the envelope on a stale-cached request after
	 * the row has already been upgraded.
	 *
	 * @param int    $id                       Local row ID (from get_by_connection_id).
	 * @param string $new_connection_id        Platform-issued post-promotion connection_id.
	 * @param string $new_connection_signature Platform-issued post-promotion signature.
	 * @param string $new_identity_id          Platform-issued post-promotion identity_id.
	 *
	 * @return void
	 */
	public function upgrade_legacy_to_v3(
		int $id,
		string $new_connection_id,
		string $new_connection_signature,
		string $new_identity_id
	): void {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		$updated = $wpdb->update(
			$this->table(),
			array(
				'connection_id'        => $new_connection_id,
				'connection_signature' => $new_connection_signature,
				'identity_id'          => $new_identity_id,
				'platform_version'     => Connection::PLATFORM_VERSION_V3,
				'updated_at'           => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false !== $updated ) {
			$this->announce_row( $id );
		}
	}
	/**
	 * Touch last used.
	 *
	 * @param int $id The ID.
	 */
	public function touch_last_used( int $id ): void {

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		$wpdb->update(
			$this->table(),
			array( 'last_used_at' => current_time( 'mysql', true ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * HARD delete — disconnect drops the row entirely (MVP G.6 + G.9).
	 * The platform keeps its own disconnected record; the plugin doesn't track it.
	 */
	public function delete( int $id ): void {

		global $wpdb;

		// Read before it goes: the announcement names the row's app.
		$row = $this->identify( $id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		$deleted = $wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );

		if ( null !== $row && 0 < (int) $deleted ) {
			$this->announce( $row['integration'], $row['connection_id'] );
		}
	}

	/**
	 * Every row in one status, oldest first.
	 *
	 * @since 8.0.0
	 *
	 * @param string $status One of the Connection::STATUS_* constants.
	 *
	 * @return array<int, Connection>
	 *
	 * @throws Registry_Read_Failed_Exception When the database does not answer.
	 */
	public function list_by_status( string $status ): array {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$this->table()} WHERE status = %s ORDER BY id ASC", $status ),
			ARRAY_A
		);

		if ( '' !== (string) $wpdb->last_error ) {
			throw new Registry_Read_Failed_Exception( esc_html( sprintf( 'Reading %s connections failed: %s', $status, $wpdb->last_error ) ) );
		}

		return is_array( $rows ) ? array_map( array( $this, 'hydrate' ), $rows ) : array();
	}

	/**
	 * Rewrite a row's platform binding in place — the connection it uses, the
	 * signature that proves it, the account it is for, its status and its
	 * metadata — keeping the row's id, integration, label and default flag.
	 * Used where the platform says what the row should be: an attachment
	 * (bind-existing) or a connection sync. Keeping the flag is what makes a
	 * row switched back on its integration's default exactly when it was
	 * before, in this one write; neither caller ever chooses a default.
	 *
	 * @since 8.0.0
	 *
	 * @param int                  $id                   Local row id.
	 * @param string               $connection_id        The platform connection id.
	 * @param string               $connection_signature Its current signature.
	 * @param string               $identity_id          The platform identity (the account).
	 * @param string               $status               One of the Connection::STATUS_* constants.
	 * @param array<string, mixed> $metadata             The row's whole metadata, replacing what it held.
	 *
	 * @return bool False when the write failed — a database error, or a
	 *              UNIQUE collision with another row.
	 */
	public function bind( int $id, string $connection_id, string $connection_signature, string $identity_id, string $status, array $metadata ): bool {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		$updated = $wpdb->update(
			$this->table(),
			array(
				'connection_id'        => $connection_id,
				'connection_signature' => $connection_signature,
				'identity_id'          => '' !== $identity_id ? $identity_id : null,
				'status'               => $status,
				'metadata'             => (string) wp_json_encode( $metadata ),
				'updated_at'           => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%s', '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		return $this->announced( $id, false !== $updated );
	}

	/**
	 * Hand an identity over to `$row` from the row of its app that holds it,
	 * for a row with no trigger-intent journal to carry (the site is not
	 * registered, or the row has no identity yet; with a journal,
	 * `Trigger_Intent_Store::rebind_identity()` makes the same handover). The
	 * holder retires, not on the platform, and gives the identity up; then
	 * `$row` takes it, and the holder's default flag when it had it (G10). One
	 * transaction, so no other session sees both rows or neither holding the
	 * identity; inside a caller's transaction it nests in a savepoint and leaves
	 * that transaction open.
	 *
	 * The holder is read under a lock, exactly as the handover names it, so the
	 * metadata it keeps is what it held; `$row` is fenced on the connection and
	 * identity it was read with.
	 *
	 * @since 8.3.0
	 *
	 * @param Connection        $row         The row taking the identity, as read.
	 * @param string            $identity_id The identity it takes.
	 * @param Identity_Handover $handover    The row that holds it.
	 *
	 * @return bool True once both are written; false, with neither written, when
	 *              the holder no longer holds the identity as named, `$row`
	 *              changed meanwhile, or the database refused.
	 *
	 * @throws \InvalidArgumentException When the handover is not another row of `$row`'s app giving up `$identity_id`.
	 */
	public function hand_over_identity( Connection $row, string $identity_id, Identity_Handover $handover ): bool {

		if ( $handover->local_id() === $row->id() || $handover->integration() !== $row->integration() || $handover->identity_id() !== $identity_id ) {
			throw new \InvalidArgumentException( 'A handover gives the identity up from another row of the same app.' );
		}

		$nested = $this->in_caller_transaction();

		if ( null === $nested || ! $this->begin_handover( $nested ) ) {
			return false;
		}

		$done = false;

		try {
			$done = $this->write_handover( $row, $identity_id, $handover ) && $this->end_handover( $nested );

			if ( $done ) {
				$this->announce( $row->integration(), $row->connection_id() );
			}

			return $done;
		} finally {
			if ( ! $done ) {
				$this->undo_handover( $nested );
			}
		}
	}

	/**
	 * Drop the row of a connection the platform replaced with `$kept`'s, for
	 * the same app and account (a list entry's `replaces_connection_id`): the
	 * replaced row goes, and its default flag, when it had it, passes to
	 * `$kept`, so recipes keep acting on the same account. One transaction,
	 * so no other session sees the app with neither default or both rows
	 * default; inside a caller's transaction it nests in a savepoint and
	 * leaves that transaction open.
	 *
	 * The replaced row is read under a lock, exactly as it was read, so the
	 * flag it passes on is the one it held.
	 *
	 * @since 8.3.0
	 *
	 * @param Connection $replaced The row of the replaced connection, as read.
	 * @param Connection $kept     The row of the connection that replaced it.
	 *
	 * @return bool True once the replaced row is gone, also when another writer took it first; false, with nothing
	 *              written, when the database refused.
	 *
	 * @throws \InvalidArgumentException When the two are not two rows of one app.
	 */
	public function drop_replaced( Connection $replaced, Connection $kept ): bool {

		if ( $replaced->id() === $kept->id() || $replaced->integration() !== $kept->integration() ) {
			throw new \InvalidArgumentException( 'A replaced connection is dropped for another row of the same app.' );
		}

		$nested = $this->in_caller_transaction();

		if ( null === $nested || ! $this->begin_handover( $nested ) ) {
			return false;
		}

		$done = false;

		try {
			$done = $this->write_drop( $replaced, $kept ) && $this->end_handover( $nested );

			if ( $done ) {
				$this->announce( $kept->integration(), $kept->connection_id() );
			}

			return $done;
		} finally {
			if ( ! $done ) {
				$this->undo_handover( $nested );
			}
		}
	}

	/**
	 * Replace a row's whole metadata bag. Callers read the row, change the
	 * keys they own and write the result back.
	 *
	 * @since 8.0.0
	 *
	 * @param int                  $id       Local row id.
	 * @param array<string, mixed> $metadata The metadata to store.
	 *
	 * @return bool False when the write failed.
	 */
	public function replace_metadata( int $id, array $metadata ): bool {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		$updated = $wpdb->update(
			$this->table(),
			array(
				'metadata'   => (string) wp_json_encode( $metadata ),
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return $this->announced( $id, false !== $updated );
	}

	// ── private ──

	/**
	 * Announce a row's write when it took.
	 *
	 * @param int  $id   The row.
	 * @param bool $took Whether the write took.
	 *
	 * @return bool Whether the write took.
	 */
	private function announced( int $id, bool $took ): bool {

		if ( $took ) {
			$this->announce_row( $id );
		}

		return $took;
	}

	/**
	 * Announce a write to a row, read by its id. A row gone meanwhile was announced by what removed it.
	 *
	 * @param int $id The row.
	 *
	 * @return void
	 */
	private function announce_row( int $id ): void {

		$row = $this->identify( $id );

		if ( null !== $row ) {
			$this->announce( $row['integration'], $row['connection_id'] );
		}
	}

	/**
	 * Announce that an app's connections changed (`connection_changed`).
	 *
	 * @param string $integration   The app.
	 * @param string $connection_id The connection, '' for the app's connections as a set.
	 *
	 * @return void
	 */
	private function announce( string $integration, string $connection_id ): void {

		if ( '' === $integration ) {
			return;
		}

		Dispatcher::dispatch( 'connection_changed', new Connection_Changed( $integration, $connection_id ) );
	}

	/**
	 * A row's app and connection, or null when the row is gone.
	 *
	 * @param int $id The row.
	 *
	 * @return array{integration: string, connection_id: string}|null
	 */
	private function identify( int $id ): ?array {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT integration, connection_id FROM {$this->table()} WHERE id = %d", $id ), ARRAY_A );

		if ( ! is_array( $row ) ) {
			return null;
		}

		return array(
			'integration'   => (string) $row['integration'],
			'connection_id' => (string) $row['connection_id'],
		);
	}

	/**
	 * Whether a caller's transaction is open: a savepoint outside one is
	 * ignored, and releasing it then reports that it does not exist.
	 *
	 * @return bool|null Null when the database answered neither.
	 */
	private function in_caller_transaction(): ?bool {

		global $wpdb;

		$errors = $wpdb->suppress_errors( true );

		try {
			if ( false === $wpdb->query( 'SAVEPOINT automator_identity_handover_probe' ) ) {
				return null;
			}

			return false !== $wpdb->query( 'RELEASE SAVEPOINT automator_identity_handover_probe' );
		} finally {
			$wpdb->suppress_errors( $errors );
		}
	}

	/**
	 * Open the handover's transaction, or its savepoint inside a caller's.
	 *
	 * @param bool $nested Whether a caller's transaction is open.
	 *
	 * @return bool Whether the database opened it.
	 */
	private function begin_handover( bool $nested ): bool {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
		return false !== ( $nested ? $wpdb->query( 'SAVEPOINT automator_identity_handover' ) : $wpdb->query( 'START TRANSACTION' ) );
	}

	/**
	 * Commit the handover, or release its savepoint.
	 *
	 * @param bool $nested Whether a caller's transaction is open.
	 *
	 * @return bool Whether the database took it.
	 */
	private function end_handover( bool $nested ): bool {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
		return false !== ( $nested ? $wpdb->query( 'RELEASE SAVEPOINT automator_identity_handover' ) : $wpdb->query( 'COMMIT' ) );
	}

	/**
	 * Roll the handover back, leaving a caller's transaction as it was.
	 *
	 * @param bool $nested Whether a caller's transaction is open.
	 *
	 * @return void
	 */
	private function undo_handover( bool $nested ): void {

		global $wpdb;

		if ( $nested ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
			$wpdb->query( 'ROLLBACK TO SAVEPOINT automator_identity_handover' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
			$wpdb->query( 'RELEASE SAVEPOINT automator_identity_handover' );
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction control.
		$wpdb->query( 'ROLLBACK' );
	}

	/**
	 * The handover's writes, inside its transaction: the holder, locked, gives
	 * the identity up, then the row takes it.
	 *
	 * @param Connection        $row         The row taking the identity, as read.
	 * @param string            $identity_id The identity it takes.
	 * @param Identity_Handover $handover    The row that holds it.
	 *
	 * @return bool Whether both rows were written as named.
	 */
	private function write_handover( Connection $row, string $identity_id, Identity_Handover $handover ): bool {

		global $wpdb;

		$now = current_time( 'mysql', true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; a locking read inside the handover's transaction.
		$holder = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT is_default, metadata FROM {$this->table()} WHERE id = %d AND BINARY integration = BINARY %s AND BINARY connection_id = BINARY %s AND BINARY identity_id = BINARY %s AND platform_version = %s FOR UPDATE",
				$handover->local_id(),
				$handover->integration(),
				$handover->connection_id(),
				$handover->identity_id(),
				Connection::PLATFORM_VERSION_V3
			),
			ARRAY_A
		);

		if ( '' !== (string) $wpdb->last_error || ! is_array( $holder ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		$retired = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table()} SET identity_id = NULL, status = %s, metadata = %s, is_default = 0, updated_at = %s WHERE id = %d",
				$handover->retired_status(),
				$handover->retired_metadata( isset( $holder['metadata'] ) ? (string) $holder['metadata'] : null ),
				$now,
				$handover->local_id()
			)
		);

		if ( 1 !== $retired ) {
			return false;
		}

		$takes_default = '1' === (string) $holder['is_default'] ? 1 : 0;

		if ( '' === (string) $row->identity_id() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
			$moved = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$this->table()} SET identity_id = %s, is_default = GREATEST(is_default, %d), updated_at = %s WHERE id = %d AND BINARY integration = BINARY %s AND BINARY connection_id = BINARY %s AND identity_id IS NULL",
					$identity_id,
					$takes_default,
					$now,
					$row->id(),
					$row->integration(),
					$row->connection_id()
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
			$moved = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$this->table()} SET identity_id = %s, is_default = GREATEST(is_default, %d), updated_at = %s WHERE id = %d AND BINARY integration = BINARY %s AND BINARY connection_id = BINARY %s AND BINARY identity_id = BINARY %s",
					$identity_id,
					$takes_default,
					$now,
					$row->id(),
					$row->integration(),
					$row->connection_id(),
					(string) $row->identity_id()
				)
			);
		}

		return 1 === $moved;
	}

	/**
	 * The drop's writes, inside its transaction: the replaced row, locked as
	 * it was read, passes its default flag to the kept row, then goes.
	 *
	 * @param Connection $replaced The row of the replaced connection, as read.
	 * @param Connection $kept     The row of the connection that replaced it.
	 *
	 * @return bool Whether every write was taken; true too when the replaced row was already gone.
	 */
	private function write_drop( Connection $replaced, Connection $kept ): bool {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; a locking read inside the drop's transaction.
		$held = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT is_default FROM {$this->table()} WHERE id = %d AND BINARY integration = BINARY %s AND BINARY connection_id = BINARY %s FOR UPDATE",
				$replaced->id(),
				$replaced->integration(),
				$replaced->connection_id()
			)
		);

		if ( '' !== (string) $wpdb->last_error ) {
			return false;
		}

		if ( null === $held ) {
			return true;
		}

		if ( '1' === (string) $held ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
			$promoted = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$this->table()} SET is_default = 1, updated_at = %s WHERE id = %d AND BINARY integration = BINARY %s",
					current_time( 'mysql', true ),
					$kept->id(),
					$kept->integration()
				)
			);

			// The kept row must take it, or the app would be left with no default.
			if ( 1 !== $promoted ) {
				return false;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		$dropped = $wpdb->query( $wpdb->prepare( "DELETE FROM {$this->table()} WHERE id = %d", $replaced->id() ) );

		return 1 === $dropped;
	}

	/**
	 * ` AND {column} NOT IN (%d, …)` for the ids given, or '' for none: the
	 * caller passes the ids to prepare() after its own arguments.
	 *
	 * @since 8.3.0
	 *
	 * @param int[]  $ids    The row ids left out.
	 * @param string $column The id column, as the query names it.
	 *
	 * @return string
	 */
	private function not_in_ids( array $ids, string $column ): string {

		if ( array() === $ids ) {
			return '';
		}

		return ' AND ' . $column . ' NOT IN (' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')';
	}

	/**
	 * @param string              $where
	 * @param array<int, scalar> $args
	 * @param bool                $strict Throw when the database does not answer, instead of returning null.
	 *
	 * @return Connection|null
	 *
	 * @throws Registry_Read_Failed_Exception When `$strict` and the database does not answer.
	 */
	private function find_one( string $where, array $args, bool $strict = false ): ?Connection {

		global $wpdb;

		$sql = 'SELECT * FROM `' . esc_sql( $this->table() ) . "` WHERE {$where} LIMIT 1";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; live state read, must not be cached. $where is a literal fragment from this class's own callers, never user input.
		$row = $wpdb->get_row( $wpdb->prepare( $sql, ...$args ), ARRAY_A );

		if ( $strict && '' !== (string) $wpdb->last_error ) {
			throw new Registry_Read_Failed_Exception( esc_html( sprintf( 'Reading the connection failed: %s', $wpdb->last_error ) ) );
		}

		return is_array( $row ) ? $this->hydrate( $row ) : null;
	}

	/**
	 * @param array<string, mixed> $row
	 *
	 * @return Connection
	 */
	private function hydrate( array $row ): Connection {

		$metadata = array();
		if ( ! empty( $row['metadata'] ) ) {
			$decoded = json_decode( (string) $row['metadata'], true );
			if ( is_array( $decoded ) ) {
				$metadata = $decoded;
			}
		}

		return new Connection(
			(int) ( $row['id'] ?? 0 ),
			(string) ( $row['connection_id'] ?? '' ),
			isset( $row['connection_signature'] ) && '' !== (string) $row['connection_signature']
				? (string) $row['connection_signature']
				: null,
			isset( $row['identity_id'] ) && '' !== (string) $row['identity_id']
				? (string) $row['identity_id']
				: null,
			(string) ( $row['integration'] ?? '' ),
			isset( $row['label'] ) ? (string) $row['label'] : null,
			(string) ( $row['platform_version'] ?? Connection::PLATFORM_VERSION_V2 ),
			$metadata,
			(string) ( $row['status'] ?? Connection::STATUS_ACTIVE ),
			(bool) ( $row['is_default'] ?? false ),
			(string) ( $row['created_at'] ?? '' ),
			(string) ( $row['updated_at'] ?? '' ),
			isset( $row['last_used_at'] ) ? (string) $row['last_used_at'] : null
		);
	}
	/**
	 * Demote other defaults.
	 *
	 * @param string $integration The integration.
	 * @param int $except_id The ID.
	 */
	private function demote_other_defaults( string $integration, int $except_id ): bool {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		return false !== $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->table()} SET is_default = 0, updated_at = %s WHERE integration = %s AND is_default = 1 AND id <> %d",
				current_time( 'mysql', true ),
				strtolower( $integration ),
				$except_id
			)
		);
	}

	/**
	 * Take the lock that serializes replacements of one integration's rows.
	 *
	 * @param string $integration The integration.
	 *
	 * @return string|null The lock's name; null when another replacement held it too long.
	 */
	private function lock_integration( string $integration ): ?string {

		global $wpdb;

		$lock = 'automator_conn_' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->prefix . ':' . $integration ), 0, 32 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A mutex must be taken on the database itself, never cached.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, 5 ) ) ? $lock : null;
	}

	/**
	 * @param string $lock The lock {@see self::lock_integration()} took.
	 *
	 * @return void
	 */
	private function release( string $lock ): void {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the mutex taken above.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}

	/**
	 * What {@see self::store_replacing()} can put back: the replaced row as stored, and the integration's default rows.
	 *
	 * @param int    $replaced_id The row replaced; 0 for none.
	 * @param string $integration The integration.
	 *
	 * @return array{row: array<string,mixed>|null, defaults: int[]}|null Null when the database did not answer: nothing may be replaced.
	 */
	private function snapshot( int $replaced_id, string $integration ): ?array {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, read or written on the database itself.
		$row = 0 < $replaced_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $replaced_id ), ARRAY_A ) : null;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, read or written on the database itself.
		$defaults = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$this->table()} WHERE integration = %s AND is_default = 1", $integration ) );

		if ( '' !== (string) $wpdb->last_error || ( 0 < $replaced_id && ! is_array( $row ) ) ) {
			return null;
		}

		return array(
			'row'      => is_array( $row ) ? $row : null,
			'defaults' => array_map( 'intval', is_array( $defaults ) ? $defaults : array() ),
		);
	}

	/**
	 * Whether the database holds the new row as the only default, and not the row it replaced.
	 *
	 * @param int                 $id          The new row's id.
	 * @param array<string,mixed> $data        The new row.
	 * @param int                 $replaced_id The row replaced; 0 for none.
	 *
	 * @return bool
	 */
	private function holds_replacement( int $id, array $data, int $replaced_id ): bool {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, read or written on the database itself.
		if ( null === $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->table()} WHERE id = %d AND connection_id = %s", $id, $data['connection_id'] ) ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, read or written on the database itself.
		if ( 0 < $replaced_id && null !== $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->table()} WHERE id = %d", $replaced_id ) ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, read or written on the database itself.
		if ( 1 === $data['is_default'] && '0' !== (string) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$this->table()} WHERE integration = %s AND is_default = 1 AND id <> %d", $data['integration'], $id ) ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Put the table back as {@see self::snapshot()} saw it: the new row gone, the replaced row back (if it was taken),
	 * the default rows default again. Each step is safe to run when the unit already rolled back.
	 *
	 * @param int                                              $id          The new row's id; 0 when none was inserted.
	 * @param array{row: array<string,mixed>|null, defaults: int[]} $before      The snapshot.
	 * @param string                                           $integration The integration.
	 *
	 * @return void
	 */
	private function restore( int $id, array $before, string $integration ): void {

		global $wpdb;

		if ( 0 < $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, read or written on the database itself.
			$wpdb->delete( $this->table(), array( 'id' => $id ), array( '%d' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, read or written on the database itself.
		if ( null !== $before['row'] && null === $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$this->table()} WHERE id = %d", (int) $before['row']['id'] ) ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, read or written on the database itself.
			$wpdb->insert( $this->table(), $before['row'] );
		}
		if ( array() !== $before['defaults'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, read or written on the database itself.
			$wpdb->query( $wpdb->prepare( "UPDATE {$this->table()} SET is_default = 1 WHERE integration = %s AND id IN (" . implode( ',', array_map( 'intval', $before['defaults'] ) ) . ')', $integration ) );
		}
	}

	/**
	 * Run writes to the connections table as one unit: all kept, or none. A transaction, or a savepoint inside the
	 * caller's own (a START there would commit it).
	 *
	 * @param callable(): bool $work The writes; false (or a throw) undoes them.
	 *
	 * @return bool Whether the writes were kept.
	 */
	private function in_one_unit( callable $work ): bool {

		global $wpdb;

		$savepoint = 'automator_connections_' . bin2hex( random_bytes( 8 ) );
		// SAVEPOINT is ignored outside a transaction, and its RELEASE then fails: probe without START committing a caller's transaction.
		$errors = $wpdb->suppress_errors( true );
		try {
			$nested = false !== $wpdb->query( 'SAVEPOINT ' . $savepoint ) && false !== $wpdb->query( 'RELEASE SAVEPOINT ' . $savepoint );
		} finally {
			$wpdb->suppress_errors( $errors );
		}

		if ( false === $wpdb->query( $nested ? 'SAVEPOINT ' . $savepoint : 'START TRANSACTION' ) ) {
			return false;
		}

		$kept = false;
		try {
			if ( $work() ) {
				$kept = false !== $wpdb->query( $nested ? 'RELEASE SAVEPOINT ' . $savepoint : 'COMMIT' );
			}
		} finally {
			if ( ! $kept ) {
				$wpdb->query( $nested ? 'ROLLBACK TO SAVEPOINT ' . $savepoint : 'ROLLBACK' );
				if ( $nested ) {
					$wpdb->query( 'RELEASE SAVEPOINT ' . $savepoint );
				}
			}
		}

		return $kept;
	}
	/**
	 * Update status.
	 *
	 * @param int $id The ID.
	 * @param string $status The status.
	 *
	 * @return bool Whether the database took the write.
	 */
	private function update_status( int $id, string $status ): bool {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write.
		return false !== $wpdb->update(
			$this->table(),
			array(
				'status'     => $status,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Update status + merge `$extra_metadata` into the row's metadata
	 * JSON, preserving any existing keys not overlapping the merge.
	 *
	 * The merge is a compare-and-set: the write lands only while the row
	 * still holds the metadata it was merged from, byte for byte. A write
	 * that landed in between (a connection sync's rebind: its
	 * `binding_epoch`, the account fields) is read and merged again, up to
	 * {@see self::MERGE_ATTEMPTS} times, so it is never overwritten. No JSON
	 * function of the database is needed: none is on every MySQL and MariaDB
	 * WordPress runs on.
	 *
	 * @since 8.0.0
	 * @since 8.3.0 A compare-and-set; false for a row that is gone.
	 *
	 * @param array<string, mixed> $extra_metadata
	 *
	 * @return bool Whether the row holds the status and the merged metadata:
	 *              false when it is gone, the database refused, or other
	 *              writes changed it on every attempt.
	 */
	private function update_status_with_metadata( int $id, string $status, array $extra_metadata ): bool {

		$row = $this->status_and_metadata( $id );

		for ( $attempt = 1; null !== $row; ++$attempt ) {
			$merged  = (string) wp_json_encode( array_merge( self::decoded_metadata( $row['metadata'] ), $extra_metadata ) );
			$written = $this->write_status_if_metadata_is( $id, $status, $merged, $row['metadata'] );

			if ( null === $written || 0 < $written ) {
				return null !== $written;
			}

			// Nothing changed: the row moved on since the read, or it already held exactly this.
			$row = $this->status_and_metadata( $id );

			if ( null !== $row && $status === $row['status'] && $merged === $row['metadata'] ) {
				return true;
			}

			if ( self::MERGE_ATTEMPTS <= $attempt ) {
				return false;
			}
		}

		return false;
	}

	/**
	 * A row's status and its metadata as stored, for a compare-and-set.
	 *
	 * @param int $id The row.
	 *
	 * @return array{status: string, metadata: string|null}|null Null when the row is gone or the read failed.
	 */
	private function status_and_metadata( int $id ): ?array {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT status, metadata FROM {$this->table()} WHERE id = %d", $id ), ARRAY_A );

		if ( '' !== (string) $wpdb->last_error || ! is_array( $row ) ) {
			return null;
		}

		return array(
			'status'   => (string) $row['status'],
			'metadata' => isset( $row['metadata'] ) ? (string) $row['metadata'] : null,
		);
	}

	/**
	 * Write a row's status and metadata, only while it still holds `$read`.
	 *
	 * @param int         $id       The row.
	 * @param string      $status   The status to write.
	 * @param string      $metadata The metadata JSON to write.
	 * @param string|null $read     The metadata the row was read with; null for none.
	 *
	 * @return int|null Rows changed (0 when the row no longer holds `$read`, or already held this); null when the database refused.
	 */
	private function write_status_if_metadata_is( int $id, string $status, string $metadata, ?string $read ): ?int {

		global $wpdb;

		$now = current_time( 'mysql', true );
		$sql = null === $read
			? $wpdb->prepare( "UPDATE {$this->table()} SET status = %s, metadata = %s, updated_at = %s WHERE id = %d AND metadata IS NULL", $status, $metadata, $now, $id )
			: $wpdb->prepare( "UPDATE {$this->table()} SET status = %s, metadata = %s, updated_at = %s WHERE id = %d AND BINARY metadata = BINARY %s", $status, $metadata, $now, $id, $read );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write, a compare-and-set on the metadata just read.
		$changed = $wpdb->query( $sql );

		return false === $changed ? null : (int) $changed;
	}

	/**
	 * A row's metadata JSON as an array; none when it is empty or not a JSON object.
	 *
	 * @param string|null $json The stored metadata.
	 *
	 * @return array<string, mixed>
	 */
	private static function decoded_metadata( ?string $json ): array {

		$decoded = null === $json || '' === $json ? null : json_decode( $json, true );

		return is_array( $decoded ) ? $decoded : array();
	}
}
