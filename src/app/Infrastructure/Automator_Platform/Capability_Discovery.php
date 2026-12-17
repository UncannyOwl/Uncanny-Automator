<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform;

use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Events\Dtos\Adoption_Open;
use Uncanny_Automator\App\Infrastructure\License\License_Provider_Interface;

use function Uncanny_Automator\App\Infrastructure\automator_license_manager;

/**
 * E.1 — Plugin-side capability discovery (Contract K).
 *
 * Fetches the platform's `GET /app/v1/integrations` once per heartbeat
 * cycle (6h piggyback off `Site_Heartbeat_Cron`); persists the per-
 * integration capability matrix to a transient. Plugin code reads the
 * cached row to gate UX (recipe builder triggers, settings-page toggles)
 * and dispatch behavior (D.4 dynamic polling cap).
 *
 * Wire shape per Contract K (P4.2):
 *   {
 *     "integrations": [
 *       {
 *         "slug": "dropbox",
 *         "wire_version": "v3",
 *         "supports_async_actions": true,
 *         "supports_triggers": true,
 *         "supports_webhook_ingress": true,
 *         "max_handler_backoff_seconds": 31170,
 *         "adoption": "open",
 *         "trigger_limits": { "targets_per_intent": 256, "events_per_target": 256, "events_per_intent": 256 }
 *       },
 *       ...
 *     ],
 *     "platform": {
 *       "site_migration": true
 *     }
 *   }
 *
 * `adoption` is whether the integration's take-over of an existing `/v2`
 * sign-in (`POST /app/v1/connections/adopt`) is open for the calling license,
 * computed by the same code the adopt route decides with: `"open"`,
 * `"closed"`, or `null` when the integration has no take-over. It is read
 * as {@see adoption_state()}; a listing not read yet, an integration not
 * listed, or a value of no known state is ADOPTION_UNKNOWN, which invites no
 * attempt. Every refresh that reads it open announces it on the
 * `adoption_open` event ({@see Adoption_Open}), after the cache is written.
 *
 * `trigger_limits`, on an app at trigger intent version 2 only, names the most
 * a site may put in one trigger intent and one target (`targets_per_intent`,
 * `events_per_target`, `events_per_intent`, and an app's own, such as
 * `lists_per_target`), so the site never hard-codes one. It is read as
 * {@see trigger_limit()}: a figure the listing does not state (not read yet,
 * an app not listed or not at version 2, a name it does not carry) is null,
 * which a caller reads as it reads any undeclared capability: never assumed.
 *
 * Cache: 24h TTL on the transient as a hard floor; heartbeat-cron's 6h
 * refresh is the live update path. If both fail (cron stuck + transient
 * expired), accessors fall through to conservative defaults so plugin
 * UX never blocks on platform reachability.
 *
 * @since 8.0.0
 */
final class Capability_Discovery {

	/**
	 * The integration's take-over is open for this site's license.
	 *
	 * @since 8.3.0
	 */
	public const ADOPTION_OPEN = 'open';

	/**
	 * The integration's take-over is closed for this site's license.
	 *
	 * @since 8.3.0
	 */
	public const ADOPTION_CLOSED = 'closed';

	/**
	 * The integration has no take-over (the listing's `null`).
	 *
	 * @since 8.3.0
	 */
	public const ADOPTION_NONE = 'none';

	/**
	 * The listing says nothing of a take-over: a value of no known state, an
	 * integration not listed, or nothing read yet.
	 *
	 * @since 8.3.0
	 */
	public const ADOPTION_UNKNOWN = 'unknown';

	private const CACHE_KEY          = 'automator_platform_capabilities';
	private const PLATFORM_CACHE_KEY = 'automator_platform_capabilities_platform';
	private const CACHE_TTL          = 24 * HOUR_IN_SECONDS;

	/**
	 * Which shape of the matrix the cache holds: set by this build's refresh().
	 * A cache an older build wrote has none, or an older one, and lacks members
	 * this build decides on (`adoption`, `trigger_intent_version`,
	 * `trigger_limits`).
	 *
	 * @since 8.3.0
	 */
	public const SCHEMA_KEY = 'automator_platform_capabilities_schema';

	/**
	 * The pause after a re-read of an older build's cache that did not succeed.
	 *
	 * @since 8.3.0
	 */
	public const SCHEMA_RETRY_KEY = 'automator_platform_capabilities_schema_retry';

	/**
	 * The shape this build reads. Raise it when refresh() keeps a new member a
	 * caller decides on.
	 */
	private const SCHEMA = 3;

	/**
	 * @var Platform_Http|object|null
	 */
	private $http;

	/**
	 * @var License_Provider_Interface|null
	 */
	private $license;

	/**
	 * @param Platform_Http|object|null       $http
	 * @param License_Provider_Interface|null $license
	 */
	public function __construct( $http = null, ?License_Provider_Interface $license = null ) {

		$this->http    = $http ?? new Platform_Http();
		$this->license = $license;
	}

	/**
	 * Refresh the cache by hitting `GET /app/v1/integrations`. Called from
	 * {@see Site_Heartbeat_Cron::ping()} after the alive ping succeeds —
	 * one round trip per 6h cycle.
	 *
	 * Returns true on a successful refresh (cache updated), false on
	 * transport error / unreadable response. Stale cache survives a
	 * failed refresh so accessors keep returning the last-known-good
	 * matrix.
	 *
	 * @return bool
	 */
	public function refresh(): bool {

		$license     = $this->license ?? automator_license_manager();
		$license_key = null === $license ? '' : $license->get_key();
		if ( '' === $license_key ) {
			return false;
		}

		if ( null === $this->http || ! method_exists( $this->http, 'get' ) ) {
			return false;
		}

		// License headers (license-key / site-name / item-name) are
		// auto-injected by Platform_Headers_Injector on http_request_args
		// for any URL matching AUTOMATOR_API_URL — pass an empty headers
		// array.
		$response = (array) $this->http->get( $this->integrations_url(), array() );

		if ( ! isset( $response['integrations'] ) || ! is_array( $response['integrations'] ) ) {
			return false;
		}

		$indexed = array();
		foreach ( $response['integrations'] as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$slug = isset( $row['slug'] ) ? strtolower( (string) $row['slug'] ) : '';
			if ( '' === $slug ) {
				continue;
			}
			$indexed[ $slug ] = array(
				'trigger_intent_version'      => self::valid_intent_version( $row['trigger_intent_version'] ?? 0 ),
				'wire_version'                => (string) ( $row['wire_version'] ?? 'v2' ),
				'supports_async_actions'      => (bool) ( $row['supports_async_actions'] ?? false ),
				'supports_triggers'           => (bool) ( $row['supports_triggers'] ?? false ),
				'supports_webhook_ingress'    => (bool) ( $row['supports_webhook_ingress'] ?? false ),
				'max_handler_backoff_seconds' => (int) ( $row['max_handler_backoff_seconds'] ?? 0 ),
				'adoption'                    => self::adoption_of( $row ),
				'trigger_limits'              => self::limits_of( $row ),
			);
		}

		// Absent/malformed `platform` stores an empty array rather than
		// leaving the prior value in place — a platform that stopped
		// advertising a flag must not leave a stale positive behind.
		$platform = isset( $response['platform'] ) && is_array( $response['platform'] )
			? $response['platform']
			: array();

		set_transient( self::PLATFORM_CACHE_KEY, $platform, self::CACHE_TTL );
		set_transient( self::CACHE_KEY, $indexed, self::CACHE_TTL );
		set_transient( self::SCHEMA_KEY, self::SCHEMA, self::CACHE_TTL );

		foreach ( $indexed as $slug => $capabilities ) {
			if ( self::ADOPTION_OPEN === $capabilities['adoption'] ) {
				Dispatcher::dispatch( 'adoption_open', new Adoption_Open( $slug ) );
			}
		}

		return true;
	}

	/**
	 * Read the listing again when the cache was written by an older build (seen
	 * live, 2026-11-21: after the update from 8.0.4 the cached listing kept no
	 * `adoption`, so the take-over read "unknown" and waited for the 6-hourly
	 * heartbeat). One try per few minutes: an unreachable platform never costs
	 * every admin load a round trip.
	 *
	 * @since 8.3.0
	 *
	 * @return bool Whether it read the listing again.
	 */
	public function refresh_if_outdated(): bool {

		if ( self::SCHEMA === (int) get_transient( self::SCHEMA_KEY ) || false !== get_transient( self::SCHEMA_RETRY_KEY ) ) {
			return false;
		}

		set_transient( self::SCHEMA_RETRY_KEY, 1, 5 * MINUTE_IN_SECONDS );

		return $this->refresh();
	}

	/**
	 * Read the full cached matrix. Returns an empty array when the
	 * transient is missing — callers should fall back to conservative
	 * defaults rather than block on platform reachability.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_all(): array {

		$cached = get_transient( self::CACHE_KEY );
		return is_array( $cached ) ? $cached : array();
	}

	/**
	 * @param string $slug
	 *
	 * @return array<string, mixed>|null
	 */
	public function get( string $slug ): ?array {

		$slug = strtolower( $slug );
		$all  = $this->get_all();

		return $all[ $slug ] ?? null;
	}

	/**
	 * Convenience: per-integration `supports_async_actions`. Defaults to
	 * `false` when capability data is missing — conservative posture
	 * means a plugin running ahead of platform deploy doesn't accidentally
	 * mark unrelated integrations as async-eligible.
	 */
	public function is_async_supported( string $slug ): bool {

		$row = $this->get( $slug );
		return null !== $row && (bool) ( $row['supports_async_actions'] ?? false );
	}

	/**
	 * Convenience: per-integration `supports_triggers`.
	 */
	public function is_triggers_supported( string $slug ): bool {

		$row = $this->get( $slug );
		return null !== $row && (bool) ( $row['supports_triggers'] ?? false );
	}

	/**
	 * How the platform lists the integration's take-over of an existing `/v2`
	 * sign-in for this site's license. Only ADOPTION_OPEN invites an attempt.
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug The integration slug.
	 *
	 * @return string One of the ADOPTION_* constants.
	 */
	public function adoption_state( string $slug ): string {

		$row   = $this->get( $slug );
		$state = null === $row ? null : ( $row['adoption'] ?? null );

		return in_array( $state, array( self::ADOPTION_OPEN, self::ADOPTION_CLOSED, self::ADOPTION_NONE ), true ) ? $state : self::ADOPTION_UNKNOWN;
	}

	/** The app's trigger intent version, 0 while its triggers are off on the platform; it never cancels owed retries. */
	public function trigger_intent_version( string $slug ): int {
		$row = $this->get( $slug );
		return self::valid_intent_version( $row['trigger_intent_version'] ?? 0 );
	}
	/**
	 * One of the app's trigger limits as the listing states it (`trigger_limits`): the most a site may put in one
	 * trigger intent or one target under that name. Null when the listing states none: it was not read yet, the app
	 * is not listed or not at trigger intent version 2, or the app has no limit of that name. A caller never assumes
	 * a figure for null, as it never assumes an undeclared capability.
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug The integration slug.
	 * @param string $name The limit's name, such as `lists_per_target`.
	 *
	 * @return int|null
	 */
	public function trigger_limit( string $slug, string $name ): ?int {

		$row    = $this->get( $slug );
		$limits = null === $row || ! is_array( $row['trigger_limits'] ?? null ) ? array() : $row['trigger_limits'];
		$value  = $limits[ $name ] ?? null;

		return is_int( $value ) && 0 < $value ? $value : null;
	}

	/**
	 * A listing row's `trigger_limits`: each named whole number of at least 1, by name. Anything else is left out,
	 * and a row without the member has none.
	 *
	 * @param array<string, mixed> $row The listing's row.
	 *
	 * @return array<string, int>
	 */
	private static function limits_of( array $row ): array {

		$limits = array();
		foreach ( is_array( $row['trigger_limits'] ?? null ) ? $row['trigger_limits'] : array() as $name => $value ) {
			if ( is_string( $name ) && '' !== $name && is_int( $value ) && 0 < $value ) {
				$limits[ $name ] = $value;
			}
		}

		return $limits;
	}

	/**
	 * Valid intent version.
	 *
	 * @param mixed $value The value.
	 * @return int
	 */
	private static function valid_intent_version( $value ): int {
		return is_int( $value ) && 0 <= $value ? $value : 0;
	}

	/**
	 * A listing row's `adoption`, as one of the ADOPTION_* states.
	 *
	 * @param array<string, mixed> $row The listing's row.
	 *
	 * @return string
	 */
	private static function adoption_of( array $row ): string {

		if ( ! array_key_exists( 'adoption', $row ) ) {
			return self::ADOPTION_UNKNOWN;
		}
		if ( null === $row['adoption'] ) {
			return self::ADOPTION_NONE;
		}

		return in_array( $row['adoption'], array( self::ADOPTION_OPEN, self::ADOPTION_CLOSED ), true ) ? $row['adoption'] : self::ADOPTION_UNKNOWN;
	}

	/**
	 * Global `max_handler_backoff_seconds` across all known integrations,
	 * used by D.4 as the polling-cap floor for `Async_Job_Recovery`.
	 *
	 * Per-integration precision intentionally NOT shipped in MVP — would
	 * require persisting `integration` on `wp_uap_async_jobs` and a
	 * Tracker-side resolution step. Global max guarantees we never give
	 * up on a job before ANY integration's worst-case ladder elapses,
	 * which is the customer-data-correctness invariant. Per-integration
	 * tightening is a follow-up when async traffic spans enough vendors
	 * that the loose cap matters.
	 *
	 * @return int Seconds. Zero when no capability data is cached —
	 *             callers should max() with their own conservative floor.
	 */
	public function max_handler_backoff_seconds_global(): int {

		$max = 0;
		foreach ( $this->get_all() as $row ) {
			$candidate = (int) ( $row['max_handler_backoff_seconds'] ?? 0 );
			if ( $candidate > $max ) {
				$max = $candidate;
			}
		}

		return $max;
	}

	/**
	 * Platform-level (not per-integration) capability flags, e.g.
	 * `site_migration`. Conservative: false until a refresh has stored a
	 * truthy flag, so a plugin running ahead of the platform deploy never
	 * assumes an undeclared capability.
	 *
	 * @param string $flag
	 *
	 * @return bool
	 *
	 * @since 8.0.0
	 */
	public function platform_supports( string $flag ): bool {

		$platform = get_transient( self::PLATFORM_CACHE_KEY );

		return is_array( $platform ) && ! empty( $platform[ $flag ] );
	}

	/**
	 * @return string
	 */
	private function integrations_url(): string {

		$base = defined( 'AUTOMATOR_API_URL' )
			? rtrim( (string) AUTOMATOR_API_URL, '/' )
			: 'https://api.automatorplugin.com';

		return (string) Dispatcher::filter(
			'automator_platform_integrations_url',
			$base . AUTOMATOR_PLATFORM_API_PATH . '/integrations'
		);
	}
}
