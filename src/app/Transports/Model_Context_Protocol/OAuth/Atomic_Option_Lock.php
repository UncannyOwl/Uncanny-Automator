<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth;

// phpcs:disable PSR2.Methods.FunctionClosingBrace.SpacingBeforeClose -- Deliberate breathing room at function boundaries.

/**
 * Provides atomic, site-local lock ownership through the options table.
 *
 * WordPress add_option() may overwrite a row during concurrent insertion, and
 * its cache can return an owner that no longer exists in the database. This
 * boundary therefore performs direct unique inserts and value-conditional
 * deletes for acquisition, stale takeover, and release.
 *
 * @since 7.4.1
 */
final class Atomic_Option_Lock {

	/**
	 * WordPress database adapter.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Whether the lock is stored as "<expiry>.<owner as digits>" instead of an array.
	 *
	 * One lock needs this: the allocation refresh lease, which versions up to
	 * 8.1.1 stored as a bare expiry time and read with is_numeric(). While a
	 * site updates, PHP workers on the old and the new code run side by side for
	 * a few seconds. In this format each honors a live lease the other wrote,
	 * and an owner is still named, so only the worker that took a lease gives
	 * it back.
	 *
	 * @var bool
	 */
	private bool $legacy_numeric_expiry;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|null $wpdb WordPress database adapter.
	 * @param bool       $legacy_numeric_expiry Keep the value readable by workers that expect a numeric expiry.
	 */
	public function __construct( $wpdb = null, bool $legacy_numeric_expiry = false ) {

		$this->wpdb                  = null !== $wpdb ? $wpdb : $GLOBALS['wpdb'];
		$this->legacy_numeric_expiry = $legacy_numeric_expiry;

	}

	/**
	 * Acquire an option-backed lock through a unique database insert.
	 *
	 * @param string    $lock_name Lock option name.
	 * @param int       $ttl Lock lifetime in seconds.
	 * @param int|float $wait_seconds Maximum seconds to wait.
	 * @return string|false Lock owner identifier or false on timeout.
	 */
	public function acquire( string $lock_name, int $ttl, $wait_seconds ) {

		$owner    = wp_generate_uuid4();
		$deadline = microtime( true ) + max( 0, (float) $wait_seconds );

		while ( true ) {
			$now        = microtime( true );
			$expires_at = $now + max( 1, $ttl );
			$lock       = $this->legacy_numeric_expiry
				? (int) $expires_at . '.' . $this->numeric_owner( $owner )
				: array(
					'owner'      => $owner,
					'expires_at' => $expires_at,
				);

			if ( $this->insert( $lock_name, $lock ) ) {
				return $owner;
			}

			if ( $this->remove_stale_lock( $lock_name, $now ) ) {
				continue;
			}

			if ( $now >= $deadline ) {
				return false;
			}

			usleep( 50000 );
		}

	}

	/**
	 * Release a lock only if the database still contains this owner's value.
	 *
	 * @param string $lock_name Lock option name.
	 * @param string $owner Expected owner identifier.
	 * @return bool Whether the owned lock was removed.
	 */
	public function release( string $lock_name, string $owner ): bool {

		$stored_value = $this->read_stored_value( $lock_name );

		if ( false === $stored_value ) {
			return false;
		}

		$lock = automator_safe_unserialize( $stored_value );

		if ( ! $this->is_owned_by( $lock, $owner ) ) {
			return false;
		}

		return $this->delete_if_unchanged( $lock_name, $stored_value );

	}

	/**
	 * Whether an owner holds this lock right now.
	 *
	 * This reads the database and takes nothing. A malformed or expired value
	 * is not a held lock: the next acquire() replaces it.
	 *
	 * @since 8.1.2
	 *
	 * @param string $lock_name Lock option name.
	 * @return bool Whether an unexpired owner is stored.
	 */
	public function is_held( string $lock_name ): bool {

		$stored_value = $this->read_stored_value( $lock_name );

		if ( false === $stored_value ) {
			return false;
		}

		return ! $this->is_stale( automator_safe_unserialize( $stored_value ), microtime( true ) );

	}

	// -------------------------------------------------------------------------
	// Atomic persistence.
	// -------------------------------------------------------------------------

	/**
	 * Insert one lock without permitting duplicate-key updates.
	 *
	 * @param string       $lock_name Lock option name.
	 * @param array|string $lock Lock value.
	 * @return bool Whether this request inserted the unique row.
	 */
	private function insert( string $lock_name, $lock ): bool {

		$wpdb = $this->wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $wpdb->prepare(
			"INSERT IGNORE INTO `{$wpdb->options}` (option_name, option_value, autoload) VALUES (%s, %s, %s)",
			$lock_name,
			maybe_serialize( $lock ),
			'no'
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$inserted = 1 === (int) $this->wpdb->query( $query );

		if ( $inserted ) {
			$this->clear_option_cache( $lock_name );
		}

		return $inserted;

	}

	/**
	 * Read the current lock value without consulting the option cache.
	 *
	 * @param string $lock_name Lock option name.
	 * @return string|false Serialized option value or false when absent.
	 */
	private function read_stored_value( string $lock_name ) {

		$wpdb = $this->wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $wpdb->prepare(
			"SELECT option_value FROM `{$wpdb->options}` WHERE option_name = %s LIMIT 1",
			$lock_name
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$stored_value = $this->wpdb->get_var( $query );

		return is_string( $stored_value ) ? $stored_value : false;

	}

	/**
	 * Delete exactly the lock value that was inspected.
	 *
	 * A contender that replaced an expired value between the read and delete
	 * remains protected because its serialized value no longer matches.
	 *
	 * @param string $lock_name Lock option name.
	 * @param string $stored_value Exact serialized value previously read.
	 * @return bool Whether that exact row was deleted.
	 */
	private function delete_if_unchanged( string $lock_name, string $stored_value ): bool {

		$wpdb = $this->wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$query = $wpdb->prepare(
			"DELETE FROM `{$wpdb->options}` WHERE option_name = %s AND BINARY option_value = %s",
			$lock_name,
			$stored_value
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$deleted = 1 === (int) $this->wpdb->query( $query );

		if ( $deleted ) {
			$this->clear_option_cache( $lock_name );
		}

		return $deleted;

	}

	// -------------------------------------------------------------------------
	// Ownership and expiry.
	// -------------------------------------------------------------------------

	/**
	 * Remove a malformed or expired lock only if its value is unchanged.
	 *
	 * @param string    $lock_name Lock option name.
	 * @param int|float $now Current timestamp.
	 * @return bool Whether the inspected stale row was removed.
	 */
	private function remove_stale_lock( string $lock_name, $now ): bool {

		$stored_value = $this->read_stored_value( $lock_name );

		if ( false === $stored_value ) {
			return false;
		}

		$lock = automator_safe_unserialize( $stored_value );

		if ( ! $this->is_stale( $lock, $now ) ) {
			return false;
		}

		return $this->delete_if_unchanged( $lock_name, $stored_value );

	}

	/**
	 * Determine whether a stored lock is malformed or expired.
	 *
	 * @param mixed     $lock Stored lock value.
	 * @param int|float $now Current timestamp.
	 * @return bool Whether another request may replace the lock.
	 */
	private function is_stale( $lock, $now ): bool {

		if ( $this->legacy_numeric_expiry && is_numeric( $lock ) ) {
			return (int) $lock <= (int) $now;
		}

		if ( ! is_array( $lock ) || ! isset( $lock['owner'], $lock['expires_at'] ) ) {
			return true;
		}

		if ( ! is_string( $lock['owner'] ) || ! is_numeric( $lock['expires_at'] ) ) {
			return true;
		}

		return (float) $lock['expires_at'] <= (float) $now;

	}

	/**
	 * Determine whether a lock still belongs to the supplied request.
	 *
	 * @param mixed  $lock Stored lock value.
	 * @param string $owner Expected owner identifier.
	 * @return bool Whether release is authorized.
	 */
	private function is_owned_by( $lock, string $owner ): bool {

		if ( $this->legacy_numeric_expiry && is_string( $lock ) && is_numeric( $lock ) ) {
			$parts = explode( '.', $lock, 2 );

			return isset( $parts[1] ) && hash_equals( $this->numeric_owner( $owner ), $parts[1] );
		}

		return is_array( $lock )
			&& isset( $lock['owner'] )
			&& is_string( $lock['owner'] )
			&& hash_equals( $lock['owner'], $owner );

	}

	/**
	 * Encode the UUID as decimal digits after the expiry's decimal point.
	 *
	 * ASCII hex characters encode as 30–39 or 61–66. Older workers can
	 * cast the numeric string to an integer and get the same expiry.
	 *
	 * @param string $owner UUID returned when acquiring the lock.
	 * @return string Digits identifying the owner without rounding.
	 */
	private function numeric_owner( string $owner ): string {
		return bin2hex( str_replace( '-', '', $owner ) );
	}

	/**
	 * Invalidate WordPress option caches after direct persistence.
	 *
	 * Lock rows are inserted with autoload off and read straight from the
	 * database, so `alloptions` never holds them and must not be evicted here:
	 * doing so forced every concurrent request on an object-cache site to
	 * reload the whole autoloaded option set twice per tool use. The small
	 * "known missing" list is still dropped, because callers that persist
	 * their own non-autoloaded rows under this lock rely on that reset.
	 *
	 * @param string $lock_name Lock option name.
	 * @return void
	 */
	private function clear_option_cache( string $lock_name ): void {

		wp_cache_delete( $lock_name, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

	}
}
