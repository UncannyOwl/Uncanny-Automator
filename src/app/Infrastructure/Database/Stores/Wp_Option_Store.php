<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Stores;

use RuntimeException;
use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Locked_Option_Store;
use wpdb;

/**
 * Options kept in WordPress's own `wp_options` table, the ones read with `get_option()`.
 *
 * Reads and writes go to the table, never to the object cache. A write is conditional on the text read
 * (compared by the stored bytes, `HEX()` of the column as read: a plain comparison ignores case and trailing spaces, and a column in another character set differs in bytes from the text the connection returns), and every WordPress cache of the option is
 * cleared after it, `alloptions` and the "no such option" list included, so `get_option()` answers from the database
 * next.
 *
 * Network (site) options live in `wp_sitemeta` and are not handled here.
 *
 * @since 8.3.0
 */
final class Wp_Option_Store implements Locked_Option_Store {

	/**
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * The stored bytes of each option as the last read saw them (hex), which the conditional writes compare against:
	 * the text read may have been converted to the connection's character set, the bytes in the column were not.
	 *
	 * @var array<string,string>
	 */
	private $tokens = array();

	/**
	 * Whether each option's row is, or was when this store last saw it, autoloaded: what decides whether the shared
	 * `alloptions` cache can hold a copy of it.
	 *
	 * @var array<string,bool>
	 */
	private $autoloaded = array();

	/**
	 * @param wpdb|null $wpdb The database the options are read and written on; WordPress's by default.
	 */
	public function __construct( ?wpdb $wpdb = null ) {

		$this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
	}

	/**
	 * @inheritDoc
	 */
	public function read( string $option ): ?string {

		$wpdb = $this->wpdb;

		$charset = $this->connection_charset();

		// The query's own status is checked: a failed reconnect can return false with an empty last_error.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A change must start from the database, never a cache; the character set name is matched against [a-z0-9_] in connection_charset().
		$answered = $wpdb->query( $wpdb->prepare( "SELECT option_value, autoload, HEX(option_value) AS option_hex, (BINARY CONVERT( CONVERT( option_value USING {$charset} ) USING utf8mb4 ) = BINARY CONVERT( option_value USING utf8mb4 )) AS lossless FROM {$wpdb->options} WHERE option_name = %s", $option ) );

		if ( false === $answered || '' !== (string) $wpdb->last_error ) {
			throw new RuntimeException( esc_html( sprintf( 'Reading the option %s failed.', $option ) ) );
		}

		unset( $this->tokens[ $option ] );

		if ( 0 === $answered ) {
			return null;
		}

		$row = $wpdb->last_result[0] ?? null;

		if ( ! is_object( $row ) || ! isset( $row->option_value, $row->option_hex ) || ! is_string( $row->option_value ) ) {
			throw new RuntimeException( esc_html( sprintf( 'The option %s could not be read.', $option ) ) );
		}

		// A value the connection's character set cannot carry reads back changed ("?"): it is never changed from that text.
		if ( '1' !== (string) $row->lossless ) {
			throw new RuntimeException( esc_html( sprintf( 'The option %s cannot be read losslessly over this connection.', $option ) ) );
		}

		$this->tokens[ $option ]     = (string) $row->option_hex;
		$this->autoloaded[ $option ] = in_array( (string) ( $row->autoload ?? '' ), $this->autoload_values(), true );

		return $row->option_value;
	}

	/**
	 * @inheritDoc
	 */
	public function decode( string $raw, string $option ) {

		if ( ! is_serialized( trim( $raw ) ) ) {
			return $raw;
		}

		$value = automator_safe_unserialize( $raw );

		// Text that is serialized but does not open is damaged: it is never written over.
		if ( false === $value && 'b:0;' !== trim( $raw ) ) {
			throw new RuntimeException( esc_html( sprintf( 'The option %s holds a value that cannot be read.', $option ) ) );
		}

		return $value;
	}

	/**
	 * @inheritDoc
	 */
	public function encode( $value ): string {

		return (string) maybe_serialize( $value );
	}

	/**
	 * Core's `update_option()` order: `pre_update_option_{$option}`, then `pre_update_option`, then the check that
	 * the value changed. A filter that throws leaves no hook state behind. A filter that changes an option through
	 * {@see \Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change} runs inside this change's lock,
	 * so that second change is refused (one lock at a time); one that uses `update_option()` and the like works, and a
	 * change it makes to this same option makes the conditional write miss.
	 *
	 * @inheritDoc
	 */
	public function filter_update( string $option, $value, $old ) {

		$value = $this->sanitize( $option, $value );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook name, with the option in it.
		$value = Dispatcher::filter_unwinding_on_throw( "pre_update_option_{$option}", $value, $old, $option );
		$value = Dispatcher::filter_unwinding_on_throw( 'pre_update_option', $value, $option, $old );

		return $value === $old || $this->encode( $value ) === $this->encode( $old ) ? $old : $value;
	}

	/**
	 * What `sanitize_option()` does for an option WordPress has no rule of its own for: its filter, dispatched so a
	 * callback that throws leaves no hook state behind. Core runs it before the update filters.
	 *
	 * @param string $option The option name.
	 * @param mixed  $value  The value.
	 *
	 * @return mixed
	 */
	public function sanitize( string $option, $value ) {

		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- WordPress's own hook name, with the option in it.
		return Dispatcher::filter_unwinding_on_throw( "sanitize_option_{$option}", $value, $option, $value );
	}

	/**
	 * The `autoload` values WordPress treats as autoloaded.
	 *
	 * @return string[]
	 */
	private function autoload_values(): array {

		// The list, not wp_autoload_values_to_autoload(): that function runs a filter, and a read here must not.
		return array( 'yes', 'on', 'auto-on', 'auto' );
	}

	/**
	 * @inheritDoc
	 */
	public function insert( string $option, $value, bool $autoload ): bool {

		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A plain insert fails on the unique name when a row exists, which is the condition.
		$added = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)",
				$option,
				$this->encode( $value ),
				$autoload ? 'yes' : 'no'
			)
		);

		if ( 1 === $added ) {
			$this->autoloaded[ $option ] = $autoload;
		}

		return 1 === $added;
	}

	/**
	 * @inheritDoc
	 */
	public function update_if_unchanged( string $option, $value, string $raw ): bool {

		$wpdb  = $this->wpdb;
		$token = $this->tokens[ $option ] ?? null;

		if ( null === $token ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A value-conditional update keeps another request's change.
		$changed = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND HEX(option_value) = %s",
				$this->encode( $value ),
				$option,
				$token
			)
		);

		return is_int( $changed ) && $changed > 0;
	}

	/**
	 * @inheritDoc
	 */
	public function delete_if_unchanged( string $option, string $raw ): bool {

		$wpdb  = $this->wpdb;
		$token = $this->tokens[ $option ] ?? null;

		if ( null === $token ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A value-conditional delete keeps another request's change.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND HEX(option_value) = %s", $option, $token ) );

		return is_int( $deleted ) && $deleted > 0;
	}

	/**
	 * The character set the connection returns text in. A read returns the column converted to it, so the guard
	 * compares the column converted to it too: a column in another character set (a legacy `latin1` table) would
	 * otherwise differ in bytes from the text read.
	 *
	 * @return string
	 */
	private function connection_charset(): string {

		$charset = strtolower( (string) $this->wpdb->charset );

		return 1 === preg_match( '/^[a-z0-9_]+$/', $charset ) ? $charset : 'utf8mb4';
	}

	/**
	 * @inheritDoc
	 */
	public function forget( string $option ): void {

		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		// The shared `alloptions` copy holds only autoloaded rows. A row this store saw (read, or inserted) as
		// autoloaded can be in it, and an autoloaded insert into a cached `alloptions` that lacks the name would leave
		// get_option() caching the value on its own key, which delete_option() on an autoloaded row never clears. A
		// row that is not autoloaded leaves the cache alone: clearing it makes the next request query every
		// autoloaded option again.
		// Also when it holds the name: core falls back to caching every option there when its autoload query returns nothing.
		$all = wp_cache_get( 'alloptions', 'options' );

		if ( true === ( $this->autoloaded[ $option ] ?? false ) || ( is_array( $all ) && array_key_exists( $option, $all ) ) ) {
			wp_cache_delete( 'alloptions', 'options' );
		}
	}

	/**
	 * WordPress's after-change hooks, with core's names and arguments, for a change that was kept. The before-change
	 * hooks (`add_option`, `update_option`, `delete_option`) are not fired: a conditional
	 * write that was refused would have announced a change that never happened.
	 *
	 * @inheritDoc
	 */
	public function announce( string $option, string $kind, $before, $after ): void {

		if ( self::INSERT === $kind ) {
			Dispatcher::action( "add_option_{$option}", $option, $after );
			Dispatcher::action( 'added_option', $option, $after );
			return;
		}

		if ( self::UPDATE === $kind ) {
			Dispatcher::action( "update_option_{$option}", $before, $after, $option );
			Dispatcher::action( 'updated_option', $option, $before, $after );
			return;
		}

		Dispatcher::action( "delete_option_{$option}", $option );
		Dispatcher::action( 'deleted_option', $option );
	}
}
