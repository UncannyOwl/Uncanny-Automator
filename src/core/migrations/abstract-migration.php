<?php

namespace Uncanny_Automator\Migrations;

/**
 * Abstract class Migration.
 *
 * @package Uncanny_Automator
 */
abstract class Migration {

	const OPTION_NAME        = 'automator_migrations';
	const AUTOMATOR_PATH     = 'uncanny-automator/uncanny-automator.php';
	const AUTOMATOR_PRO_PATH = 'uncanny-automator-pro/uncanny-automator-pro.php';

	/**
	 * Prefix of the MySQL advisory lock one request holds while it runs a migration.
	 *
	 * The lock itself is lock_name(): one per site.
	 *
	 * @since 8.0.0
	 *
	 * @var string
	 */
	const LOCK_NAME = 'automator_migrations';

	/**
	 * name
	 *
	 * Required parameter
	 *
	 * @var string
	 */
	public $name;

	/**
	 * Register the migration to run at the end of the request.
	 *
	 * @param string $name Unique migration name, recorded once it completes.
	 *
	 * @return void
	 */
	public function __construct( $name ) {

		$this->name = $name;

		add_action( 'shutdown', array( $this, 'maybe_run_migration' ) );
	}

	/**
	 * complete
	 *
	 * Run this function when the migration successfully completed. This will make sure it will never run again.
	 *
	 * @return void
	 */
	public function complete() {

		$name = $this->name;

		// One change under the option's lock, from the stored value: a failed read stamps nothing (the migration
		// runs again on a later request) and a stamp another request wrote meanwhile stays.
		$stamped = self::change_stamps(
			static function ( array $migrations ) use ( $name ) {
				$migrations[ $name ] = time();
				return $migrations;
			}
		);

		if ( ! $stamped ) {
			return;
		}

		automator_log( 'Migration completed', $name, true );
	}

	/**
	 * Change the completion stamps under the option's lock.
	 *
	 * Every writer of `automator_migrations` goes through here. A read the database did not answer, or a lock that
	 * stays held, changes nothing and returns false, so the stamps already stored are never replaced by a list built
	 * from nothing.
	 *
	 * @since 8.3.0
	 *
	 * @param callable $change Takes the stored stamps (array of name => time) and returns the new ones.
	 *
	 * @return bool Whether the stamps were changed (or already as asked).
	 */
	public static function change_stamps( callable $change ) {

		try {
			self::copy_legacy_stamps();

			( new \Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change() )->change(
				self::OPTION_NAME,
				static function ( $stored ) use ( $change ) {
					return $change( is_array( $stored ) ? $stored : array() );
				},
				array(),
				false,
				false
			);
		} catch ( \RuntimeException $unchanged ) {
			automator_log( 'The migration stamps were not changed: ' . $unchanged->getMessage(), self::OPTION_NAME, true );
			return false;
		}

		return true;
	}

	/**
	 * Give a site whose stamps are still only in `wp_options` its own `uap_options` row.
	 *
	 * The strict read falls back to `wp_options`, but the locked write changes `uap_options` alone: with no row there
	 * it would find nothing to update. An insert is refused when a row exists, so a copy another request made stands.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the database did not answer.
	 */
	private static function copy_legacy_stamps() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the table itself, not a cache.
		$own = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->prefix}uap_options WHERE option_name = %s", self::OPTION_NAME ) );

		if ( '' !== (string) $wpdb->last_error ) {
			throw new \RuntimeException( 'Reading the migration stamps failed.' );
		}

		if ( null !== $own ) {
			return;
		}

		$legacy = automator_options()->get_stored_value_strictly( self::OPTION_NAME );

		if ( null !== $legacy ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- INSERT IGNORE keeps a row another request added.
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}uap_options (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPTION_NAME, $legacy ) );

			// The older copy goes only once the stamps are confirmed in `uap_options`: the scheduled copy of
			// `wp_options` upserts over it, and would replace the stamps changed since with this older value.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the table itself, not a cache.
			$copied = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->prefix}uap_options WHERE option_name = %s", self::OPTION_NAME ) );

			if ( null === $copied || '' !== (string) $wpdb->last_error ) {
				throw new \RuntimeException( 'The migration stamps were not copied to uap_options.' );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Conditional on the copied value.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}options WHERE option_name = %s AND option_value = %s", self::OPTION_NAME, $legacy ) );
		}
	}

	/**
	 * maybe_run_migration
	 *
	 * Runs the migration if it should run.
	 *
	 * Every request runs migrations at shutdown until they complete, so two can
	 * reach the same one at once and interleave their writes. One request at a
	 * time runs them; a request that cannot take the lock leaves the work to a
	 * later request.
	 *
	 * The completion record is read before conditions_met(): a migration's
	 * condition is often a database query, and a finished migration must not
	 * run it on every request.
	 *
	 * @since 8.0.0 Runs under a lock shared by every migration.
	 * @since 8.3.0 Reads the completion record before conditions_met().
	 *
	 * @return void
	 */
	public function maybe_run_migration() {

		// If the migration was completed before, bail.
		if ( $this->migration_completed_before() ) {
			return;
		}

		if ( ! $this->conditions_met() ) {
			return;
		}

		if ( ! $this->acquire_lock() ) {
			return;
		}

		try {
			// The request that held the lock may have completed it since the check above.
			if ( $this->migration_completed_before( true ) ) {
				return;
			}

			automator_log( 'Starting the migration', $this->name, true );

			// Run the migration;
			$this->migrate();
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Take the migrations lock without waiting.
	 *
	 * @since 8.0.0
	 *
	 * @return bool Whether this request holds the lock.
	 */
	private function acquire_lock() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- advisory lock, nothing to cache.
		return '1' === $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', self::lock_name() ) );
	}

	/**
	 * Release the migrations lock.
	 *
	 * @since 8.0.0
	 *
	 * @return void
	 */
	private function release_lock() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- advisory lock, nothing to cache.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::lock_name() ) );
	}

	/**
	 * The migrations lock of this site.
	 *
	 * MySQL named locks are shared by every database on the server, so one name for
	 * every site made sites on a shared MySQL host skip each other's migrations. The
	 * database name and table prefix make it one lock per site (and per subsite of a
	 * network, whose Automator tables are its own). Hashed to stay within MySQL's
	 * 64-character limit.
	 *
	 * @since 8.0.0
	 *
	 * @return string
	 */
	public static function lock_name() {
		global $wpdb;

		$database = defined( 'DB_NAME' ) ? DB_NAME : '';

		return self::LOCK_NAME . '_' . md5( $database . '|' . $wpdb->prefix );
	}

	/**
	 * migration_status
	 *
	 * Checks if the migration has completed previously.
	 *
	 * @since 8.0.0 Accepts $skip_cache.
	 *
	 * @param bool $skip_cache Whether to read the option from the database instead of the cache.
	 *
	 * @return mixed
	 */
	public function migration_completed_before( $skip_cache = false ) {

		$past_migrations = automator_get_option( self::OPTION_NAME, array(), $skip_cache );

		if ( ! empty( $past_migrations[ $this->name ] ) ) {
			return $past_migrations[ $this->name ];
		}

		return false;
	}

	/**
	 * conditions_met
	 *
	 * Override this method if you need to check some conditions before migrating.
	 *
	 * @return void
	 */
	public function conditions_met() {
		return true;
	}

	/**
	 * migrate
	 *
	 * Override this method and perform the migration in it.
	 *
	 * @return void
	 */
	abstract public function migrate();
}
