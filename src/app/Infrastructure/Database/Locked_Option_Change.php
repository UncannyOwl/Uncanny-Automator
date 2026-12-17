<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database;

use RuntimeException;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Locked_Option_Store;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Scoped_Lock_Store;
use Uncanny_Automator\App\Infrastructure\Database\Stores\Locked_Meta_Store;
use Uncanny_Automator\App\Infrastructure\Database\Stores\Automator_Option_Store;
use Uncanny_Automator\App\Infrastructure\Database\Stores\Site_Option_Store;
use Uncanny_Automator\App\Infrastructure\Database\Stores\Wp_Option_Store;
use wpdb;

/**
 * Changes a shared option from what the database holds now, under one database lock named for the option.
 *
 * An option several requests change (a list of connections, a queue of owed work) is read, changed in PHP and written
 * back whole. Two requests that do it at once lose one change, and a read the database did not answer, taken for
 * "nothing stored", writes back a list with everything else missing. A change here takes the option's lock
 * (`GET_LOCK`, freed by MySQL if PHP dies), reads the stored value strictly (from the database only, never a
 * cache; a failed read throws), hands it to the caller's callback, writes the result, reads the option back to confirm the write was kept, clears the
 * option's cache and releases the lock.
 *
 * Where the option is stored is a {@see Locked_Option_Store}: Automator's own table by default, or WordPress's
 * `wp_options` through {@see self::for_wordpress()}. Every writer of an option changes it through this class, or the
 * lock protects nothing.
 *
 * Rules the class keeps, and its callers with it:
 * - A failed read, a lock that stays held, and a write that was not kept each throw; nothing is written from a value
 *   that was not read.
 * - No lock is held across an HTTP call: a callback reads and decides, nothing else.
 * - One lock at a time: a callback never changes another option through this class. A change started inside another
 *   one throws, so two requests can never wait on each other's second lock.
 * - The wait is {@see self::WAIT} seconds at most.
 *
 * @since 8.3.0
 */
final class Locked_Option_Change {

	/**
	 * Seconds a change waits for the lock.
	 */
	public const WAIT = 5;

	/**
	 * Whether this request holds a change's lock now.
	 *
	 * @var bool
	 */
	private static $changing = false;

	/**
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * @var Locked_Option_Store
	 */
	private $store;

	/**
	 * @param wpdb|null               $wpdb  The database the lock is taken on; WordPress's by default.
	 * @param Locked_Option_Store|null $store Where the option is stored; Automator's own options by default.
	 */
	public function __construct( ?wpdb $wpdb = null, ?Locked_Option_Store $store = null ) {

		$this->wpdb  = $wpdb ?? $GLOBALS['wpdb'];
		$this->store = $store ?? new Automator_Option_Store();
	}

	/**
	 * A change to an option WordPress keeps in `wp_options` (read with `get_option()`), under the same lock and
	 * rules, with no move to another table.
	 *
	 * @param wpdb|null $wpdb The database the lock is taken on; WordPress's by default.
	 *
	 * @return self
	 */
	public static function for_wordpress( ?wpdb $wpdb = null ): self {

		$wpdb = $wpdb ?? $GLOBALS['wpdb'];

		return new self( $wpdb, new Wp_Option_Store( $wpdb ) );
	}

	/**
	 * A change to a network (site) option, read with `get_site_option()`, under the same lock and rules. On a network
	 * the option is a `wp_sitemeta` row of the network; on a single site WordPress keeps it in `wp_options`, and the
	 * change goes there.
	 *
	 * @param wpdb|null $wpdb       The database the lock is taken on; WordPress's by default.
	 * @param int|null  $network_id The network; the current one by default.
	 *
	 * @return self
	 */
	public static function for_network( ?wpdb $wpdb = null, ?int $network_id = null ): self {

		$wpdb = $wpdb ?? $GLOBALS['wpdb'];

		return new self( $wpdb, new Site_Option_Store( $wpdb, $network_id ) );
	}

	/**
	 * A change to one post or user meta row, under the same lock and rules ({@see Locked_Meta_Store}).
	 *
	 * @param string   $type   'post' or 'user'.
	 * @param int      $id     The post or user ID.
	 * @param string   $key    The meta key.
	 * @param callable $change Takes the stored value (null when no row exists) and returns the new one. It may throw to refuse the change.
	 *
	 * @return void
	 *
	 * @throws Locked_Option_Change_Busy_Exception When the lock is held too long, or the write was refused or not kept.
	 * @throws RuntimeException                    When the database did not answer the read, or the value cannot be read as stored.
	 */
	public static function change_meta( string $type, int $id, string $key, callable $change ): void {

		( new self( null, new Locked_Meta_Store() ) )->change( Locked_Meta_Store::name( $type, $id, $key ), $change, null, false, false );
	}

	/**
	 * Change an option under its lock.
	 *
	 * An unchanged result writes nothing. An empty result (`array()` or null) deletes the option when
	 * `$empty_deletes` is true.
	 *
	 * @param string   $option        The option name.
	 * @param callable $change        Takes the stored value (`$default_value` when none is stored) and returns the new one.
	 * @param mixed    $default_value The value of an option nothing is stored for.
	 * @param bool     $autoload      Whether the option autoloads, when it is written.
	 * @param bool     $empty_deletes Whether an empty result deletes the option.
	 * @param callable|null $accept Opts in to WordPress's update filters: the store runs them inside the lock with the value read, and this takes the value they left and returns whether it may be written; false refuses the change. A filter that keeps the stored value refuses it too. Without it no filter runs, as before.
	 *
	 * @return mixed The value now stored: the callback's result.
	 *
	 * @throws Locked_Option_Change_Refused_Exception When WordPress's update filters kept the stored value, or `$accept` refused the filtered one. Nothing was written.
	 * @throws Locked_Option_Change_Busy_Exception When the lock is held too long, the change is started inside another one, or the write was not kept.
	 * @throws RuntimeException                    When the database did not answer the read.
	 */
	public function change( string $option, callable $change, $default_value = array(), bool $autoload = false, bool $empty_deletes = true, ?callable $accept = null ) {

		if ( self::$changing ) {
			throw new Locked_Option_Change_Busy_Exception( 'An option is changed while another change holds its lock: one lock at a time.' );
		}

		$wpdb = $this->wpdb;
		// A store whose values are shared by the sites of a network names the lock for where they live, not for this site's prefix.
		$scope = $this->store instanceof Scoped_Lock_Store ? $this->store->lock_scope() : $wpdb->prefix;
		$lock  = 'automator_opt_' . substr( hash( 'sha256', DB_NAME . ':' . $scope . ':' . $option ), 0, 32 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An option's mutex must be taken on the database itself, never cached.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock, self::WAIT ) ) ) {
			throw new Locked_Option_Change_Busy_Exception( esc_html( sprintf( 'The option %s is being changed by another request.', $option ) ) );
		}

		self::$changing = true;
		$kept           = null;

		try {
			// Whatever this request cached is no answer: the value is read from the database.
			$this->store->forget( $option );
			$raw    = $this->store->read( $option );
			$before = null === $raw ? $default_value : $this->store->decode( $raw, $option );
			$after  = $change( $before );

			if ( $after === $before ) {
				return $after;
			}

			// For a caller that opted in with `$accept`: the filters WordPress runs before it saves a value, with the value
			// stored now (false when none is, as core passes it). A delete runs none.
			$old = null === $raw ? false : $before;

			// A value that is already stored as text is no update for a filter to veto.
			if ( null !== $accept && ! ( $empty_deletes && ( array() === $after || null === $after ) ) && $this->store->encode( $after ) !== $this->store->encode( $old ) ) {
				$filtered = $this->store->filter_update( $option, $after, $old );

				if ( $filtered === $old || $this->store->encode( $filtered ) === $this->store->encode( $old ) ) {
					throw new Locked_Option_Change_Refused_Exception( esc_html( sprintf( 'A filter kept the option %s as it was.', $option ) ) );
				}

				if ( ! $accept( $filtered ) ) {
					throw new Locked_Option_Change_Refused_Exception( esc_html( sprintf( 'The option %s was refused after its update filters ran.', $option ) ) );
				}

				$after = $filtered;
			}

			if ( $empty_deletes && ( array() === $after || null === $after ) ) {
				$deleted = $this->delete( $option, $raw );
				$kept    = $deleted ? array( Locked_Option_Store::DELETE, $before, null ) : null;
			} else {
				$written = $this->write( $option, $after, $raw, $autoload );
				$kept    = $written ? array( null === $raw ? Locked_Option_Store::INSERT : Locked_Option_Store::UPDATE, null === $raw ? null : $before, $after ) : null;
			}
		} finally {
			try {
				$this->store->forget( $option );
			} finally {
				// The guard stays set until the release was attempted, and the release runs whatever forget() did.
				try {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the mutex taken above.
					$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
				} finally {
					self::$changing = false;
				}
			}
		}

		// After the release, so a listener may change options itself.
		if ( null !== $kept ) {
			$this->store->announce( $option, $kept[0], $kept[1], $kept[2] );
		}

		return $after;
	}

	/**
	 * Write the option only while it still holds the value read, then read it back. The lock keeps two requests from
	 * fighting; the condition makes the write safe on its own: wpdb reconnects when MySQL drops the connection and
	 * replays the query on a new session, which holds no lock, so a replayed write could overwrite a change another
	 * request made after the lock was freed. A conditional write replayed that late changes nothing.
	 *
	 * @param string      $option   The option name.
	 * @param mixed       $value    The new value.
	 * @param string|null $raw      The stored value read under the lock; null when nothing was stored.
	 * @param bool        $autoload Whether a new option autoloads.
	 *
	 * @return bool Whether this request changed a row: a write that matched what was stored changed none, and announces nothing.
	 *
	 * @throws Locked_Option_Change_Busy_Exception When the option no longer holds the value read, or the write was not kept.
	 */
	private function write( string $option, $value, ?string $raw, bool $autoload ): bool {

		$store = $this->store;

		if ( null === $raw ) {
			// An insert fails when a row exists now: another request stored the option since the read.
			$changed = $store->insert( $option, $value, $autoload );
		} else {
			$changed = $store->update_if_unchanged( $option, $value, $raw );
		}

		$store->forget( $option );

		try {
			$kept = $store->encode( $value ) === $store->read( $option );
		} catch ( RuntimeException $unread ) {
			// The database said it changed the row; only the confirming read failed. Called not kept, the change
			// would be reported as lost, its hooks skipped, and a retry would find it already made.
			$kept = $changed;
		}

		if ( ! $kept ) {
			throw new Locked_Option_Change_Busy_Exception( esc_html( sprintf( 'The option %s was not kept.', $option ) ) );
		}

		return $changed;
	}

	/**
	 * Delete the option only while it still holds the value read, and check it is gone.
	 *
	 * @param string      $option The option name.
	 * @param string|null $raw    The stored value read under the lock; null when nothing was stored.
	 *
	 * @return bool Whether this request deleted a row.
	 *
	 * @throws Locked_Option_Change_Busy_Exception When the option is still stored.
	 */
	private function delete( string $option, ?string $raw ): bool {

		$deleted = null !== $raw && $this->store->delete_if_unchanged( $option, $raw );

		$this->store->forget( $option );

		try {
			$gone = null === $this->store->read( $option );
		} catch ( RuntimeException $unread ) {
			// As for a write: the database said it deleted the row.
			$gone = $deleted;
		}

		if ( ! $gone ) {
			throw new Locked_Option_Change_Busy_Exception( esc_html( sprintf( 'The option %s was not deleted.', $option ) ) );
		}

		return $deleted;
	}
}
