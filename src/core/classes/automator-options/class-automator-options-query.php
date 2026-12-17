<?php

namespace Uncanny_Automator;

use wpdb;

/**
 * Handles database queries for the Automator options system.
 *
 * This class provides a reusable interface for querying both the custom
 * uap_options table and WordPress wp_options table with proper precedence.
 *
 * CRITICAL CONTRACT:
 * - All READ methods return RAW database values (possibly serialized)
 * - All WRITE methods expect PRE-SERIALIZED values
 * - The formatting layer depends on this contract - DO NOT return decoded values
 *
 * @requires Database schema: UNIQUE index on uap_options(option_name) for ON DUPLICATE KEY UPDATE operations
 */
final class Automator_Options_Query {

	/**
	 * The WordPress database object.
	 *
	 * @var wpdb
	 */
	private $db;

	/**
	 * Constructor.
	 *
	 * @param wpdb|null $db Optional database instance.
	 */
	public function __construct( ?wpdb $db = null ) {
		if ( is_null( $db ) ) {
			global $wpdb;
			$this->db = $wpdb;
		} else {
			$this->db = $db;
		}
	}
	/**
	 * Get db.
	 *
	 * @return mixed
	 */
	public function get_db() {
		return $this->db;
	}

	/**
	 * Get a single option value with UAP precedence over WordPress.
	 *
	 * ⚠️  CRITICAL: Returns RAW database value (possibly serialized).
	 * ⚠️  If you change this to return decoded values, you MUST remove
	 *     format_value() calls in the caching layer or double-decode will occur.
	 *
	 * @param string $option_name The option name to retrieve.
	 *
	 * @return string|null The RAW option value or null if not found.
	 */
	public function get_option_value( string $option_name ) {
		return $this->db->get_var(
			$this->db->prepare(
				"SELECT COALESCE(
					(SELECT option_value FROM {$this->db->prefix}uap_options WHERE option_name = %s),
					(SELECT option_value FROM {$this->db->prefix}options WHERE option_name = %s)
				) as option_value",
				$option_name,
				$option_name
			)
		);
	}

	/**
	 * {@see get_option_value()} for a caller that must not take a failed read for a missing option: the query's own
	 * status is checked, because a failed reconnect can return false with an empty `last_error`.
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_name The option name to retrieve.
	 *
	 * @return string|null The RAW option value; null when it is not stored.
	 *
	 * @throws \RuntimeException When the database did not answer.
	 */
	public function get_option_value_strictly( string $option_name ) {

		$db = $this->db;

		$answered = $db->query(
			$db->prepare(
				"SELECT COALESCE(
					(SELECT option_value FROM {$db->prefix}uap_options WHERE option_name = %s),
					(SELECT option_value FROM {$db->prefix}options WHERE option_name = %s)
				) as option_value",
				$option_name,
				$option_name
			)
		);

		if ( false === $answered || '' !== (string) $db->last_error ) {
			throw new \RuntimeException( esc_html( sprintf( 'Reading the option %s failed.', $option_name ) ) );
		}

		$row = $db->last_result[0] ?? null;

		return ( is_object( $row ) && isset( $row->option_value ) ) ? (string) $row->option_value : null;
	}

	/**
	 * The autoload column values WordPress treats as autoloaded.
	 *
	 * WordPress 6.6+ writes 'on', 'auto-on' and 'auto' as well as the earlier 'yes'; options it saved,
	 * and options copied from wp_options, carry those values.
	 *
	 * @since 8.0.0
	 *
	 * @return string[]
	 */
	public function get_autoload_values() {
		if ( function_exists( 'wp_autoload_values_to_autoload' ) ) {
			return array_values( wp_autoload_values_to_autoload() );
		}

		// WordPress before 6.6 writes only 'yes'; the rest is the list WordPress 6.6 reads.
		return array( 'yes', 'on', 'auto-on', 'auto' );
	}

	/**
	 * Get all autoloaded options from UAP table.
	 *
	 * @return array Array of option data with option_name and option_value keys.
	 */
	public function get_autoloaded_uap_options() {
		$autoload_values = $this->get_autoload_values();

		if ( empty( $autoload_values ) ) {
			return array();
		}

		$autoload_placeholders = implode( ',', array_fill( 0, count( $autoload_values ), '%s' ) );

		return (array) $this->db->get_results(
			$this->db->prepare(
				"SELECT option_name, option_value FROM {$this->db->prefix}uap_options WHERE autoload IN ($autoload_placeholders)",
				...$autoload_values
			),
			ARRAY_A
		);
	}

	/**
	 * Get specific autoloaded WordPress options that have no uap_options row.
	 *
	 * A uap_options row is the current value, whatever its autoload value, as in
	 * get_option_value(). A row saved as not autoloaded isn't in the warm-up, so an
	 * older wp_options copy here would replace it and later writes would build on
	 * that old value.
	 *
	 * Trade-off: an option like that now takes one query of its own, because the
	 * warm-up leaves it out, in place of arriving with the wrong value.
	 *
	 * Trade-off: the older wp_options copy stays in place. Deleting the uap_options
	 * row brings its value back, as get_option_value() has always done.
	 *
	 * @param array $option_names Array of option names to retrieve.
	 *
	 * @return array Array of option data with option_name and option_value keys.
	 */
	public function get_autoloaded_wp_options( array $option_names ) {
		$autoload_values = $this->get_autoload_values();

		if ( empty( $option_names ) || empty( $autoload_values ) ) {
			return array();
		}

		$autoload_placeholders = implode( ',', array_fill( 0, count( $autoload_values ), '%s' ) );
		$placeholders          = implode( ',', array_fill( 0, count( $option_names ), '%s' ) );

		$wp_rows = (array) $this->db->get_results(
			$this->db->prepare(
				"SELECT option_name, option_value
				 FROM {$this->db->prefix}options
				 WHERE autoload IN ($autoload_placeholders) AND option_name IN ($placeholders)",
				...array_merge( $autoload_values, array_values( $option_names ) )
			),
			ARRAY_A
		);

		if ( empty( $wp_rows ) ) {
			return array();
		}

		// Two queries, not a join: the two tables can differ in collation (utf8mb4_unicode_520_ci against
		// utf8mb4_unicode_ci), and comparing their columns in SQL fails with "Illegal mix of collations".
		// Each table is compared only with literals here, which never conflicts.
		$uap_names = $this->db->get_col(
			$this->db->prepare(
				"SELECT option_name FROM {$this->db->prefix}uap_options WHERE option_name IN ($placeholders)",
				...array_values( $option_names )
			)
		);

		$uap_names = array_flip( array_map( 'strtolower', (array) $uap_names ) );

		return array_values(
			array_filter(
				$wp_rows,
				function ( $row ) use ( $uap_names ) {
					return ! isset( $uap_names[ strtolower( $row['option_name'] ) ] );
				}
			)
		);
	}

	/**
	 * Check if an option exists in either table.
	 *
	 * @param string $option_name The option name to check.
	 *
	 * @return bool True if option exists, false otherwise.
	 */
	public function option_exists( string $option_name ) {
		$count = $this->db->get_var(
			$this->db->prepare(
				"SELECT 1 FROM (
					SELECT 1 FROM {$this->db->prefix}uap_options WHERE option_name = %s
					UNION
					SELECT 1 FROM {$this->db->prefix}options WHERE option_name = %s
				) as combined LIMIT 1",
				$option_name,
				$option_name
			)
		);

		return '1' === $count;
	}

	/**
	 * Insert a new option into UAP table.
	 *
	 * @param string $option_name The option name.
	 * @param string $option_value The serialized option value.
	 * @param bool $autoload Whether to autoload the option.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function insert_option( string $option_name, string $option_value, bool $autoload = false ) {
		$autoload_flag = $autoload ? 'yes' : 'no';

		$result = $this->db->query(
			$this->db->prepare(
				"INSERT INTO {$this->db->prefix}uap_options (option_name, option_value, autoload) VALUES (%s, %s, %s)",
				$option_name,
				$option_value,
				$autoload_flag
			)
		);

		return false !== $result;
	}

	/**
	 * Update an option in UAP table (upsert).
	 *
	 * Uses INSERT ... ON DUPLICATE KEY UPDATE which requires UNIQUE(option_name).
	 *
	 * @param string $option_name The option name.
	 * @param string $option_value The serialized option value.
	 * @param bool $autoload Whether to autoload the option.
	 *
	 * @return bool True on success, false on failure.
	 */
	public function upsert_option( string $option_name, string $option_value, bool $autoload = false ) {
		$autoload_flag = $autoload ? 'yes' : 'no';

		$result = $this->db->query(
			$this->db->prepare(
				"INSERT INTO {$this->db->prefix}uap_options (option_name, option_value, autoload) 
				 VALUES (%s, %s, %s) 
				 ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), autoload = VALUES(autoload)",
				$option_name,
				$option_value,
				$autoload_flag
			)
		);

		return false !== $result;
	}

	/**
	 * Delete an option from UAP table.
	 *
	 * @param string $option_name The option name.
	 *
	 * @return bool True if deleted, false otherwise.
	 */
	public function delete_option( string $option_name ) {

		$result_uap = $this->db->delete(
			$this->db->prefix . 'uap_options',
			array( 'option_name' => $option_name ),
			array( '%s' )
		);

		// Also delete from wp_options.
		$result_wp = $this->db->delete(
			$this->db->prefix . 'options',
			array( 'option_name' => $option_name ),
			array( '%s' )
		);

		return ( false !== $result_uap && $result_uap > 0 ) || ( false !== $result_wp && $result_wp > 0 );
	}

	/**
	 * Delete an option only while it still holds the stored value given: a
	 * compare-and-delete, so a value another request wrote since it was read
	 * is kept.
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_name The option name.
	 * @param string $raw_value   The stored value, as read from the database.
	 *
	 * @return bool Whether a row was deleted.
	 */
	public function delete_option_if_value( string $option_name, string $raw_value ) {

		$result_uap = $this->db->delete(
			$this->db->prefix . 'uap_options',
			array(
				'option_name'  => $option_name,
				'option_value' => $raw_value,
			),
			array( '%s', '%s' )
		);

		$result_wp = $this->db->delete(
			$this->db->prefix . 'options',
			array(
				'option_name'  => $option_name,
				'option_value' => $raw_value,
			),
			array( '%s', '%s' )
		);

		return ( false !== $result_uap && $result_uap > 0 ) || ( false !== $result_wp && $result_wp > 0 );
	}

	/**
	 * Update an option only while it still holds the stored value given: a compare-and-swap, so a value another
	 * request wrote or deleted since it was read is kept, and a deleted option is never brought back.
	 *
	 * A value only wp_options holds (an option an earlier release stored there, which {@see get_option_value()} still
	 * reads) is replaced by a uap_options row, which every read prefers, written only while wp_options still holds
	 * the value read and no uap_options row exists.
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_name The option name.
	 * @param string $new_value   The value to store, serialized.
	 * @param string $raw_value   The stored value, as read from the database.
	 *
	 * @return bool Whether a row was updated.
	 */
	public function update_option_if_value( string $option_name, string $new_value, string $raw_value ) {

		$result = $this->db->update(
			$this->db->prefix . 'uap_options',
			array( 'option_value' => $new_value ),
			array(
				'option_name'  => $option_name,
				'option_value' => $raw_value,
			),
			array( '%s' ),
			array( '%s', '%s' )
		);

		if ( false !== $result && $result > 0 ) {
			return true;
		}

		return $this->replace_wp_option_if_value( $option_name, $new_value, $raw_value );
	}

	/**
	 * Write a uap_options row over a value only wp_options holds, in one statement: only while wp_options still
	 * holds the value read and no uap_options row exists, so a write or a delete in between wins. The row keeps the
	 * wp_options row's autoload, as {@see Automator_DB::uap_options_migration_func()} copies it.
	 *
	 * @param string $option_name The option name.
	 * @param string $new_value   The value to store, serialized.
	 * @param string $raw_value   The stored value, as read from wp_options.
	 *
	 * @return bool Whether the row was written.
	 */
	private function replace_wp_option_if_value( string $option_name, string $new_value, string $raw_value ) {

		$db = $this->db;

		// The unique option_name key refuses a second row, should two requests pass the NOT EXISTS at once.
		$inserted = $db->query(
			$db->prepare(
				"INSERT INTO {$db->prefix}uap_options (option_name, option_value, autoload)
				SELECT option_name, %s, autoload FROM {$db->prefix}options
				WHERE option_name = %s AND option_value = %s
				AND NOT EXISTS (SELECT 1 FROM {$db->prefix}uap_options WHERE option_name = %s)
				LIMIT 1",
				$new_value,
				$option_name,
				$raw_value,
				$option_name
			)
		);

		return 1 === $inserted;
	}
}
