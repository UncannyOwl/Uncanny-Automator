<?php
/** Fresh, binding-fenced single-statement CAS for native trigger intent. @package Uncanny_Automator */
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Stores;

use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Infrastructure\Connections\Identity_Handover;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Trigger_Intent_Store;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Binding;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/** No wpdb reconnect/retry may turn an uncertain write into acceptance. @since 8.3.0 */
final class WP_Trigger_Intent_Store implements Trigger_Intent_Store {

	/** Moves tried while other writers change the journal under them; the caller retries after. */
	private const REBIND_ATTEMPTS = 3;

	private \wpdb $wpdb;

	/** Use this site's existing tables; unsupported adapters are refused on use. */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/** @inheritDoc */
	public function read( Trigger_Intent_Binding $binding ): ?Trigger_Intent_Snapshot {
		return $this->read_on( $this->connection(), $binding );
	}

	/** @inheritDoc */
	public function compare_exchange( Trigger_Intent_Binding $binding, ?Trigger_Intent_Snapshot $before, Trigger_Intent_Snapshot $after ): bool {
		if ( $binding->key() !== $after->binding_key() || ( null !== $before && ( $binding->key() !== $before->binding_key() || $before->token() === $after->token() ) ) ) {
			throw new \InvalidArgumentException( 'Trigger intent CAS requires its exact binding and a fresh token.' );
		}
		$connection = $this->connection();
		$wpdb       = $this->wpdb;
		$table      = $wpdb->prefix . 'uap_options';
		$joins      = $this->joins( $binding );
		$name       = $this->name( $binding );
		if ( null === $before ) {
			// Insert arbitration is NOT inferred from affected_rows: CLIENT_FOUND_ROWS can report a duplicate
			// as one. Only a readback of this writer's random token proves it won.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own prefixed table; joins() prepares every binding value before composing this statement.
			$sql = $wpdb->prepare( "INSERT INTO {$table} (option_name, option_value, autoload) SELECT %s, %s, 'no' FROM {$wpdb->prefix}uap_connections c {$joins} ON DUPLICATE KEY UPDATE option_name = {$table}.option_name", $name, $after->json() );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own prefixed table and fully prepared joins(); all CAS values remain placeholders.
			$sql = $wpdb->prepare( "UPDATE {$table} o JOIN {$wpdb->prefix}uap_connections c ON c.id = %d {$joins} SET o.option_value = %s WHERE o.option_name = %s AND BINARY o.option_value = BINARY %s", $binding->local_id(), $after->json(), $name, $before->json() );
		}
		$this->sql( $connection, $sql );
		$current = $this->read_on( $connection, $binding );
		return null !== $current && $current->json() === $after->json();
	}

	/**
	 * The journal's fence is the row's identity, so the identity is written here,
	 * in the one statement that renames the journal: the row never holds an
	 * identity its journal is not bound to. Bytes an earlier binding of the row
	 * left under the new name are dropped first, while the row is at `$from` and
	 * nothing can read them, so they neither block the move nor come back to life.
	 *
	 * A handover adds the holder's retirement to the same unit: a transaction of
	 * the store's own, opened only once the probe shows no caller transaction,
	 * so its result is never an acknowledgment a caller could roll back.
	 *
	 * @inheritDoc
	 */
	public function rebind_identity( Trigger_Intent_Binding $from, Trigger_Intent_Binding $to, ?Identity_Handover $handover = null ): bool {
		$values = $from->values();
		$target = $to->values();
		if ( $values['identity_id'] === $target['identity_id'] || array_replace( $values, array( 'identity_id' => $target['identity_id'] ) ) !== $target ) {
			throw new \InvalidArgumentException( 'A trigger intent rebind changes the identity alone.' );
		}
		if ( null !== $handover && ( $handover->local_id() === $values['local_id'] || $handover->integration() !== $values['integration'] || $handover->identity_id() !== $target['identity_id'] ) ) {
			throw new \InvalidArgumentException( 'A handover gives the new identity up from another row of the same app.' );
		}
		$connection = $this->connection();
		$wpdb       = $this->wpdb;
		$table      = $wpdb->prefix . 'uap_options';
		$joins      = $this->joins( $from );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own prefixed tables; joins() is fully prepared.
		$this->sql( $connection, $wpdb->prepare( "DELETE o FROM {$table} o JOIN {$wpdb->prefix}uap_connections c ON c.id = %d {$joins} WHERE o.option_name = %s", $from->local_id(), $this->name( $to ) ) );
		for ( $attempt = 0; $attempt < self::REBIND_ATTEMPTS; ++$attempt ) {
			$moved = null === $handover ? $this->move( $connection, $from, $to ) : $this->hand_over( $connection, $from, $to, $handover );
			if ( true === $moved ) {
				return true;
			}
			if ( null === $moved || ! $this->binds( $connection, $from ) ) {
				return false;
			}
		}
		return false;
	}

	/** One fenced statement; true once the row reads back at `$to`. */
	private function move( \mysqli $connection, Trigger_Intent_Binding $from, Trigger_Intent_Binding $to ): bool {
		$this->sql( $connection, $this->rebind_sql( $from, $to, $this->read_on( $connection, $from ), false ) );
		return $this->binds( $connection, $to );
	}

	/**
	 * The holder's retirement and the row's move, in the store's own transaction.
	 * The holder is read under a lock, so the metadata and default flag it held
	 * are what it keeps and hands over; it gives the identity up before the row
	 * takes it, as `UNIQUE(integration, identity_id)` is checked row by row.
	 * Nothing is committed unless the row reads back at `$to`; any failure rolls
	 * the whole unit back.
	 *
	 * @param \mysqli                $connection The pinned connection.
	 * @param Trigger_Intent_Binding $from       The row's binding now.
	 * @param Trigger_Intent_Binding $to         The binding with the new identity.
	 * @param Identity_Handover      $handover   The row that holds the new identity.
	 * @return bool|null True once committed; false when the row or its journal moved first; null when the holder no longer holds the identity as named.
	 */
	private function hand_over( \mysqli $connection, Trigger_Intent_Binding $from, Trigger_Intent_Binding $to, Identity_Handover $handover ): ?bool {
		$this->sql( $connection, 'START TRANSACTION' );
		$committed = false;
		try {
			$holder = $this->holder_on( $connection, $handover );
			if ( null === $holder ) {
				return null;
			}
			$this->sql( $connection, $this->retire_sql( $handover, $holder['metadata'] ), true );
			$this->sql( $connection, $this->rebind_sql( $from, $to, $this->read_on( $connection, $from, true ), '1' === (string) $holder['is_default'] ), true );
			if ( ! $this->binds( $connection, $to, true ) ) {
				return false;
			}
			$this->sql( $connection, 'COMMIT', true );
			$committed = true;
			return true;
		} finally {
			if ( ! $committed ) {
				$this->roll_back( $connection );
			}
		}
	}

	/**
	 * The holder, locked for the transaction, while it is exactly as the
	 * handover names it.
	 *
	 * @return array{is_default: string, metadata: string|null}|null
	 */
	private function holder_on( \mysqli $connection, Identity_Handover $handover ): ?array {
		$wpdb   = $this->wpdb;
		$result = $this->sql(
			$connection,
			$wpdb->prepare(
				"SELECT h.is_default, h.metadata FROM {$wpdb->prefix}uap_connections h WHERE h.id = %d AND BINARY h.integration = BINARY %s AND BINARY h.connection_id = BINARY %s AND BINARY h.identity_id = BINARY %s AND BINARY h.platform_version = BINARY 'v3' FOR UPDATE",
				$handover->local_id(),
				$handover->integration(),
				$handover->connection_id(),
				$handover->identity_id()
			),
			true
		);
		if ( ! $result instanceof \mysqli_result ) {
			throw new \RuntimeException( 'Trigger intent storage did not provide a proven rowset.' );
		}
		try {
			$row = $result->fetch_assoc();
		} finally {
			$result->free();
		}
		if ( false === $row ) {
			throw new \RuntimeException( 'Trigger intent storage did not provide a proven rowset.' );
		}
		return $row;
	}

	/** The locked holder retires, not on the platform, and gives the identity and its default flag up. */
	private function retire_sql( Identity_Handover $handover, ?string $metadata ): string {
		$wpdb = $this->wpdb;
		return $wpdb->prepare(
			"UPDATE {$wpdb->prefix}uap_connections h SET h.identity_id = NULL, h.status = %s, h.metadata = %s, h.is_default = 0, h.updated_at = %s WHERE h.id = %d AND BINARY h.identity_id = BINARY %s",
			$handover->retired_status(),
			$handover->retired_metadata( $metadata ),
			current_time( 'mysql', true ),
			$handover->local_id(),
			$handover->identity_id()
		);
	}

	/** Unfiltered, and quiet: the server ends a transaction whose session is gone, and the failure that led here is the one reported. */
	private function roll_back( \mysqli $connection ): void {
		try {
			$connection->query( 'ROLLBACK' );
		} catch ( \Throwable $gone ) {
			unset( $gone );
		}
	}

	/**
	 * One statement: the row's identity, fenced on the whole `$from` binding, and
	 * the journal read for it, fenced on its exact bytes; with no journal, fenced
	 * on there still being none. A writer that lands first makes it match nothing.
	 *
	 * @param Trigger_Intent_Binding       $from          The row's binding now.
	 * @param Trigger_Intent_Binding       $to            The binding with the new identity.
	 * @param Trigger_Intent_Snapshot|null $before        The journal read under `$from`.
	 * @param bool                         $takes_default Whether the row takes its app's default from the holder it replaces.
	 * @return string
	 */
	private function rebind_sql( Trigger_Intent_Binding $from, Trigger_Intent_Binding $to, ?Trigger_Intent_Snapshot $before, bool $takes_default ): string {
		$wpdb     = $this->wpdb;
		$table    = $wpdb->prefix . 'uap_options';
		$joins    = $this->joins( $from );
		$identity = $to->values()['identity_id'];
		$now      = current_time( 'mysql', true );
		$default  = $takes_default ? 1 : 0;
		if ( null === $before ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own prefixed tables; joins() is fully prepared.
			return $wpdb->prepare( "UPDATE {$wpdb->prefix}uap_connections c {$joins} LEFT JOIN {$table} o ON o.option_name = %s SET c.identity_id = %s, c.is_default = GREATEST(c.is_default, %d), c.updated_at = %s WHERE c.id = %d AND o.option_id IS NULL", $this->name( $from ), $identity, $default, $now, $from->local_id() );
		}
		$after = $before->with(
			array(
				'binding' => $to->key(),
				'token'   => bin2hex( random_bytes( 32 ) ),
			)
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own prefixed tables; joins() is fully prepared.
		return $wpdb->prepare( "UPDATE {$wpdb->prefix}uap_connections c {$joins} JOIN {$table} o ON o.option_name = %s AND BINARY o.option_value = BINARY %s SET c.identity_id = %s, c.is_default = GREATEST(c.is_default, %d), c.updated_at = %s, o.option_name = %s, o.option_value = %s WHERE c.id = %d", $this->name( $from ), $before->json(), $identity, $default, $now, $this->name( $to ), $after->json(), $from->local_id() );
	}

	/** Whether the row is exactly at the binding, active, on this site; `$own` inside the store's own transaction. */
	private function binds( \mysqli $connection, Trigger_Intent_Binding $binding, bool $own = false ): bool {
		$wpdb  = $this->wpdb;
		$joins = $this->joins( $binding );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- joins() is fully prepared and interpolates no caller SQL.
		$result = $this->sql( $connection, $wpdb->prepare( "SELECT c.id FROM {$wpdb->prefix}uap_connections c {$joins} WHERE c.id = %d", $binding->local_id() ), $own );
		if ( ! $result instanceof \mysqli_result ) {
			throw new \RuntimeException( 'Trigger intent storage did not provide a proven rowset.' );
		}
		try {
			$row = $result->fetch_assoc();
		} finally {
			$result->free();
		}
		if ( false === $row ) {
			throw new \RuntimeException( 'Trigger intent storage did not provide a proven rowset.' );
		}
		return null !== $row;
	}

	/** The same joins fence reads, inserts and updates; collation cannot broaden a binding. */
	private function joins( Trigger_Intent_Binding $binding ): string {
		$wpdb = $this->wpdb;
		$v    = $binding->values();
		return $wpdb->prepare(
			"JOIN {$wpdb->prefix}uap_options s ON s.option_name = 'automator_platform_site_uuid' AND BINARY s.option_value = BINARY %s AND c.id = %d AND BINARY c.integration = BINARY %s AND BINARY c.connection_id = BINARY %s AND BINARY c.identity_id = BINARY %s AND BINARY c.status = BINARY 'active' AND BINARY c.platform_version = BINARY 'v3'",
			$v['site_uuid'],
			$v['local_id'],
			$v['integration'],
			$v['connection_id'],
			$v['identity_id']
		);
	}

	/** One read on the same pinned connection; absence is distinct from invalid storage. `$own` inside the store's own transaction. */
	private function read_on( \mysqli $connection, Trigger_Intent_Binding $binding, bool $own = false ): ?Trigger_Intent_Snapshot {
		$wpdb  = $this->wpdb;
		$joins = $this->joins( $binding );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- joins() is fully prepared and interpolates no caller SQL.
		$sql    = $wpdb->prepare( "SELECT o.option_value FROM {$wpdb->prefix}uap_options o JOIN {$wpdb->prefix}uap_connections c ON c.id = %d {$joins} WHERE o.option_name = %s", $binding->local_id(), $this->name( $binding ) );
		$result = $this->sql( $connection, $sql, $own );
		try {
			if ( ! $result instanceof \mysqli_result ) {
				// Equivalent: a native boolean's following member access reaches this same owned-failure catch.
				/** @infection-ignore-all */
				throw new \UnexpectedValueException();
			}
			try {
				$row = $result->fetch_assoc();
				if ( false === $row ) {
					throw new \UnexpectedValueException();
				}
			} finally {
				$result->free();
			}
		} catch ( \Throwable $failure ) {
			throw new \RuntimeException( 'Trigger intent storage did not provide a proven rowset.' );
		}
		if ( null === $row ) {
			return null;
		}
		try {
			$snapshot = Trigger_Intent_Snapshot::from_json( $row['option_value'] );
			if ( $snapshot->binding_key() !== $binding->key() ) {
				throw new \UnexpectedValueException();
			}
			return $snapshot;
		} catch ( \Throwable $failure ) {
			throw new \RuntimeException( 'Trigger intent storage is invalid; reconciliation cannot be inferred.' );
		}
	}

	/** Do not commit, roll back or durably acknowledge a caller-owned transaction. */
	private function connection(): \mysqli {
		$connection = $this->wpdb->dbh;
		if ( ! $connection instanceof \mysqli ) {
			throw new \RuntimeException( 'Trigger intent storage requires native mysqli.' );
		}
		return $connection;
	}

	/**
	 * Unfiltered guard immediately before native execution; filters cannot open
	 * a transaction after it. Outside the store's own transaction the session
	 * must be in autocommit with no caller transaction; inside it, that
	 * transaction must still be open, so a filter that ended it is never
	 * written through.
	 */
	private function guard( \mysqli $connection, bool $own ): void {
		$savepoint = 'automator_trigger_intent_' . bin2hex( random_bytes( 8 ) );
		if ( false === $connection->query( 'SAVEPOINT ' . $savepoint ) ) {
			throw new \RuntimeException( 'Trigger intent transaction state is unavailable.' );
		}
		try {
			$open    = false !== $connection->query( 'RELEASE SAVEPOINT ' . $savepoint );
			$missing = ! $open && 1305 === $connection->errno;
		} catch ( \mysqli_sql_exception $failure ) {
			$open    = false;
			$missing = 1305 === $failure->getCode();
		}
		if ( $own ? ! $open : ! $missing ) {
			throw new \RuntimeException( 'Trigger intent storage requires an available autocommit session; retry after the caller transaction.' );
		}
	}

	/**
	 * Never log SQL/proof data, reconnect, or retry a possibly committed mutation.
	 *
	 * @param \mysqli $connection The pinned connection.
	 * @param string  $sql        The statement.
	 * @param bool    $own        Whether it runs inside the store's own transaction.
	 * @return \mysqli_result|true
	 */
	private function sql( \mysqli $connection, string $sql, bool $own = false ) {
		try {
			$filtered = (string) Dispatcher::filter( 'query', $sql );
			$this->guard( $connection, $own );
			$result = $connection->query( $filtered );
			if ( false === $result ) {
				throw new \RuntimeException();
			}
			return $result;
		} catch ( \Throwable $failure ) {
			throw new \RuntimeException( 'Trigger intent storage is unavailable; the operation was not acknowledged.' );
		}
	}
	/**
	 * Journal option namespace, independent of registry metadata.
	 *
	 * @param Trigger_Intent_Binding $binding The binding.
	 * @return string
	 */
	private function name( Trigger_Intent_Binding $binding ): string {
		return 'automator_trigger_intent_' . $binding->key();
	}
}
