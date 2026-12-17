<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Events\Dtos\Connection_Rebound;
use Uncanny_Automator\App\Events\Dtos\Connection_Revoked;
use Uncanny_Automator\App\Infrastructure\Database\Database;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Account_Adoption_Store;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Trigger_Intent_Store;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Binding;

use function Uncanny_Automator\App\Infrastructure\automator_site_credentials_store;

/**
 * Makes the local `uap_connections` rows agree with the platform's list of
 * this site's connections — the row work of a connection sync
 * ({@see Connection_Sync}, which decides when this runs and what follows).
 *
 * For every connection the platform lists as active, with a signature:
 *
 *  - the local row with that `connection_id`, or failing that the row for the
 *    same account (`integration`, `identity_id`), takes the listed
 *    `connection_id`, `connection_signature` and `identity_id` (a new
 *    identity carries the row's trigger-intent journal with it, in the same
 *    statement: {@see Trigger_Intent_Store::rebind_identity()}), and a row in any other
 *    status comes back `active`: switched off (`quarantined`), needing
 *    re-authorising, `revoked` by an IDENTITY_REVOKED answer or by the
 *    vendor's refusal the list names, or `expired` by
 *    a CONNECTION_INACTIVE answer or a restart. The list is the truth: when
 *    any site signs in to an account again, the platform restores every
 *    binding of it (L239), and this is how the other sites learn it;
 *  - with no such row, a row is created.
 *
 * A connection this site disconnected needs no guard either. A confirmed
 * disconnect deletes the local row ({@see Disconnect_Service}), so there is
 * no local inactive state to preserve. The platform does not delete its
 * binding: it holds it `disconnected` for a grace window, and a sign-in to the
 * same account inside that window restores the same binding, active. That
 * restore is expected to come back through sync: the list shows the
 * connection active again, and it is created here as a new local row, not the
 * default — the intended outcome.
 *
 * Which row is an integration's default never changes here while it has
 * two or more, but for an identity handover (below), where the account stays
 * the same. The default is the account the user chose, and recipes act on
 * it: a row keeps its flag through every status
 * ({@see Connection_Registry::quarantine_all()}), so a row switched back on is
 * the default again exactly when it was before, in the same write. Once the
 * whole list is applied, an integration left with exactly one row uses it
 * ({@see Connection_Registry::default_sole_connections()}, Saad 29 Oct): with
 * one account there is nothing to choose. One left with several and no
 * default is the admin's to choose. A run that stops part-way therefore never
 * leaves recipes on another account.
 *
 * A row whose connection the list holds down because the vendor refused its
 * account (`inactive_reason` `revoked_at_vendor`, platform #1314) goes
 * `revoked` on any read of the list, whatever its status, as an
 * IDENTITY_REVOKED answer marks it: the account's other apps on this site
 * and rows taken down before the platform said why learn it too.
 *
 * Any other row the platform does not list as active is left as it is, with
 * two exceptions, both about the row a refused call was just made with:
 *
 *  - the platform-answers contract (§4.3): when the call was answered
 *    `CONNECTION_INACTIVE` and the list confirms the connection is not
 *    active, that row takes the platform's status, `expired`;
 *  - the flow spec (§9.3): when the list names neither that connection nor an
 *    active one for the same account, the platform no longer holds it, and
 *    nothing brings it back. The row is marked `expired` and not on the
 *    platform ({@see Connection::METADATA_NOT_ON_PLATFORM}), so steps stop
 *    failing against it and the customer is told to connect the app again.
 *
 * A full sync names no refused call, so neither exception applies to it.
 * Nothing is deleted, a retired row keeps its default flag (bar a handover),
 * a legacy (/v2) row is never touched, and a row given a new `connection_id`
 * is owed a trigger subscription (R6). A row moved to a new `connection_id`
 * or to another identity, or switched back on, is announced on the
 * `connection_rebound` event ({@see Connection_Rebound}, hook
 * `automator_event_connection_rebound`).
 *
 * A connection moved to an identity another `/v3` row of its app already
 * holds is the one case where a row retires and a default moves on a full
 * sync (the lead, G10 option A, 2026-11-20). `UNIQUE(integration,
 * identity_id)` lets one row hold the identity. When the platform lists the
 * holder's own connection under another identity, that entry is applied first
 * and the holder moves there. While the list holds the holder's connection
 * active, it is the platform's, and nothing retires. Otherwise the listed
 * row keeps its id, connection, journal and picks and takes the identity, and
 * the holder retires "not on platform" and gives it up, in one transaction
 * ({@see Identity_Handover}); when the holder was the default, the default
 * moves to the listed row, the same account. A retirement announces nothing;
 * the listed row's rebound is announced as any other.
 *
 * Two members of an entry name what the platform exchanged, each for as long
 * as the entry exists, so applying them again changes nothing (2026-12-07):
 *
 *  - `replaces_connection_id`: a site move kept this connection in place of
 *    another one of the same app and account. A local row of the replaced
 *    connection is what the listed connection takes over: when the site holds
 *    no row of the listed connection, that row takes it (as a row matched by
 *    its account does); when it holds both, the listed row takes over what
 *    the replaced one carried (its default flag, so recipes stay on the
 *    account, and a trigger subscription owed under the listed connection)
 *    and the replaced row is dropped ({@see Connection_Registry::drop_replaced()}).
 *    A site that holds no row of it does nothing;
 *  - `previous_identity_id`: a license move bound the same connection to
 *    another account. Whatever is kept under the previous account for the app
 *    follows the listed one as it does for any rebound (the row and its
 *    journal here; the listeners for the rest), and the app's trigger intent
 *    is owed again, as for a moved epoch. The previous account a row followed
 *    is kept in its metadata, so each is applied once; it is not applied
 *    while another row of the app still holds that account, whose data it is.
 *
 * A row that takes a new `connection_id` takes the app's take-over
 * ({@see Account_Adoption_Store::follow()}) with it, before the row is
 * written, so the take-over never names a connection the site no longer
 * holds, whichever listeners the request has loaded (DevDeck #9627 round 4,
 * finding 21: the settings-page read runs before the integrations).
 *
 * @since 8.0.0
 */
final class Connection_List_Applier {

	/**
	 * The option, followed by the app's slug, that says the app's trigger intent must be sent again: the platform's
	 * binding epoch for its connection moved, and a saved trigger target counts only at the connection's current
	 * epoch; or its row came back on, and a connection the site disconnected and got back inside the platform's grace
	 * window, under its old id, holds no trigger intent (the disconnect ended it). Kept before the row is written, so
	 * the need outlives a request whose trigger listeners never loaded (connection sync's settings-page read runs
	 * before the integrations).
	 *
	 * @since 8.3.0
	 */
	public const TRIGGER_INTENT_RESEND_OWED = 'automator_trigger_intent_resend_owed_';

	/**
	 * The row metadata key for the previous account (`previous_identity_id`) the row last followed.
	 *
	 * @since 8.3.0
	 */
	private const PREVIOUS_IDENTITY = 'previous_identity_id';

	/**
	 * Metadata keys a row sheds when it is switched back on.
	 */
	private const SWITCHED_OFF_KEYS = array( 'quarantine_reason', 'adoption_refusal', 'required_scopes', 'granted_scopes', Connection::METADATA_NOT_ON_PLATFORM, Connection::METADATA_REVOKED_AT );

	/**
	 * @var Connection_Registry
	 */
	private $registry;

	/**
	 * @var Trigger_Intent_Store
	 */
	private $intents;

	/**
	 * @var callable(): ?string
	 */
	private $site_uuid;

	/**
	 * @var Account_Adoption_Store
	 */
	private $adoptions;

	/**
	 * The list being applied, kept by {@see apply()} for the identity moves
	 * that read it.
	 *
	 * @var array<int, Platform_Connection>
	 */
	private $listed = array();

	/**
	 * The entries of the list already applied, by object id: an entry applied
	 * ahead of its turn ({@see apply_first()}) is not applied again.
	 *
	 * @var array<int, true>
	 */
	private $applied = array();

	/**
	 * Per-run tallies, reset by {@see apply()}.
	 *
	 * @var array{restored: int, updated: int, created: int, failed: int}
	 */
	private $tally = array(
		'restored' => 0,
		'updated'  => 0,
		'created'  => 0,
		'failed'   => 0,
	);

	/**
	 * @param Connection_Registry       $registry  Local uap_connections store.
	 * @param Trigger_Intent_Store|null $intents   The trigger-intent journals, which follow a row's identity.
	 * @param callable|null             $site_uuid Returns the platform-issued site UUID, or null when the site is not registered.
	 * @param Account_Adoption_Store|null $adoptions The apps' take-overs, which follow a row's connection.
	 */
	public function __construct( Connection_Registry $registry, ?Trigger_Intent_Store $intents = null, ?callable $site_uuid = null, ?Account_Adoption_Store $adoptions = null ) {

		$this->registry  = $registry;
		$this->adoptions = $adoptions ?? Database::get_account_adoption_store();
		$this->intents   = $intents ?? Database::get_trigger_intent_store();
		$this->site_uuid = $site_uuid ?? static function (): ?string {
			$store = automator_site_credentials_store();
			return null === $store ? null : $store->site_uuid();
		};
	}

	/**
	 * Apply the platform's list, in the order given (a repair puts the
	 * connections that concern its row first: {@see Connection_List_Result::ordered_for()}).
	 *
	 * @param array<int, Platform_Connection> $connections The platform's list.
	 * @param Connection|null                 $first       A row to repair before the others.
	 * @param string                          $type        The answer that asked for the repair, '' for a full sync.
	 *
	 * @return Connection_Sync_Result Synced, or incomplete when a row could not be written.
	 */
	public function apply( array $connections, ?Connection $first, string $type ): Connection_Sync_Result {

		$this->tally = array(
			'restored' => 0,
			'updated'  => 0,
			'created'  => 0,
			'failed'   => 0,
		);

		$this->listed  = $connections;
		$this->applied = array();

		foreach ( $connections as $connection ) {
			if ( isset( $this->applied[ spl_object_id( $connection ) ] ) ) {
				continue;
			}

			$this->applied[ spl_object_id( $connection ) ] = true;
			$this->apply_one( $connection, $first, $type );
		}

		$this->retire_if_missing( $connections, $first, $type );

		// After the whole list, never per row: an app the list leaves with one
		// connection uses it (Saad, 29 Oct); one it leaves with several is the
		// admin's to choose.
		$this->registry->default_sole_connections();

		return Connection_Sync_Result::applied(
			0 === $this->tally['failed'] ? Connection_Sync_Result::STATUS_SYNCED : Connection_Sync_Result::STATUS_INCOMPLETE,
			$this->tally['restored'],
			$this->tally['updated'],
			$this->tally['created']
		);
	}

	/**
	 * @param Platform_Connection $connection A listed connection.
	 * @param Connection|null     $first      The row the repair was asked for.
	 * @param string              $type       The answer that asked for it.
	 *
	 * @return void
	 */
	private function apply_one( Platform_Connection $connection, ?Connection $first, string $type ): void {

		if ( ! $connection->is_active() ) {
			$reason = $connection->inactive_reason();

			if ( null !== $reason && $reason->is_revoked_at_vendor() ) {
				$this->revoke_refused( $connection );
			} else {
				$this->take_inactive_status( $connection, $first, $type );
			}
			return;
		}

		if ( $connection->is_usable() ) {
			$this->apply_active( $connection );
		}
	}

	/**
	 * Apply one active connection: rebind its row, or create one.
	 *
	 * @param Platform_Connection $connection An active, signed connection.
	 *
	 * @return void
	 */
	private function apply_active( Platform_Connection $connection ): void {

		$listed   = $this->registry->get_by_connection_id( $connection->connection_id() );
		$replaced = $this->replaced_row( $connection, $listed );
		$row      = $listed ?? $replaced;

		if ( null === $row && '' !== $connection->identity_id() ) {
			$row = $this->registry->get_by_identity( $connection->integration(), $connection->identity_id() );
		}

		if ( null === $row ) {
			$this->create( $connection );
			return;
		}

		// A legacy (/v2) row dispatches through its own credentials; and a
		// connection id filed under another integration is not this row's to
		// guess about.
		if ( $row->is_legacy() || $row->integration() !== $connection->integration() ) {
			return;
		}

		if ( null === $listed || null === $replaced ) {
			$this->rebind( $row, $connection, $row );
			return;
		}

		// The site holds both: the listed row takes over what the replaced one carried, then the replaced one goes.
		if ( $this->rebind( $listed, $connection, $replaced ) ) {
			$this->drop( $replaced, $listed );
		}
	}

	/**
	 * The local row of the connection the entry names as replaced
	 * (`replaces_connection_id`), or null when the site holds none: a `/v3`
	 * row of the same app, other than the listed connection's own. A read the
	 * database did not answer reads as none, and the next sync, told the
	 * same, applies it.
	 *
	 * @since 8.3.0
	 *
	 * @param Platform_Connection $connection The listed connection.
	 * @param Connection|null     $listed     The listed connection's own row, if the site holds one.
	 *
	 * @return Connection|null
	 */
	private function replaced_row( Platform_Connection $connection, ?Connection $listed ): ?Connection {

		$replaces = $connection->replaces_connection_id();

		if ( null === $replaces || $replaces === $connection->connection_id() ) {
			return null;
		}

		$row = $this->registry->get_by_connection_id( $replaces );

		if ( null === $row || $row->is_legacy() || $row->integration() !== $connection->integration() ) {
			return null;
		}

		return null !== $listed && $listed->id() === $row->id() ? null : $row;
	}

	/**
	 * Drop the replaced row once the listed row took over what it carried:
	 * its default flag passes on in the same transaction. A drop the database
	 * refused leaves the row for the next sync, which the entry tells the same.
	 *
	 * @since 8.3.0
	 *
	 * @param Connection $replaced The replaced connection's row.
	 * @param Connection $kept     The listed connection's row.
	 *
	 * @return void
	 */
	private function drop( Connection $replaced, Connection $kept ): void {

		if ( $this->registry->drop_replaced( $replaced, $kept ) ) {
			++$this->tally['updated'];
			return;
		}

		++$this->tally['failed'];
		automator_log( 'Connection sync could not drop the ' . $replaced->integration() . ' connection ' . $replaced->connection_id() . ' the platform replaced with ' . $kept->connection_id() . '; it will be retried.', 'Connection_Sync', false );
	}

	/**
	 * Bring a row in line with the platform's connection. The platform lists
	 * it active and signed, so whatever took the row down locally, it is
	 * active again.
	 *
	 * `$from` is the binding whose carried things the listed connection takes
	 * over: the row's own, or the row of the connection the entry replaced
	 * (`replaces_connection_id`) when the site holds both.
	 *
	 * @param Connection          $row        The local row.
	 * @param Platform_Connection $connection The platform's active connection.
	 * @param Connection          $from       The row whose binding the listed connection takes over.
	 *
	 * @return bool Whether the row is now the listed connection's and took over what `$from` carried.
	 */
	private function rebind( Connection $row, Platform_Connection $connection, Connection $from ): bool {

		$switched_on = ! $row->is_active();
		$takes_over  = $from->id() !== $row->id();
		$seen_epoch  = $row->metadata()['binding_epoch'] ?? null;
		$epoch_moved = null !== $connection->binding_epoch() && is_int( $seen_epoch ) && $seen_epoch !== $connection->binding_epoch();
		$identity    = '' !== $connection->identity_id() ? $connection->identity_id() : (string) $row->identity_id();
		$left        = $this->identity_left( $row, $connection, $identity );
		$binding     = array(
			'connection_id' => $connection->connection_id(),
			'signature'     => $connection->connection_signature(),
			'identity_id'   => $identity,
			'status'        => $switched_on ? Connection::STATUS_ACTIVE : $row->status(),
			'metadata'      => $this->metadata_for( $row, $connection, $switched_on, $from, $left ),
		);
		$unchanged   = $this->is_unchanged( $row, $binding );

		if ( $unchanged && ! $takes_over ) {
			return true;
		}

		if ( $from->connection_id() !== $binding['connection_id'] && ! $this->follow_adoption( $row->integration(), $from->connection_id(), $binding['connection_id'] ) ) {
			$this->write_failed( $connection );
			return false;
		}

		if ( $switched_on || $epoch_moved || null !== $left ) {
			automator_update_option( self::TRIGGER_INTENT_RESEND_OWED . $row->integration(), true, false );
		}

		if ( ! $unchanged ) {
			if ( ! $this->write( $row, $binding ) ) {
				$this->write_failed( $connection );
				return false;
			}

			++$this->tally[ $switched_on ? 'restored' : 'updated' ];
		}

		if ( $switched_on || $epoch_moved || $takes_over || null !== $left || $row->connection_id() !== $binding['connection_id'] || (string) $row->identity_id() !== $identity ) {
			// The binding the platform holds moved: a new `connection_id` for the
			// same account (the row was matched by its integration and
			// `identity_id`, or by the connection the entry replaced), the same
			// connection under another identity (a license change joined it to
			// the new license's own sign-in of the account), the row came back
			// on, or the platform's binding epoch moved (a restore this site
			// never saw go down). With it may have moved what the platform kept
			// for the connection (its trigger-intent generation), and what an
			// integration keeps under the identity it left.
			$this->announce( $row->integration(), $from->connection_id(), $binding['connection_id'], $this->identities_left( array( $row, $from ), $left, $identity ), $identity );
		}

		return true;
	}

	/**
	 * The previous account (`previous_identity_id`) the row is to follow now,
	 * or null when there is none to follow: the entry names none, or the
	 * listed one; the row already followed it; or another row of the app
	 * still holds it, whose data it is (a read the database did not answer
	 * counts as one, and the next sync asks again). The row's own identity,
	 * when it is that account, is followed as any identity the row leaves.
	 *
	 * @since 8.3.0
	 *
	 * @param Connection|null     $row        The local row, or null for a row about to be created.
	 * @param Platform_Connection $connection The listed connection.
	 * @param string              $identity   The account the row is bound to after the rebind.
	 *
	 * @return string|null
	 */
	private function identity_left( ?Connection $row, Platform_Connection $connection, string $identity ): ?string {

		$previous = $connection->previous_identity_id();
		$followed = null === $row ? null : ( $row->metadata()[ self::PREVIOUS_IDENTITY ] ?? null );

		if ( null === $previous || '' === $identity || $previous === $identity || $previous === $followed ) {
			return null;
		}

		try {
			$holder = $this->registry->read_by_identity( $connection->integration(), $previous );
		} catch ( Registry_Read_Failed_Exception $unread ) {
			return null;
		}

		return null === $holder || ( null !== $row && $holder->id() === $row->id() ) ? $previous : null;
	}

	/**
	 * The identities a rebind leaves for `$identity`: the rows' own (the row's,
	 * and the replaced row's) and the previous account the entry names, each
	 * once. With none, the row's identity, which the rebind keeps.
	 *
	 * @since 8.3.0
	 *
	 * @param array<int, Connection> $rows     The row and the row it takes over from.
	 * @param string|null            $left     The previous account to follow, if any.
	 * @param string                 $identity The account the row is bound to now.
	 *
	 * @return array<int, string>
	 */
	private function identities_left( array $rows, ?string $left, string $identity ): array {

		$identities = null === $left ? array() : array( $left );

		foreach ( $rows as $row ) {
			$identities[] = (string) $row->identity_id();
		}

		$moved = array_values( array_unique( array_diff( array_filter( $identities, 'strlen' ), array( $identity ) ) ) );

		return array() !== $moved ? $moved : array( (string) $rows[0]->identity_id() );
	}

	/**
	 * Announce the rebind on the `connection_rebound` event, once for each
	 * identity it leaves, so what an integration keeps under each follows.
	 *
	 * @since 8.3.0
	 *
	 * @param string             $integration The app.
	 * @param string             $previous    The connection the row took over from.
	 * @param string             $current     The listed connection.
	 * @param array<int, string> $identities  The identities it leaves.
	 * @param string             $identity    The identity it is bound to now.
	 *
	 * @return void
	 */
	private function announce( string $integration, string $previous, string $current, array $identities, string $identity ): void {

		foreach ( $identities as $left ) {
			Dispatcher::dispatch( 'connection_rebound', new Connection_Rebound( $integration, $previous, $current, $left, $identity ) );
		}
	}

	/**
	 * The app's take-over, when it names the connection the row leaves, names
	 * the listed one; called before the row is written, so one that throws
	 * leaves the row for the next sync. An app slug no take-over can have has
	 * none to follow.
	 *
	 * @since 8.3.0
	 *
	 * @param string $integration The app.
	 * @param string $previous    The connection the row leaves.
	 * @param string $connection  The listed connection.
	 *
	 * @return bool Whether the take-over is where it belongs.
	 */
	private function follow_adoption( string $integration, string $previous, string $connection ): bool {

		try {
			$this->adoptions->follow( $integration, $previous, $connection );
			return true;
		} catch ( \InvalidArgumentException $unnamed ) {
			return true;
		} catch ( \Exception $unavailable ) {
			// Never the exception text: it can name storage internals.
			automator_log( 'Connection sync could not move the ' . $integration . ' take-over from ' . $previous . ' to ' . $connection . '; the connection is moved by the next sync.', 'Connection_Sync', false );
			return false;
		}
	}

	/**
	 * Write the rebind. A new identity under the same connection (the only way
	 * the identity changes here: a row matched by its account keeps it) is
	 * written last, on its own, by the trigger-intent store, in the statement
	 * that carries the row's journal to it, and in one transaction with the
	 * retirement of the row that held the identity when one must give it up:
	 * the journal is bound to the row's identity, so it never reads as absent,
	 * and a move that does not finish leaves the row on the identity its
	 * journal is bound to and the holder as it was.
	 *
	 * @param Connection           $row     The local row.
	 * @param array<string, mixed> $binding What the row becomes.
	 *
	 * @return bool Whether every write was taken.
	 */
	private function write( Connection $row, array $binding ): bool {

		$identity = (string) $row->identity_id();

		if ( $identity === $binding['identity_id'] ) {
			return $this->bind( $row, $binding );
		}

		$rest = array_replace( $binding, array( 'identity_id' => $identity ) );

		if ( ! $this->is_unchanged( $row, $rest ) ) {
			if ( ! $this->bind( $row, $rest ) ) {
				return false;
			}

			// The identity move is fenced on the connection the row holds: read it as written.
			$row = $row->connection_id() === $rest['connection_id'] ? $row : $this->registry->get_by_id( $row->id() );

			if ( null === $row ) {
				return false;
			}
		}

		return $this->move_identity( $row, $binding );
	}

	/**
	 * Move the row, active now, to the listed identity with its trigger-intent
	 * journal, and with the retirement of the row that holds the identity when
	 * one must give it up ({@see handover_for()}). With no binding to read a
	 * journal under, before or after (the site is not registered, or an
	 * identity no binding can name), there is none to carry and the registry
	 * writes the identity, or makes the handover.
	 *
	 * @param Connection           $row     The local row, as it was before the rebind.
	 * @param array<string, mixed> $binding What the row becomes.
	 *
	 * @return bool Whether the row took the identity.
	 */
	private function move_identity( Connection $row, array $binding ): bool {

		$handover = $this->handover_for( $row, $binding['identity_id'] );
		$site     = ( $this->site_uuid )();
		$from     = $this->intent_binding( $row, (string) $row->identity_id(), $site );
		$to       = $this->intent_binding( $row, $binding['identity_id'], $site );

		if ( null === $from || null === $to ) {
			$moved = null === $handover ? $this->bind( $row, $binding ) : $this->registry->hand_over_identity( $row, $binding['identity_id'], $handover );
		} else {
			try {
				$moved = $this->intents->rebind_identity( $from, $to, $handover );
			} catch ( \RuntimeException $unavailable ) {
				$moved = false;
			}
		}

		// The holder changed too: it retired. The row itself is counted by rebind().
		if ( $moved && null !== $handover ) {
			++$this->tally['updated'];
		}

		return $moved;
	}

	/**
	 * The row that must give the identity up for `$row` to take it, or null
	 * when none must: no other `/v3` row of the app holds it, or the platform
	 * still lists the holder's own connection active. A holder whose connection
	 * the list holds under another identity is moved there first, which frees
	 * the identity in the same sync.
	 *
	 * @param Connection $row         The row taking the identity.
	 * @param string     $identity_id The identity.
	 *
	 * @return Identity_Handover|null
	 */
	private function handover_for( Connection $row, string $identity_id ): ?Identity_Handover {

		$holder = $this->holder_of( $row, $identity_id );

		if ( null !== $holder && $this->apply_first( $holder, $identity_id ) ) {
			$holder = $this->holder_of( $row, $identity_id );
		}

		return null === $holder || $this->lists_active( $holder->connection_id() ) ? null : Identity_Handover::of( $holder );
	}

	/**
	 * Another `/v3` row of `$row`'s app that holds the identity. A legacy
	 * (`/v2`) row is never touched: the move is refused, as before.
	 *
	 * @param Connection $row         The row taking the identity.
	 * @param string     $identity_id The identity.
	 *
	 * @return Connection|null
	 */
	private function holder_of( Connection $row, string $identity_id ): ?Connection {

		$holder = $this->registry->get_by_identity( $row->integration(), $identity_id );

		return null === $holder || $holder->id() === $row->id() || $holder->is_legacy() ? null : $holder;
	}

	/**
	 * Apply ahead of its turn the list's entry for the holder's own connection
	 * under another identity, so the holder moves off the identity first. Only
	 * the order changes: the entry is applied as it would have been, once.
	 *
	 * @param Connection $holder      The row that holds the identity.
	 * @param string     $identity_id The identity.
	 *
	 * @return bool Whether an entry was applied.
	 */
	private function apply_first( Connection $holder, string $identity_id ): bool {

		foreach ( $this->listed as $connection ) {
			$moves_away = $connection->connection_id() === $holder->connection_id()
				&& $connection->is_usable()
				&& '' !== $connection->identity_id()
				&& $connection->identity_id() !== $identity_id;

			if ( $moves_away && ! isset( $this->applied[ spl_object_id( $connection ) ] ) ) {
				$this->applied[ spl_object_id( $connection ) ] = true;
				$this->apply_active( $connection );
				return true;
			}
		}

		return false;
	}

	/**
	 * @param string $connection_id A connection id.
	 *
	 * @return bool Whether the list holds that connection active, under any identity or app.
	 */
	private function lists_active( string $connection_id ): bool {

		foreach ( $this->listed as $connection ) {
			if ( $connection->connection_id() === $connection_id && $connection->is_active() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The binding a trigger-intent journal of the row has under an identity,
	 * or null when it can have none.
	 *
	 * @param Connection  $row         The local row.
	 * @param string      $identity_id The identity.
	 * @param string|null $site        The platform-issued site UUID.
	 *
	 * @return Trigger_Intent_Binding|null
	 */
	private function intent_binding( Connection $row, string $identity_id, ?string $site ): ?Trigger_Intent_Binding {

		if ( ! is_string( $site ) || '' === $site ) {
			return null;
		}

		try {
			return new Trigger_Intent_Binding( $row->id(), $row->integration(), $row->connection_id(), $identity_id, $site );
		} catch ( \InvalidArgumentException $unbindable ) {
			return null;
		}
	}

	/**
	 * @param Connection           $row     The local row.
	 * @param array<string, mixed> $binding What the row becomes.
	 *
	 * @return bool Whether the database took the write.
	 */
	private function bind( Connection $row, array $binding ): bool {

		return $this->registry->bind( $row->id(), $binding['connection_id'], $binding['signature'], $binding['identity_id'], $binding['status'], $binding['metadata'] );
	}

	/**
	 * @param Connection           $row     The local row.
	 * @param array<string, mixed> $binding What the row would become.
	 *
	 * @return bool Whether the row already is that.
	 */
	private function is_unchanged( Connection $row, array $binding ): bool {

		return $row->connection_id() === $binding['connection_id']
			&& $row->connection_signature() === $binding['signature']
			&& (string) $row->identity_id() === $binding['identity_id']
			&& $row->status() === $binding['status']
			&& $row->metadata() === $binding['metadata'];
	}

	/**
	 * The row's metadata as it should be after the rebind.
	 *
	 * @param Connection          $row         The local row.
	 * @param Platform_Connection $connection  The platform's connection.
	 * @param bool                $switched_on Whether the row comes back on.
	 * @param Connection          $from        The row whose binding the listed connection takes over.
	 * @param string|null         $left        The previous account the row follows now, if any.
	 *
	 * @return array<string, mixed>
	 */
	private function metadata_for( Connection $row, Platform_Connection $connection, bool $switched_on, Connection $from, ?string $left ): array {

		$metadata = $row->metadata();

		if ( $switched_on ) {
			foreach ( self::SWITCHED_OFF_KEYS as $key ) {
				unset( $metadata[ $key ] );
			}
		}

		$metadata = $this->with_platform_facts( $metadata, $connection );

		if ( null !== $left ) {
			$metadata[ self::PREVIOUS_IDENTITY ] = $left;
		}

		return $from->connection_id() !== $connection->connection_id() ? Trigger_Subscriptions::mark_owed( $metadata ) : $metadata;
	}

	/**
	 * Create a row for a connection this site had no row for. It is not made
	 * the default here: recipes keep acting on the account the user chose, and
	 * an app this leaves with one row is given its default once the whole list
	 * is applied ({@see apply()}).
	 *
	 * @param Platform_Connection $connection The platform's active connection.
	 *
	 * @return void
	 */
	private function create( Platform_Connection $connection ): void {

		$label    = '' !== $connection->label() ? $connection->label() : $connection->external_user_label();
		$left     = $this->identity_left( null, $connection, $connection->identity_id() );
		$metadata = $this->with_platform_facts( array(), $connection );

		if ( null !== $left ) {
			$metadata[ self::PREVIOUS_IDENTITY ] = $left;
		}

		$id = $this->registry->store(
			array(
				'connection_id'        => $connection->connection_id(),
				'connection_signature' => $connection->connection_signature(),
				'identity_id'          => $connection->identity_id(),
				'integration'          => $connection->integration(),
				'platform_version'     => Connection::PLATFORM_VERSION_V3,
				'label'                => '' !== $label ? $label : null,
				'status'               => Connection::STATUS_ACTIVE,
				'is_default'           => false,
				'metadata'             => Trigger_Subscriptions::mark_owed( $metadata ),
			)
		);

		if ( 0 === $id ) {
			$this->write_failed( $connection );
			return;
		}

		++$this->tally['created'];

		if ( null !== $left ) {
			// What the site kept under the account the platform moved this connection from follows it here too.
			automator_update_option( self::TRIGGER_INTENT_RESEND_OWED . $connection->integration(), true, false );
			$this->announce( $connection->integration(), $connection->connection_id(), $connection->connection_id(), array( $left ), $connection->identity_id() );
		}
	}

	/**
	 * A connection the list holds down because the vendor refused its account
	 * (`inactive_reason` `revoked_at_vendor`): its row goes `revoked`, as an
	 * IDENTITY_REVOKED answer marks it, whatever its status and on any read
	 * of the list, and is announced (`connection_revoked`). A row active
	 * until now was revoked now; a row already down keeps when it went down
	 * (its last change), the start of the 30 days the platform keeps the
	 * connection restorable. A row already revoked keeps its time; a legacy
	 * (`/v2`) row and a row of another integration are not this list's to
	 * judge.
	 *
	 * @since 8.3.0
	 *
	 * @param Platform_Connection $connection A listed connection down as `revoked_at_vendor`.
	 *
	 * @return void
	 */
	private function revoke_refused( Platform_Connection $connection ): void {

		$row = $this->registry->get_by_connection_id( $connection->connection_id() );

		if ( null === $row || $row->is_revoked() || $row->is_legacy() || $row->integration() !== $connection->integration() ) {
			return;
		}

		$down_at = $row->updated_timestamp();
		$written = $this->registry->mark_revoked( $row->id(), $row->is_active() || 0 === $down_at ? null : $down_at );

		$this->count_status_write( $written, $row );

		if ( $written ) {
			Dispatcher::dispatch( 'connection_revoked', new Connection_Revoked( $row->integration(), $row->connection_id() ) );
		}
	}

	/**
	 * After a call was answered CONNECTION_INACTIVE: when the list confirms
	 * that connection is not active (for any reason but the vendor's refusal,
	 * {@see revoke_refused()}), its row takes the platform's status, `expired`.
	 *
	 * @param Platform_Connection $connection A listed connection that is not active.
	 * @param Connection|null     $first      The row the repair was asked for.
	 * @param string              $type       The answer that asked for it.
	 *
	 * @return void
	 */
	private function take_inactive_status( Platform_Connection $connection, ?Connection $first, string $type ): void {

		$confirms = null !== $first
			&& 'CONNECTION_INACTIVE' === $type
			&& $first->is_active()
			&& $first->connection_id() === $connection->connection_id();

		if ( ! $confirms ) {
			return;
		}

		$this->count_status_write( $this->registry->mark_expired( $first->id() ), $first );
	}

	/**
	 * After a call made with `$first` was refused (a CONNECTION_* answer):
	 * when the list names neither that connection, in any status, nor an
	 * active one for the same account, the platform no longer holds it (flow
	 * spec §9.3) and the row is marked so. `$first` is the row as it was before
	 * the list was applied; a rebind by account has an active entry for that
	 * account, so it is never retired here.
	 *
	 * @since 8.0.0
	 *
	 * @param array<int, Platform_Connection> $connections The platform's list.
	 * @param Connection|null                 $first       The row the refused call was made with.
	 * @param string                          $type        The answer that asked for the repair, '' for a full sync.
	 *
	 * @return void
	 */
	private function retire_if_missing( array $connections, ?Connection $first, string $type ): void {

		if ( null === $first || '' === $type || ! $first->is_active() || $first->is_legacy() ) {
			return;
		}

		foreach ( $connections as $connection ) {
			if ( $connection->connection_id() === $first->connection_id() || $connection->replaces_connection_id() === $first->connection_id() || $this->is_active_for_account( $connection, $first ) ) {
				return;
			}
		}

		$this->count_status_write( $this->registry->mark_not_on_platform( $first->id() ), $first );
	}

	/**
	 * Count a status change the list called for: done when the database took
	 * it, failed (and logged) when it did not, so the sync is incomplete, and
	 * owed, instead of reporting the row as changed.
	 *
	 * @param bool       $written Whether the database took the write.
	 * @param Connection $row     The row.
	 *
	 * @return void
	 */
	private function count_status_write( bool $written, Connection $row ): void {

		if ( $written ) {
			++$this->tally['updated'];
			return;
		}

		++$this->tally['failed'];
		automator_log( 'Connection sync could not change the status of the ' . $row->integration() . ' connection ' . $row->connection_id() . '; it will be retried.', 'Connection_Sync', false );
	}

	/**
	 * @param Platform_Connection $connection A listed connection.
	 * @param Connection          $row        A local row.
	 *
	 * @return bool Whether the listed connection is an active one for the row's account.
	 */
	private function is_active_for_account( Platform_Connection $connection, Connection $row ): bool {

		return $connection->is_active()
			&& '' !== $connection->identity_id()
			&& $connection->integration() === $row->integration()
			&& $connection->identity_id() === (string) $row->identity_id();
	}

	/**
	 * Record what the platform says about the connection.
	 *
	 * `origin` is always recorded: a value the platform does not know (`null`,
	 * contract §9) is recorded as `null`, which counts as "not this site's
	 * own". A connection that is not `shared` is no longer one this copy
	 * attached to: the site signed in to the account itself, and the platform
	 * made it its own (§9), so it sheds the adoption marker. What the platform
	 * knows of the account (its label, name and photo) is kept; what it does
	 * not say leaves what the row held.
	 *
	 * @param array<string, mixed> $metadata   Metadata to extend.
	 * @param Platform_Connection  $connection The platform's connection.
	 *
	 * @return array<string, mixed>
	 */
	private function with_platform_facts( array $metadata, Platform_Connection $connection ): array {

		$metadata['origin'] = '' !== $connection->origin() ? $connection->origin() : null;

		if ( null !== $connection->binding_epoch() ) {
			$metadata['binding_epoch'] = $connection->binding_epoch();
		}

		if ( Platform_Connection::ORIGIN_SHARED !== $connection->origin() ) {
			unset( $metadata['adopted'] );
		}

		return $connection->external_user()->into( $metadata );
	}

	/**
	 * @param Platform_Connection $connection The connection that could not be written.
	 *
	 * @return void
	 */
	private function write_failed( Platform_Connection $connection ): void {

		++$this->tally['failed'];
		automator_log( 'Connection sync could not write the ' . $connection->integration() . ' connection ' . $connection->connection_id() . '; it will be retried.', 'Connection_Sync', false );
	}
}
