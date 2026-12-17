<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Stores;

use InvalidArgumentException;
use RuntimeException;
use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Locked_Option_Store;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Scoped_Lock_Store;
use wpdb;

/**
 * One post or user meta row, changed through {@see \Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change}
 * like an option: the "option name" is `post|<id>|<key>` or `user|<id>|<key>` ({@see self::name()}).
 *
 * Reads and writes go to the table, never to the meta cache. A read checks the query's own status, refuses a value
 * the connection's character set cannot carry losslessly, and keeps the stored bytes (`HEX()`) the conditional
 * writes compare against, so a case-only edit or a column in another character set cannot slip through. An insert
 * is one statement that adds the row only while none exists (the meta tables have no unique key); WordPress's own
 * `update_{type}_metadata` filter may refuse an update. The meta cache of the object is cleared after every write,
 * and WordPress's after-change actions are announced after the lock is released.
 *
 * @since 8.3.0
 */
final class Locked_Meta_Store implements Locked_Option_Store, Scoped_Lock_Store {

	/**
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * Stored bytes (hex) and row id as the last read saw them, per name.
	 *
	 * @var array<string,array{0:string,1:int}>
	 */
	private $rows = array();

	/**
	 * @param wpdb|null $wpdb The database; WordPress's by default.
	 */
	public function __construct( ?wpdb $wpdb = null ) {

		$this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
	}

	/**
	 * The name a row is changed under.
	 *
	 * @param string $type 'post' or 'user'.
	 * @param int    $id   The post or user ID.
	 * @param string $key  The meta key.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException For a type other than 'post' or 'user'.
	 */
	public static function name( string $type, int $id, string $key ): string {

		if ( 'post' !== $type && 'user' !== $type ) {
			throw new InvalidArgumentException( 'Meta rows are post or user meta.' );
		}

		return $type . '|' . $id . '|' . $key;
	}

	/**
	 * The lock is named for the physical table: user meta is one table for every site of a network.
	 *
	 * @inheritDoc
	 */
	public function lock_scope(): string {

		return $this->wpdb->postmeta . '|' . $this->wpdb->usermeta;
	}

	/**
	 * A meta row's update filters (`update_{type}_metadata`) are run by the write itself and may refuse it.
	 *
	 * @inheritDoc
	 */
	public function filter_update( string $option, $value, $old ) {

		return $value;
	}

	/**
	 * @inheritDoc
	 */
	public function read( string $option ): ?string {

		$wpdb = $this->wpdb;

		list( $table, $column, $row_column, $id, $key ) = $this->parse( $option );

		$charset = $this->connection_charset();

		// The query's own status is checked: a failed reconnect can return false with an empty last_error.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A change must start from the database, never a cache; the table and columns come from a fixed set and the character set name is matched against [a-z0-9_].
		$answered = $wpdb->query( $wpdb->prepare( "SELECT {$row_column} AS row_id, meta_value, HEX(meta_value) AS meta_hex, (BINARY CONVERT( CONVERT( meta_value USING {$charset} ) USING utf8mb4 ) = BINARY CONVERT( meta_value USING utf8mb4 )) AS lossless FROM {$table} WHERE {$column} = %d AND meta_key = %s ORDER BY {$row_column} ASC LIMIT 1", $id, $key ) );

		if ( false === $answered || '' !== (string) $wpdb->last_error ) {
			throw new RuntimeException( 'The meta row could not be read.' );
		}

		unset( $this->rows[ $option ] );

		if ( 0 === $answered ) {
			return null;
		}

		$row = $wpdb->last_result[0] ?? null;

		if ( ! is_object( $row ) || ! isset( $row->meta_value, $row->meta_hex ) || ! is_string( $row->meta_value ) ) {
			throw new RuntimeException( 'The meta row could not be read.' );
		}

		// A value the connection's character set cannot carry reads back changed ("?"): it is never changed from that text.
		if ( '1' !== (string) $row->lossless ) {
			throw new RuntimeException( 'The meta row cannot be read losslessly over this connection.' );
		}

		$this->rows[ $option ] = array( (string) $row->meta_hex, (int) $row->row_id );

		return $row->meta_value;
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
			throw new RuntimeException( 'The meta row holds a value that cannot be read.' );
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
	 * @inheritDoc
	 */
	public function insert( string $option, $value, bool $autoload ): bool {

		$wpdb = $this->wpdb;

		list( $table, $column, , $id, $key, $type ) = $this->parse( $option );

		// A filter may take the add over or refuse it, as add_metadata() lets it.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WordPress's own hook.
		$taken_over = apply_filters( "add_{$type}_metadata", null, $id, $key, $value, true );

		if ( null !== $taken_over ) {
			return false;
		}

		// One statement adds the row only while none exists: the meta tables have no unique key, and a query wpdb replays after a reconnect finds the row and adds nothing.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table and column come from a fixed set.
		$added = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} ({$column}, meta_key, meta_value) SELECT %d, %s, %s FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM {$table} WHERE {$column} = %d AND meta_key = %s)", $id, $key, $this->encode( $value ), $id, $key ) );

		return 1 === $added;
	}

	/**
	 * @inheritDoc
	 */
	public function update_if_unchanged( string $option, $value, string $raw ): bool {

		$wpdb = $this->wpdb;
		$seen = $this->rows[ $option ] ?? null;

		if ( null === $seen ) {
			return false;
		}

		list( $table, $column, $row_column, $id, $key, $type ) = $this->parse( $option );

		// A filter may take the update over or refuse it, as update_metadata() lets it.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WordPress's own hook.
		$taken_over = apply_filters( "update_{$type}_metadata", null, $id, $key, $value, $this->decode( $raw, $option ) );

		if ( null !== $taken_over ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A conditional update keeps another request's change; the table and columns come from a fixed set.
		$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET meta_value = %s WHERE {$row_column} = %d AND HEX(meta_value) = %s", $this->encode( $value ), $seen[1], $seen[0] ) );

		return is_int( $changed ) && $changed > 0;
	}

	/**
	 * @inheritDoc
	 */
	public function delete_if_unchanged( string $option, string $raw ): bool {

		$wpdb = $this->wpdb;
		$seen = $this->rows[ $option ] ?? null;

		if ( null === $seen ) {
			return false;
		}

		list( $table, , $row_column ) = $this->parse( $option );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A conditional delete keeps another request's change; the table and column come from a fixed set.
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE {$row_column} = %d AND HEX(meta_value) = %s", $seen[1], $seen[0] ) );

		return is_int( $deleted ) && $deleted > 0;
	}

	/**
	 * @inheritDoc
	 */
	public function forget( string $option ): void {

		list( , , , $id, , $type ) = $this->parse( $option );

		wp_cache_delete( $id, $type . '_meta' );
	}

	/**
	 * WordPress's after-change actions, with core's names and arguments, for a change that was kept.
	 *
	 * @inheritDoc
	 */
	public function announce( string $option, string $kind, $before, $after ): void {

		list( , , , $id, $key, $type ) = $this->parse( $option );

		$row_id = (int) ( $this->rows[ $option ][1] ?? 0 );

		if ( self::INSERT === $kind ) {
			Dispatcher::action( "added_{$type}_meta", $row_id, $id, $key, $after );
			return;
		}

		if ( self::UPDATE === $kind ) {
			Dispatcher::action( "updated_{$type}_meta", $row_id, $id, $key, $after );

			if ( 'post' === $type ) {
				Dispatcher::action( 'updated_postmeta', $row_id, $id, $key, $this->encode( $after ) );
			}
			return;
		}

		Dispatcher::action( "deleted_{$type}_meta", array( $row_id ), $id, $key, $before );
	}

	/**
	 * @param string $option The name from {@see self::name()}.
	 *
	 * @return array{0:string,1:string,2:string,3:int,4:string,5:string} Table, object column, row column, id, key, type.
	 */
	private function parse( string $option ): array {

		$parts = explode( '|', $option, 3 );

		if ( 3 !== count( $parts ) ) {
			throw new InvalidArgumentException( 'Not a meta row name.' );
		}

		$type = $parts[0];

		if ( 'user' === $type ) {
			return array( $this->wpdb->usermeta, 'user_id', 'umeta_id', (int) $parts[1], $parts[2], $type );
		}

		if ( 'post' === $type ) {
			return array( $this->wpdb->postmeta, 'post_id', 'meta_id', (int) $parts[1], $parts[2], $type );
		}

		throw new InvalidArgumentException( 'Meta rows are post or user meta.' );
	}

	/**
	 * @return string
	 */
	private function connection_charset(): string {

		$charset = strtolower( (string) $this->wpdb->charset );

		return 1 === preg_match( '/^[a-z0-9_]+$/', $charset ) ? $charset : 'utf8mb4';
	}
}
