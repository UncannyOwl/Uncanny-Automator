<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Stores;

use RuntimeException;
use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Locked_Option_Store;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Scoped_Lock_Store;
use wpdb;

/**
 * Network (site) options, the ones read with `get_site_option()`.
 *
 * On a network they live in `wp_sitemeta`, one row per network and name; this store reads and writes that table, never
 * the object cache, and clears the `site-options` cache of the option (its value and the "no such option" list) after
 * a write. On a single site WordPress keeps a site option in `wp_options`, so every call is handed to
 * {@see Wp_Option_Store}.
 *
 * A write is conditional on the stored bytes read (`HEX()` of the column), like the `wp_options` store. `wp_sitemeta`
 * has no unique key on network and name, so an insert adds the row only while none exists; the change's lock keeps two
 * requests from reaching it together.
 *
 * @since 8.3.0
 */
final class Site_Option_Store implements Locked_Option_Store, Scoped_Lock_Store {

	/**
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * @var int
	 */
	private $network_id;

	/**
	 * The store a single site hands every call to.
	 *
	 * @var Wp_Option_Store
	 */
	private $single_site;

	/**
	 * The stored bytes of each option as the last read saw them (hex).
	 *
	 * @var array<string,string>
	 */
	private $tokens = array();

	/**
	 * @param wpdb|null $wpdb       The database the options are read and written on; WordPress's by default.
	 * @param int|null  $network_id The network; the current one by default.
	 */
	public function __construct( ?wpdb $wpdb = null, ?int $network_id = null ) {

		$this->wpdb        = $wpdb ?? $GLOBALS['wpdb'];
		$this->network_id  = $network_id ?? (int) get_current_network_id();
		$this->single_site = new Wp_Option_Store( $this->wpdb );
	}

	/**
	 * A network's row is shared by its sites, so the lock names the network and the base prefix, never a site's prefix.
	 *
	 * @inheritDoc
	 */
	public function lock_scope(): string {

		if ( ! is_multisite() ) {
			return (string) $this->wpdb->prefix;
		}

		return $this->wpdb->base_prefix . ':network:' . $this->network_id;
	}

	/**
	 * @inheritDoc
	 */
	public function read( string $option ): ?string {

		if ( ! is_multisite() ) {
			return $this->single_site->read( $option );
		}

		$wpdb    = $this->wpdb;
		$charset = $this->connection_charset();

		unset( $this->tokens[ $option ] );

		// The query's own status is checked: a failed reconnect can return false with an empty last_error.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A change must start from the database, never a cache; the character set name is matched against [a-z0-9_] in connection_charset().
		$answered = $wpdb->query( $wpdb->prepare( "SELECT meta_value AS option_value, HEX(meta_value) AS option_hex, (BINARY CONVERT( CONVERT( meta_value USING {$charset} ) USING utf8mb4 ) = BINARY CONVERT( meta_value USING utf8mb4 )) AS lossless FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d ORDER BY meta_id ASC LIMIT 1", $option, $this->network_id ) );

		if ( false === $answered || '' !== (string) $wpdb->last_error ) {
			throw new RuntimeException( esc_html( sprintf( 'Reading the site option %s failed.', $option ) ) );
		}

		if ( 0 === $answered ) {
			return null;
		}

		$row = $wpdb->last_result[0] ?? null;

		if ( ! is_object( $row ) || ! isset( $row->option_value, $row->option_hex ) || ! is_string( $row->option_value ) ) {
			throw new RuntimeException( esc_html( sprintf( 'The site option %s could not be read.', $option ) ) );
		}

		// A value the connection's character set cannot carry reads back changed ("?"): it is never changed from that text.
		if ( '1' !== (string) $row->lossless ) {
			throw new RuntimeException( esc_html( sprintf( 'The site option %s cannot be read losslessly over this connection.', $option ) ) );
		}

		$this->tokens[ $option ] = (string) $row->option_hex;

		return $row->option_value;
	}

	/**
	 * @inheritDoc
	 */
	public function decode( string $raw, string $option ) {

		return $this->single_site->decode( $raw, $option );
	}

	/**
	 * @inheritDoc
	 */
	public function encode( $value ): string {

		return $this->single_site->encode( $value );
	}

	/**
	 * Core's `update_network_option()` order: `pre_update_site_option_{$option}` with the old value and the network,
	 * the check that the value changed, then for an option nothing is stored for `pre_add_site_option_{$option}`.
	 * On a single site core saves through `update_option()`, so the `wp_options` filters follow. Re-entry is as for
	 * {@see Wp_Option_Store::filter_update()}.
	 *
	 * @inheritDoc
	 */
	public function filter_update( string $option, $value, $old ) {

		$network_id = $this->network_id;

		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook name, with the option in it.
		$value = Dispatcher::filter_unwinding_on_throw( "pre_update_site_option_{$option}", $value, $old, $option, $network_id );

		if ( $this->same( $value, $old ) ) {
			return $old;
		}

		if ( false === $old ) {
			// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook name, with the option in it.
			return $this->single_site->sanitize( $option, Dispatcher::filter_unwinding_on_throw( "pre_add_site_option_{$option}", $value, $option, $network_id ) );
		}

		return is_multisite() ? $this->single_site->sanitize( $option, $value ) : $this->single_site->filter_update( $option, $value, $old );
	}

	/**
	 * @param mixed $value The new value.
	 * @param mixed $old   The stored value.
	 *
	 * @return bool
	 */
	private function same( $value, $old ): bool {

		return $value === $old || $this->encode( $value ) === $this->encode( $old );
	}

	/**
	 * @inheritDoc
	 */
	public function insert( string $option, $value, bool $autoload ): bool {

		if ( ! is_multisite() ) {
			return $this->single_site->insert( $option, $value, $autoload );
		}

		$wpdb = $this->wpdb;

		// One statement: the row is added only while none exists for the network. A replay after a reconnect finds the row.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The check and the insert must be one statement.
		$added = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->sitemeta} (site_id, meta_key, meta_value) SELECT %d, %s, %s FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key = %s)",
				$this->network_id,
				$option,
				$this->encode( $value ),
				$this->network_id,
				$option
			)
		);

		return 1 === $added;
	}

	/**
	 * @inheritDoc
	 */
	public function update_if_unchanged( string $option, $value, string $raw ): bool {

		if ( ! is_multisite() ) {
			return $this->single_site->update_if_unchanged( $option, $value, $raw );
		}

		$wpdb  = $this->wpdb;
		$token = $this->tokens[ $option ] ?? null;

		if ( null === $token ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A value-conditional update keeps another request's change.
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->sitemeta} SET meta_value = %s WHERE meta_key = %s AND site_id = %d AND HEX(meta_value) = %s",
				$this->encode( $value ),
				$option,
				$this->network_id,
				$token
			)
		);

		return is_int( $changed ) && $changed > 0;
	}

	/**
	 * @inheritDoc
	 */
	public function delete_if_unchanged( string $option, string $raw ): bool {

		if ( ! is_multisite() ) {
			return $this->single_site->delete_if_unchanged( $option, $raw );
		}

		$wpdb  = $this->wpdb;
		$token = $this->tokens[ $option ] ?? null;

		if ( null === $token ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A value-conditional delete keeps another request's change.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->sitemeta} WHERE meta_key = %s AND site_id = %d AND HEX(meta_value) = %s", $option, $this->network_id, $token ) );

		return is_int( $deleted ) && $deleted > 0;
	}

	/**
	 * @inheritDoc
	 */
	public function forget( string $option ): void {

		if ( ! is_multisite() ) {
			$this->single_site->forget( $option );
			return;
		}

		wp_cache_delete( $this->network_id . ':' . $option, 'site-options' );
		wp_cache_delete( $this->network_id . ':notoptions', 'site-options' );
	}

	/**
	 * Core's after-change site-option hooks, with core's names and arguments, for a change that was kept. The
	 * `pre_*` hooks and the `pre_update` / `pre_add` filters are not run. On a single site core runs the
	 * `wp_options` hooks first, and those are announced too.
	 *
	 * @inheritDoc
	 */
	public function announce( string $option, string $kind, $before, $after ): void {

		// On a single site core runs the `wp_options` hooks and then the site-option ones.
		if ( ! is_multisite() ) {
			$this->single_site->announce( $option, $kind, $before, $after );
		}

		if ( self::INSERT === $kind ) {
			Dispatcher::action( "add_site_option_{$option}", $option, $after, $this->network_id );
			Dispatcher::action( 'add_site_option', $option, $after, $this->network_id );
			return;
		}

		if ( self::UPDATE === $kind ) {
			Dispatcher::action( "update_site_option_{$option}", $option, $after, $before, $this->network_id );
			Dispatcher::action( 'update_site_option', $option, $after, $before, $this->network_id );
			return;
		}

		Dispatcher::action( "delete_site_option_{$option}", $option, $this->network_id );
		Dispatcher::action( 'delete_site_option', $option, $this->network_id );
	}

	/**
	 * The character set the connection returns text in, as the `wp_options` store compares it.
	 *
	 * @return string
	 */
	private function connection_charset(): string {

		$charset = strtolower( (string) $this->wpdb->charset );

		return 1 === preg_match( '/^[a-z0-9_]+$/', $charset ) ? $charset : 'utf8mb4';
	}
}
