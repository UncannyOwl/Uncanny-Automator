<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Cache;

use InvalidArgumentException;
use Uncanny_Automator\App\Infrastructure\Database\Database;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Picker_Cache_Store;

/**
 * Where each app keeps its pickers' remote options (accounts, lists, tags,
 * fields, channels), and the purge that empties them all when something
 * changed at the app or in its connections ({@see Picker_Cache_Trips} says
 * when).
 *
 * An app's caches are transients or Automator options, filed under the slug
 * the app's connections and platform deliveries carry, two ways:
 *
 *  - Declared: names fixed in code, which the integration registers when it
 *    loads ({@see register()}, {@see register_options()}). Kept in one list per
 *    app; every request writes the same names, so no request loses another's.
 *  - Written: a name the app makes at run time, a key per list, team or
 *    template ({@see track_option()}, from `App_Helpers::save_app_option()`).
 *    Filed as its own row when the cache is written, and forgotten when a purge
 *    empties it, so the record holds only what is cached now.
 *
 * Both are kept in the database ({@see Picker_Cache_Store}), because a trip
 * can happen on a request that does not load the app (a targeted load, a cron
 * drain, a connection sync).
 *
 * A purge stamps when it happened before it reads the names and deletes. Each
 * write of a registered cache is filed first and checked after: when the
 * request that wrote it started before the app's latest purge, and that purge
 * was not its own, the value is deleted again at once. Either the purge read
 * the name and deleted the value, or the write saw the stamp; a read already
 * on its way when another request purged is never kept. A request's own purge
 * runs between its reads, never during one, so what it reads after its own
 * purge is kept.
 *
 * Reached through `automator_picker_caches()`.
 *
 * @since 8.3.0
 */
final class Picker_Caches {

	/**
	 * A transient, as `set_transient()` names it.
	 *
	 * @var string
	 */
	private const TRANSIENT = 'transient';

	/**
	 * An Automator option, as `automator_update_option()` names it.
	 *
	 * @var string
	 */
	private const OPTION = 'option';

	/**
	 * The app each cache registered on this request belongs to, by tagged name.
	 *
	 * @var array<string, string>
	 */
	private array $owners = array();

	/**
	 * Whether each cache registered on this request is declared, by tagged name.
	 *
	 * @var array<string, bool>
	 */
	private array $declared = array();

	/**
	 * The id of the latest purge this request made, per app.
	 *
	 * @var array<string, string>
	 */
	private array $own_purges = array();

	/**
	 * When this request started, a unix time with microseconds.
	 *
	 * @var float
	 */
	private float $request_started;

	/**
	 * @var Picker_Cache_Store|null
	 */
	private ?Picker_Cache_Store $store;

	/**
	 * Build the registry.
	 *
	 * @param float|null              $request_started When the request started; the server's request time when not given.
	 * @param Picker_Cache_Store|null $store           The records; the site's when not given.
	 */
	public function __construct( ?float $request_started = null, ?Picker_Cache_Store $store = null ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP sets REQUEST_TIME_FLOAT itself; it is cast to a float and only compared with a time.
		$this->request_started = $request_started ?? (float) ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime( true ) );
		$this->store           = $store;
	}

	/**
	 * Register the transients an app declares for its picker options.
	 * Registering the same names again changes nothing.
	 *
	 * @param string             $integration The app's slug, as its connections and deliveries carry it.
	 * @param array<int, string> $transients  The transient names, as passed to `set_transient()`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the slug or a name is empty.
	 */
	public function register( string $integration, array $transients ): void {
		$this->declare( self::slug( $integration ), self::TRANSIENT, self::names( $transients ) );
	}

	/**
	 * Register the Automator options an app declares for its picker options.
	 *
	 * @param string             $integration The app's slug.
	 * @param array<int, string> $options     The option names, as passed to `automator_update_option()`.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the slug or a name is empty.
	 */
	public function register_options( string $integration, array $options ): void {
		$this->declare( self::slug( $integration ), self::OPTION, self::names( $options ) );
	}

	/**
	 * Watch an Automator option an app names at run time for its picker
	 * options: when this request writes it, it is filed with the app's caches.
	 *
	 * @param string $integration The app's slug.
	 * @param string $option      The option name.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the slug or the name is empty.
	 */
	public function track_option( string $integration, string $option ): void {

		$integration = self::slug( $integration );

		foreach ( self::names( array( $option ) ) as $name ) {
			$tagged = self::OPTION . ':' . $name;

			$this->watch( $integration, $tagged );

			$this->declared[ $tagged ] = $this->declared[ $tagged ] ?? false;
		}
	}

	/**
	 * Every transient of an app's picker caches: declared, or written since
	 * the app's last purge.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return array<int, string>
	 */
	public function transients( string $integration ): array {
		return self::of_kind( $this->all( $integration ), self::TRANSIENT );
	}

	/**
	 * Every Automator option of an app's picker caches: declared, or written
	 * since the app's last purge.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return array<int, string>
	 */
	public function options( string $integration ): array {
		return self::of_kind( $this->all( $integration ), self::OPTION );
	}

	/**
	 * Empty every picker cache of an app, and forget the run-time names it
	 * emptied. The purge is stamped even when nothing is filed: a read already
	 * on its way (the first since the last purge forgot every run-time name)
	 * must not be kept when it lands.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return void
	 */
	public function purge( string $integration ): void {

		$integration = self::normalized( $integration );

		if ( '' === $integration ) {
			return;
		}

		// Stamped before the names are read: a write the read misses sees the stamp.
		$id = wp_generate_uuid4();

		$this->own_purges[ $integration ] = $id;

		$this->store()->stamp( $integration, microtime( true ), $id );

		$written = $this->store()->written( $integration );
		$names   = array_values( array_unique( array_merge( $this->store()->declared( $integration ), $written, $this->registered( $integration ) ) ) );

		// Forgotten before the values go: a write after this files its name again; one before it is deleted below.
		$this->store()->forget( $integration, $written );

		foreach ( self::of_kind( $names, self::TRANSIENT ) as $transient ) {
			delete_transient( $transient );
		}

		foreach ( self::of_kind( $names, self::OPTION ) as $option ) {
			automator_delete_option( $option );
		}
	}

	/**
	 * Whether this request may keep what it read from the app: false when
	 * another request purged the app's caches after this one started, so the
	 * read may come from before that purge.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return bool
	 */
	public function may_keep( string $integration ): bool {

		$integration = self::normalized( $integration );
		$purge       = $this->store()->last_purge( $integration );

		if ( null === $purge ) {
			return true;
		}

		$own = $this->own_purges[ $integration ] ?? '';

		if ( '' !== $own && $own === $purge['id'] ) {
			return true;
		}

		return $purge['at'] < $this->request_started;
	}

	/**
	 * Whether a value written at `$written_at` is older than the app's latest
	 * purge, whoever made it: a kept value that carries its write time (the
	 * app-option envelope) is read again then, also one written before its name
	 * was ever filed (kept before this release).
	 *
	 * The purge's second counts as after it: a value written later in that
	 * same second was read after the purge, and one written before it was
	 * filed and deleted by it.
	 *
	 * @param string $integration The app's slug.
	 * @param int    $written_at  When the value was written, a unix time.
	 *
	 * @return bool
	 */
	public function written_before_purge( string $integration, int $written_at ): bool {

		$purge = $this->store()->last_purge( self::normalized( $integration ) );

		return null !== $purge && $written_at < (int) floor( $purge['at'] );
	}

	/**
	 * Listener on `set_transient_{name}` for each registered transient.
	 *
	 * @param mixed  $value      The value written.
	 * @param mixed  $expiration Its lifetime.
	 * @param string $transient  The transient's name.
	 *
	 * @return void
	 */
	public function on_transient_written( $value = null, $expiration = null, $transient = '' ): void {

		unset( $value, $expiration );

		$this->written( self::TRANSIENT . ':' . (string) $transient );
	}

	/**
	 * Listener on `automator_update_option_{name}` for each registered option.
	 *
	 * @param string $option The option's name.
	 * @param mixed  $value  The value written.
	 *
	 * @return void
	 */
	public function on_option_written( $option = '', $value = null ): void {

		unset( $value );

		$this->written( self::OPTION . ':' . (string) $option );
	}

	/**
	 * A registered cache was written: file it when its name is made at run
	 * time, then delete it again when this request may not keep it
	 * ({@see may_keep()}). Filed first, checked after: a purge either reads the
	 * name and deletes the value, or stamped before the check.
	 *
	 * @param string $tagged The kind-tagged name.
	 *
	 * @return void
	 */
	private function written( string $tagged ): void {

		$integration = $this->owners[ $tagged ] ?? '';

		if ( '' === $integration ) {
			return;
		}

		if ( empty( $this->declared[ $tagged ] ) ) {
			$this->store()->file( $integration, $tagged );
		}

		if ( $this->may_keep( $integration ) ) {
			return;
		}

		list( $kind, $name ) = explode( ':', $tagged, 2 );

		if ( self::TRANSIENT === $kind ) {
			delete_transient( $name );
			return;
		}

		automator_delete_option( $name );
	}

	/**
	 * Register declared names: watched on this request, and kept in the app's
	 * declared list. A name the list didn't hold yet, for an app whose caches
	 * were purged before, is emptied now: a purge that ran before anything
	 * declared it (a trip on a request that didn't load the app, right after
	 * an upgrade) could not delete a value kept under it.
	 *
	 * @param string             $integration The app's slug.
	 * @param string             $kind        self::TRANSIENT or self::OPTION.
	 * @param array<int, string> $names       The names.
	 *
	 * @return void
	 */
	private function declare( string $integration, string $kind, array $names ): void {

		$tagged = array();

		foreach ( $names as $name ) {
			$tagged[] = $kind . ':' . $name;

			$this->watch( $integration, $kind . ':' . $name );

			$this->declared[ $kind . ':' . $name ] = true;
		}

		$added = $this->store()->declare( $integration, $tagged );

		if ( array() === $added || null === $this->store()->last_purge( $integration ) ) {
			return;
		}

		foreach ( self::of_kind( $added, self::TRANSIENT ) as $transient ) {
			delete_transient( $transient );
		}

		foreach ( self::of_kind( $added, self::OPTION ) as $option ) {
			automator_delete_option( $option );
		}
	}

	/**
	 * Listen for this request's writes of a cache.
	 *
	 * @param string $integration The app's slug.
	 * @param string $tagged      The kind-tagged name.
	 *
	 * @return void
	 */
	private function watch( string $integration, string $tagged ): void {

		if ( ! isset( $this->owners[ $tagged ] ) ) {
			list( $kind, $name ) = explode( ':', $tagged, 2 );

			if ( self::TRANSIENT === $kind ) {
				add_action( 'set_transient_' . $name, array( $this, 'on_transient_written' ), 10, 3 );
			} else {
				add_action( 'automator_update_option_' . $name, array( $this, 'on_option_written' ), 10, 2 );
			}
		}

		$this->owners[ $tagged ] = $integration;
	}

	/**
	 * Every tagged name of an app: declared, written, and registered on this request.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return array<int, string>
	 */
	private function all( string $integration ): array {

		$integration = self::normalized( $integration );

		if ( '' === $integration ) {
			return array();
		}

		return array_values( array_unique( array_merge( $this->store()->declared( $integration ), $this->store()->written( $integration ), $this->registered( $integration ) ) ) );
	}

	/**
	 * The tagged names registered on this request for an app.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return array<int, string>
	 */
	private function registered( string $integration ): array {
		return array_map( 'strval', array_keys( $this->owners, $integration, true ) );
	}

	/**
	 * The records.
	 *
	 * @return Picker_Cache_Store
	 */
	private function store(): Picker_Cache_Store {
		return $this->store ?? Database::get_picker_cache_store();
	}

	/**
	 * The names of one kind, untagged.
	 *
	 * @param array<int, string> $tagged The kind-tagged names.
	 * @param string             $kind   self::TRANSIENT or self::OPTION.
	 *
	 * @return array<int, string>
	 */
	private static function of_kind( array $tagged, string $kind ): array {

		$prefix = $kind . ':';
		$names  = array();

		foreach ( $tagged as $name ) {
			if ( 0 === strpos( $name, $prefix ) && strlen( $name ) > strlen( $prefix ) ) {
				$names[] = substr( $name, strlen( $prefix ) );
			}
		}

		return array_values( array_unique( $names ) );
	}

	/**
	 * The slug, lowercased as `uap_connections` stores it.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return string
	 */
	private static function normalized( string $integration ): string {
		return strtolower( trim( $integration ) );
	}

	/**
	 * The slug of a registration.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is empty.
	 */
	private static function slug( string $integration ): string {

		$integration = self::normalized( $integration );

		if ( '' === $integration ) {
			throw new InvalidArgumentException( 'Picker caches are registered under the app slug.' );
		}

		return $integration;
	}

	/**
	 * The names, each once.
	 *
	 * @param array<int, mixed> $names The names.
	 *
	 * @return array<int, string>
	 *
	 * @throws InvalidArgumentException When a name is empty or not a string.
	 */
	private static function names( array $names ): array {

		$checked = array();

		foreach ( $names as $name ) {
			if ( ! is_string( $name ) || '' === trim( $name ) ) {
				throw new InvalidArgumentException( 'A picker cache is named by a non-empty string.' );
			}

			$checked[] = $name;
		}

		return array_values( array_unique( $checked ) );
	}
}
