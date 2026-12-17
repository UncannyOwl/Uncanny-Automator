<?php
/** Durable account-adoption intent, independent of HTTP idempotency expiry. @package Uncanny_Automator */
declare(strict_types=1);

namespace Uncanny_Automator\App\Infrastructure\Database\Stores;

use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Account_Adoption_Store;

/**
 * One non-autoloaded row per app. Atomic compare-and-swap makes cancellation
 * win over stale replies without holding a database lock across HTTP.
 *
 * @since 8.3.0
 */
final class WP_Account_Adoption_Store implements Account_Adoption_Store {

	/** A stop reason: an answer's outcome name, never its description. */
	private const REASON = '/\A[a-z][a-z_]{0,31}\z/';

	/** Read an existing intent without changing its state or creating a sentinel. */
	public function operation_id( string $app ): ?string {
		$row = $this->read( $app );
		return null === $row ? null : $row['operation'];
	}

	private \wpdb $wpdb;

	/** Use the current site's database connection. */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/** Recover one UUID indefinitely; a different context never silently replaces it. */
	public function operation( string $app, string $fingerprint ): ?string {
		$this->validate_fingerprint( $fingerprint );
		$row = $this->read( $app );
		if ( null === $row ) {
			$this->insert( $app, $this->new_row( $fingerprint, 'pending' ) );
			$row = $this->read( $app );
		}
		return null !== $row && $fingerprint === $row['fingerprint'] && in_array( $row['state'], array( 'pending', 'confirmed' ), true ) ? $row['operation'] : null;
	}

	/** A repeated answer can repair local registry persistence, but cannot switch accounts. */
	public function confirm( string $app, string $operation, string $fingerprint, string $connection ): bool {
		$this->validate_fingerprint( $fingerprint );
		if ( '' === trim( $connection ) || strlen( $connection ) > 255 ) {
			throw new \InvalidArgumentException( 'A connection identifier is required.' );
		}
		$row = $this->read( $app );
		if ( null === $row || $operation !== $row['operation'] || $fingerprint !== $row['fingerprint'] ) {
			return false;
		}
		if ( 'confirmed' === $row['state'] ) {
			return $connection === $row['connection'];
		}
		if ( 'pending' !== $row['state'] ) {
			return false;
		}
		$next               = $row;
		$next['state']      = 'confirmed';
		$next['connection'] = $connection;
		return $this->replace( $app, $row, $next );
	}

	/** Registry rows alone are not proof that a cancelled adoption is still authorized. */
	public function connection( string $app, string $fingerprint ): ?string {
		$this->validate_fingerprint( $fingerprint );
		$row = $this->read( $app );
		return null !== $row && 'confirmed' === $row['state'] && $fingerprint === $row['fingerprint'] ? $row['connection'] : null;
	}

	/**
	 * Persist the local fence before deleting credentials or calling the platform.
	 * The fence keeps the connection a confirmed intent named, so the
	 * cancellation can retire it; it never authorizes it again.
	 */
	public function cancel( string $app ): string {
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			$row = $this->read( $app );
			if ( null === $row ) {
				$this->insert( $app, $this->new_row( '', 'cancelled' ) );
				continue;
			}
			if ( in_array( $row['state'], array( 'cancelling', 'cancelled' ), true ) ) {
				return $row['operation'];
			}
			$next          = $row;
			$next['state'] = 'cancelling';
			if ( $this->replace( $app, $row, $next ) ) {
				return $row['operation'];
			}
		}
		throw new \RuntimeException( 'Account adoption changed concurrently; retry the cancellation.' );
	}

	/**
	 * A terminal answer fences its original intent, including a simultaneous
	 * confirmation, and keeps the answer as the reason. The reason is stored
	 * only on a fenced row: a live intent has none.
	 */
	public function stop( string $app, string $operation, string $fingerprint, string $reason = '' ): bool {
		$this->validate_fingerprint( $fingerprint );
		if ( '' !== $reason && 1 !== preg_match( self::REASON, $reason ) ) {
			throw new \InvalidArgumentException( 'A stop reason is an outcome name.' );
		}
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			$row = $this->read( $app );
			if ( null === $row || $operation !== $row['operation'] || $fingerprint !== $row['fingerprint'] ) {
				return false;
			}
			if ( in_array( $row['state'], array( 'cancelling', 'cancelled' ), true ) ) {
				return true;
			}
			$next          = $row;
			$next['state'] = 'cancelling';
			if ( '' !== $reason ) {
				$next['reason'] = $reason;
			}
			if ( $this->replace( $app, $row, $next ) ) {
				return true;
			}
		}
		throw new \RuntimeException( 'Account adoption changed concurrently; retry stopping the original operation.' );
	}

	/**
	 * The reason a fenced intent for this context was stopped with.
	 *
	 * @since 8.3.0
	 */
	public function stop_reason( string $app, string $fingerprint ): ?string {
		$this->validate_fingerprint( $fingerprint );
		$row = $this->read( $app );
		return null !== $row && $fingerprint === $row['fingerprint'] && isset( $row['reason'] ) ? $row['reason'] : null;
	}

	/** Read owed cancellation without starting or replacing an operation. */
	public function cancellation( string $app ): ?string {
		$row = $this->read( $app );
		return null !== $row && 'cancelling' === $row['state'] ? $row['operation'] : null;
	}

	/**
	 * Read a pending or confirmed operation without starting or replacing one.
	 *
	 * @since 8.3.0
	 */
	public function live_operation( string $app ): ?string {
		$row = $this->read( $app );
		return null !== $row && in_array( $row['state'], array( 'pending', 'confirmed' ), true ) ? $row['operation'] : null;
	}

	/**
	 * The connection a cancelling or cancelled intent had confirmed. It
	 * authorizes nothing ({@see connection()}): it names the row the
	 * cancellation retires.
	 *
	 * @since 8.3.0
	 */
	public function fenced_connection( string $app ): ?string {
		$row = $this->read( $app );
		return null !== $row && in_array( $row['state'], array( 'cancelling', 'cancelled' ), true ) && '' !== $row['connection'] ? $row['connection'] : null;
	}

	/**
	 * Follow a rebind of the connection to a new id for the same account. One
	 * compare-and-swap: an intent that changed meanwhile (a disconnect, a new
	 * consent) is left as it is, and a pending intent names no connection yet.
	 *
	 * @since 8.3.0
	 */
	public function follow( string $app, string $previous_connection, string $connection ): bool {
		if ( '' === trim( $connection ) || strlen( $connection ) > 255 ) {
			throw new \InvalidArgumentException( 'A connection identifier is required.' );
		}
		// Another writer may change the intent between the read and the swap: read it again, so a follow is never lost
		// to a race, only refused when the intent no longer names the old connection.
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			$row = $this->read( $app );
			if ( null === $row || '' === $previous_connection || $previous_connection !== $row['connection'] || 'pending' === $row['state'] ) {
				return false;
			}
			$next               = $row;
			$next['connection'] = $connection;
			if ( $this->replace( $app, $row, $next ) ) {
				return true;
			}
		}
		throw new \RuntimeException( 'Account adoption kept changing while its connection was followed.' );
	}

	/**
	 * The platform answered that it did not cancel this operation, so the fence
	 * protects nothing it applied: the intent goes back to what it was. One
	 * compare-and-swap; a stop's reason is a platform answer and is never lifted.
	 *
	 * @since 8.3.0
	 */
	public function reopen( string $app, string $operation ): bool {
		$row = $this->read( $app );
		if ( null === $row || $operation !== $row['operation'] || 'cancelling' !== $row['state'] || isset( $row['reason'] ) || '' === $row['fingerprint'] ) {
			return false;
		}
		$next          = $row;
		$next['state'] = '' === $row['connection'] ? 'pending' : 'confirmed';
		unset( $next['attempts'] );
		return $this->replace( $app, $row, $next );
	}

	/**
	 * Count one cancellation request for the operation, before it is sent: a refusal can reopen the operation only
	 * once every request sent for it was refused. One compare-and-swap; false when the operation is not the one
	 * being cancelled.
	 *
	 * @since 8.3.0
	 */
	public function note_cancel_sent( string $app, string $operation ): bool {
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			$row = $this->read( $app );
			if ( null === $row || $operation !== $row['operation'] || 'cancelling' !== $row['state'] ) {
				return false;
			}
			$next             = $row;
			$next['attempts'] = array(
				'sent'    => $this->attempts( $row )['sent'] + 1,
				'refused' => $this->attempts( $row )['refused'],
			);
			if ( $this->replace( $app, $row, $next ) ) {
				return true;
			}
		}
		throw new \RuntimeException( 'Account adoption changed concurrently; retry the cancellation.' );
	}

	/**
	 * The platform answered one cancellation request that it applied nothing. That proves nothing about another
	 * request for the same operation: only when every request sent was refused, and `$reopen` asks for it, does the
	 * operation go back to what it was ({@see reopen()}'s rule). One compare-and-swap.
	 *
	 * @since 8.3.0
	 *
	 * @return bool Whether the operation was reopened.
	 */
	public function note_cancel_refused( string $app, string $operation, bool $reopen ): bool {
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			$row = $this->read( $app );
			if ( null === $row || $operation !== $row['operation'] || 'cancelling' !== $row['state'] ) {
				return false;
			}
			$attempts = $this->attempts( $row );
			$refused  = min( $attempts['sent'], $attempts['refused'] + 1 );
			$next     = $row;
			if ( $reopen && $refused >= $attempts['sent'] && ! isset( $row['reason'] ) && '' !== $row['fingerprint'] ) {
				unset( $next['attempts'] );
				$next['state'] = '' === $row['connection'] ? 'pending' : 'confirmed';
			} else {
				$next['attempts'] = array(
					'sent'    => $attempts['sent'],
					'refused' => $refused,
				);
			}
			if ( $this->replace( $app, $row, $next ) ) {
				return 'cancelling' !== $next['state'];
			}
		}
		throw new \RuntimeException( 'Account adoption changed concurrently; retry the cancellation.' );
	}

	/**
	 * The cancellation requests counted for a cancelling row.
	 *
	 * @return array{sent: int, refused: int}
	 */
	private function attempts( array $row ): array {
		$attempts = is_array( $row['attempts'] ?? null ) ? $row['attempts'] : array();
		return array(
			'sent'    => (int) ( $attempts['sent'] ?? 0 ),
			'refused' => (int) ( $attempts['refused'] ?? 0 ),
		);
	}

	/** A late ACK for an older generation must not end a newer operation. */
	public function acknowledge_cancel( string $app, string $operation ): bool {
		$row = $this->read( $app );
		if ( null === $row || $operation !== $row['operation'] ) {
			return false;
		}
		if ( 'cancelled' === $row['state'] ) {
			return true;
		}
		if ( 'cancelling' !== $row['state'] ) {
			return false;
		}
		$next          = $row;
		$next['state'] = 'cancelled';
		unset( $next['attempts'] );
		return $this->replace( $app, $row, $next );
	}

	/** Called only by an explicit reconnect after the previous cancellation is acknowledged. */
	public function restart( string $app, string $cancelled_operation, string $fingerprint ): ?string {
		$this->validate_fingerprint( $fingerprint );
		$row = $this->read( $app );
		if ( null === $row || 'cancelled' !== $row['state'] || $cancelled_operation !== $row['operation'] ) {
			return null;
		}
		$next = $this->new_row( $fingerprint, 'pending' );
		return $this->replace( $app, $row, $next ) ? $next['operation'] : null;
	}

	/**
	 * The platform decided nothing for a stale attempt, so a new UUID (and so a new
	 * HTTP key) is safe. One compare-and-swap: a cancel that lands first wins.
	 *
	 * @since 8.3.0
	 */
	public function renew( string $app, string $stale_operation, string $fingerprint ): ?string {
		$this->validate_fingerprint( $fingerprint );
		$row = $this->read( $app );
		if ( null === $row || 'pending' !== $row['state'] || $stale_operation !== $row['operation'] || $fingerprint !== $row['fingerprint'] ) {
			return null;
		}
		$next = $this->new_row( $fingerprint, 'pending' );
		return $this->replace( $app, $row, $next ) ? $next['operation'] : null;
	}

	/**
	 * The new grant of a revoked connection's account replaces the operation the
	 * sign-in left live, under a new UUID (and so a new HTTP key), and the old
	 * operation is never cancelled. One compare-and-swap: a cancel that lands
	 * first wins, and its cancellation is finished before any new operation.
	 *
	 * @since 8.3.0
	 */
	public function supersede( string $app, string $live_operation, string $fingerprint ): ?string {
		$this->validate_fingerprint( $fingerprint );
		$row = $this->read( $app );
		if ( null === $row || ! in_array( $row['state'], array( 'pending', 'confirmed' ), true ) || $live_operation !== $row['operation'] ) {
			return null;
		}
		$next = $this->new_row( $fingerprint, 'pending' );
		return $this->replace( $app, $row, $next ) ? $next['operation'] : null;
	}

	/** Internal JSON data only; consumers use the intent methods and scalar identifiers. */
	private function new_row( string $fingerprint, string $state ): array {
		return array(
			'operation'   => wp_generate_uuid4(),
			'fingerprint' => $fingerprint,
			'state'       => $state,
			'connection'  => '',
		);
	}

	/** A failed or corrupt read is never an absent row. */
	private function read( string $app ): ?array {
		$wpdb = $this->wpdb;
		$name = $this->name( $app );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Authorization state must bypass option caches.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->prefix}uap_options WHERE option_name = %s", $name ) );
		if ( '' !== $wpdb->last_error ) {
			throw new \RuntimeException( 'Account adoption storage is unavailable.' );
		}
		if ( null === $raw ) {
			return null;
		}
		$row = json_decode( $raw, true );
		if ( ! is_array( $row ) || 4 + (int) array_key_exists( 'reason', $row ) + (int) array_key_exists( 'attempts', $row ) !== count( $row ) || ! $this->valid_reason( $row ) || ! $this->valid_attempts( $row )
			|| ! is_string( $row['operation'] ?? null ) || ! wp_is_uuid( $row['operation'], 4 )
			|| ! is_string( $row['fingerprint'] ?? null )
			|| ! in_array( $row['state'] ?? null, array( 'pending', 'confirmed', 'cancelling', 'cancelled' ), true )
			|| ! is_string( $row['connection'] ?? null )
			|| ( '' === $row['fingerprint'] ? 'cancelled' !== $row['state'] : 1 !== preg_match( '/\A[0-9a-f]{64}\z/', $row['fingerprint'] ) )
			|| ( 'confirmed' === $row['state'] && '' === trim( $row['connection'] ) )
			|| ( 'pending' === $row['state'] && '' !== $row['connection'] )
		) {
			throw new \RuntimeException( 'Account adoption storage is invalid; reconnect cannot be inferred.' );
		}
		$row['raw'] = $raw;
		return $row;
	}

	/** The cancellation requests counted, when a row has them, are two counts on a cancelling row. */
	private function valid_attempts( array $row ): bool {
		if ( ! array_key_exists( 'attempts', $row ) ) {
			return true;
		}
		$attempts = $row['attempts'];
		return 'cancelling' === ( $row['state'] ?? null ) && is_array( $attempts ) && 2 === count( $attempts )
			&& is_int( $attempts['sent'] ?? null ) && is_int( $attempts['refused'] ?? null ) && 0 <= $attempts['refused'] && $attempts['refused'] <= $attempts['sent'];
	}

	/** A stop's reason, when a row has one, is an outcome name on a fenced row. */
	private function valid_reason( array $row ): bool {
		return ! array_key_exists( 'reason', $row )
			|| ( is_string( $row['reason'] ) && 1 === preg_match( self::REASON, $row['reason'] ) && in_array( $row['state'] ?? null, array( 'cancelling', 'cancelled' ), true ) );
	}

	/** An insert race keeps the first writer's UUID. No existing state is overwritten. */
	private function insert( string $app, array $row ): void {
		$wpdb = $this->wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Insert once; the unique option name arbitrates simultaneous starts.
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->prefix}uap_options (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_name = option_name", $this->name( $app ), wp_json_encode( $row, JSON_THROW_ON_ERROR ) ) );
		if ( false === $result ) {
			throw new \RuntimeException( 'Account adoption could not be persisted.' );
		}
	}

	/** Compare exact stored bytes: case-insensitive MySQL collations must not weaken a fence. */
	private function replace( string $app, array $before, array $after ): bool {
		$wpdb = $this->wpdb;
		unset( $after['raw'] );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic CAS owns every transition; no cache can authorize one.
		$result = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}uap_options SET option_value = %s WHERE option_name = %s AND BINARY option_value = BINARY %s", wp_json_encode( $after, JSON_THROW_ON_ERROR ), $this->name( $app ), $before['raw'] ) );
		if ( false === $result ) {
			throw new \RuntimeException( 'Account adoption could not be persisted.' );
		}
		return 1 === $result;
	}

	/** Keep option names unambiguous; callers pass the platform's app slug, by the platform's own rule (`constant-contact`). */
	private function name( string $app ): string {
		if ( 1 !== preg_match( '/\A[a-z][a-z0-9_-]{0,63}\z/', $app ) ) {
			throw new \InvalidArgumentException( 'Invalid account adoption app.' );
		}
		return 'automator_account_adoption_' . $app;
	}

	/** Only a digest belongs here, never the underlying credential or license. */
	private function validate_fingerprint( string $fingerprint ): void {
		if ( 1 !== preg_match( '/\A[0-9a-f]{64}\z/', $fingerprint ) ) {
			throw new \InvalidArgumentException( 'Account adoption needs a context digest.' );
		}
	}
}
