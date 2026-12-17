<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Stores;

use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Picker_Cache_Store;

/**
 * The picker-cache records in `uap_options`.
 *
 *  - `automator_picker_caches_{slug}`: the caches the app declares in code, one
 *    autoloaded list (read on every load, written only when it changes).
 *  - `automator_picker_cache_written_{md5(slug)}_{md5(name)}`: one non-autoloaded row per
 *    run-time cache written since the app's last purge, value the kind-tagged
 *    name. `INSERT IGNORE` on the unique `option_name`, so concurrent filings
 *    never overwrite each other. These rows are read and deleted only here, in
 *    SQL, never through the options API, so its caches never hold them.
 *  - `automator_picker_caches_purged_{slug}`: the latest purge, a `wp_options`
 *    row (`{time, zero-padded}|{id}`) written in one statement that never
 *    replaces a later stamp with an earlier one, and read from the table,
 *    never from an options cache (a cached value or a cached absence). Every trip
 *    stamps it, also inside a caller's transaction (a connection write), so it
 *    is kept out of `uap_options`: the stamp's insert never holds a lock in the
 *    table the trigger-intent journal and the app options are written to.
 *
 * @since 8.3.0
 */
final class WP_Picker_Cache_Store implements Picker_Cache_Store {

	/**
	 * The declared list, followed by the slug.
	 *
	 * @var string
	 */
	public const DECLARED_OPTION = 'automator_picker_caches_';

	/**
	 * A run-time cache's row, followed by the md5 of the slug, an underscore and the md5 of its name: a
	 * slug is never the start of another's (`facebook`, `facebook_lead_ads`).
	 *
	 * @var string
	 */
	public const WRITTEN_OPTION = 'automator_picker_cache_written_';

	/**
	 * The latest purge, followed by the slug.
	 *
	 * @var string
	 */
	public const PURGED_OPTION = 'automator_picker_caches_purged_';

	/**
	 * @var \wpdb
	 */
	private \wpdb $wpdb;

	/**
	 * @param \wpdb $wpdb The site's database connection.
	 */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Read from the table: a purge in a long request (an inbox drain) must see the names a picker request declared
	 * after this one first read the list.
	 */
	public function declared( string $integration ): array {
		return self::declared_list( automator_get_option( self::DECLARED_OPTION . $integration, array(), true ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function declare( string $integration, array $names ): array {

		// The request's copy is enough here: the names come from code, and every load that runs that code declares them again.
		$declared = self::declared_list( automator_get_option( self::DECLARED_OPTION . $integration, array() ) );
		$added    = array_values( array_diff( $names, $declared ) );

		if ( array() !== $added ) {
			automator_update_option( self::DECLARED_OPTION . $integration, array_values( array_unique( array_merge( $declared, $names ) ) ), true );
		}

		return $added;
	}

	/**
	 * {@inheritDoc}
	 */
	public function file( string $integration, string $name ): void {

		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic insert-if-absent on the unique option_name; these rows are never read through the options API, so no cache holds them.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->prefix}uap_options (option_name, option_value, autoload, type) VALUES (%s, %s, 'no', 'string')",
				self::row( $integration, $name ),
				$name
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function written( string $integration ): array {

		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of rows only this store writes.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_value FROM {$wpdb->prefix}uap_options WHERE option_name LIKE %s",
				$wpdb->esc_like( self::WRITTEN_OPTION . md5( $integration ) . '_' ) . '%'
			)
		);

		return is_array( $names ) ? self::strings( $names ) : array();
	}

	/**
	 * {@inheritDoc}
	 */
	public function forget( string $integration, array $names ): void {

		$wpdb = $this->wpdb;

		foreach ( $names as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rows only this store writes and reads.
			$wpdb->delete( $wpdb->prefix . 'uap_options', array( 'option_name' => self::row( $integration, (string) $name ) ), array( '%s' ) );
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * One statement, never older: a purge whose write lands after a later
	 * purge's keeps the later stamp, so a read on its way between the two is
	 * still not kept.
	 */
	public function stamp( string $integration, float $at, string $id ): void {

		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic, monotonic upsert of a row only this store reads, in SQL.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = IF( VALUES(option_value) > option_value, VALUES(option_value), option_value )",
				self::PURGED_OPTION . $integration,
				self::stamp_value( $at, $id )
			)
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function last_purge( string $integration ): ?array {

		$wpdb = $this->wpdb;

		// Read from the table: another request may have stamped after this one cached the option, or cached its
		// absence (`notoptions`).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must not be served from any options cache.
		$raw = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", self::PURGED_OPTION . $integration ) );

		if ( ! is_string( $raw ) || 1 !== preg_match( '/\A(\d{13}\.\d{6})\|(.+)\z/', $raw, $parts ) ) {
			return null;
		}

		return array(
			'at' => (float) $parts[1],
			'id' => $parts[2],
		);
	}

	/**
	 * The declared names as stored, or none.
	 *
	 * @param mixed $declared The stored value.
	 *
	 * @return array<int, string>
	 */
	private static function declared_list( $declared ): array {
		return is_array( $declared ) ? self::strings( $declared ) : array();
	}

	/**
	 * A stamp as stored: the time zero-padded to a fixed width, so the table compares stamps as text in time order,
	 * then the purge's id.
	 *
	 * @param float  $at When, a unix time with microseconds.
	 * @param string $id Which purge.
	 *
	 * @return string
	 */
	private static function stamp_value( float $at, string $id ): string {
		return sprintf( '%020.6F', $at ) . '|' . $id;
	}

	/**
	 * A run-time cache's row name.
	 *
	 * @param string $integration The app's slug.
	 * @param string $name        The kind-tagged name.
	 *
	 * @return string
	 */
	private static function row( string $integration, string $name ): string {
		return self::WRITTEN_OPTION . md5( $integration ) . '_' . md5( $name );
	}

	/**
	 * The non-empty strings of a list.
	 *
	 * @param array<int, mixed> $values The list.
	 *
	 * @return array<int, string>
	 */
	private static function strings( array $values ): array {
		return array_values( array_filter( array_map( 'strval', $values ), 'strlen' ) );
	}
}
