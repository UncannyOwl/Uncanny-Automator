<?php
namespace Uncanny_Automator\Services\Recipe\Process\Throttle;

use Uncanny_Automator\Services\Recipe\Process\Throttle\Throttle_Strategy_Interface;
use Uncanny_Automator\Services\Recipe\Process\Throttle\Time_Unit_Converter_Trait;
/**
 * Class Recipe_Throttle_Strategy
 *
 * Implements recipe-level throttling using post meta
 */
class Recipe_Throttle_Strategy implements Throttle_Strategy_Interface {

	use Time_Unit_Converter_Trait;

	/**
	 * @var Recipe_Throttle_Settings_Meta_DTO
	 */
	private $settings;

	/**
	 * @var string
	 */
	private $meta_key = 'field_recipe_throttle_last_run';

	/**
	 * @var int
	 */
	private $recipe_id;

	/**
	 * Constructor
	 *
	 * @param Recipe_Throttle_Settings_Meta_DTO $settings
	 */
	public function __construct( Recipe_Throttle_Settings_Meta_DTO $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Set the recipe ID
	 *
	 * @param int $recipe_id
	 */
	public function set_recipe_id( int $recipe_id ) {
		$this->recipe_id = $recipe_id;
	}

	/**
	 * @param int $recipe_id
	 * @param string $meta_key
	 * @param int $user_id Not used in recipe strategy
	 *
	 * @return bool
	 */
	public function can_execute( $user_id = 0 ) {

		if ( ! $this->settings->is_enabled() ) {
			return true;
		}

		$interval = $this->convert_to_seconds(
			$this->settings->get_duration(),
			$this->settings->get_unit()
		);

		if ( false === $interval ) {
			return true;
		}

		return $this->is_interval_elapsed( $interval );
	}

	/**
	 * @param array $meta_data
	 *
	 * @return int|false
	 */
	private function get_interval( $meta_data ) {

		$duration = $this->settings->get_duration();
		$unit     = $this->settings->get_unit();

		if ( ! isset( $this->unit_to_seconds[ $unit ] ) ) {
			return false;
		}

		return $this->convert_to_seconds( $duration, $unit );
	}

	/**
	 * @param int $recipe_id
	 * @param string $meta_key
	 * @param int $interval
	 *
	 * @return bool
	 */
	private function is_interval_elapsed( $interval ) {

		if ( empty( $this->recipe_id ) ) {
			throw new \Exception( 'Recipe ID is not set. Use set_recipe_id() to set the recipe ID.' );
		}

		// The recipe post meta holds the last run timestamp for `Per Recipe` throttling. A run passes only by
		// winning the write of its own timestamp over the value it read, so two runs that read the same value
		// cannot both pass.
		global $wpdb;

		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The object cache is what this read must bypass.
			$stored = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id DESC LIMIT 1",
					$this->recipe_id,
					$this->meta_key
				)
			);

			// A read the database did not answer is not "never ran": no run passes on it.
			if ( '' !== (string) $wpdb->last_error ) {
				return false;
			}

			$current_time = time();

			if ( null !== $stored && $current_time - (int) $stored < $interval ) {
				return false;
			}

			if ( $this->claim( $stored, $current_time ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Store this run's timestamp only while the meta still holds the value read.
	 *
	 * @param string|null $stored The stored value read; null when the recipe never ran.
	 * @param int         $time   This run's timestamp.
	 *
	 * @return bool Whether this run holds the claim.
	 */
	private function claim( $stored, $time ) {
		global $wpdb;

		if ( null === $stored ) {
			return $this->claim_first_run( $time );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The condition and the write must be one statement.
		$rows = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE post_id = %d AND meta_key = %s AND meta_value = %s",
				(string) $time,
				$this->recipe_id,
				$this->meta_key,
				$stored
			)
		);

		wp_cache_delete( $this->recipe_id, 'post_meta' );

		return is_int( $rows ) && $rows > 0;
	}

	/**
	 * Claim the throttle for the recipe's first run. `postmeta` has no unique key on post and key, so the check and
	 * the insert run under a database lock named for the recipe: of two first runs, one inserts and the other finds
	 * the row.
	 *
	 * @param int $time This run's timestamp.
	 *
	 * @return bool Whether this run holds the claim.
	 */
	private function claim_first_run( $time ) {
		global $wpdb;

		$lock = 'automator_throttle_' . md5( DB_NAME . ':' . $wpdb->prefix . ':' . $this->recipe_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A mutex is taken on the database itself.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 2)', $lock ) ) ) {
			return false;
		}

		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the table itself, not the cache.
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s LIMIT 1", $this->recipe_id, $this->meta_key ) );

			if ( '' !== (string) $wpdb->last_error || null !== $exists ) {
				return false;
			}

			// The insert holds only while this connection still owns the lock: wpdb replays a statement on a new
			// connection after a drop, and a replay there finds the lock another run took.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The condition and the insert must be one statement.
			$added = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) SELECT %d, %s, %s FROM DUAL WHERE IS_USED_LOCK(%s) = CONNECTION_ID()",
					$this->recipe_id,
					$this->meta_key,
					(string) $time,
					$lock
				)
			);
			wp_cache_delete( $this->recipe_id, 'post_meta' );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the mutex taken above.
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}

		return is_int( $added ) && $added > 0;
	}
}
