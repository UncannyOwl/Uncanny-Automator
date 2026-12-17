<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Cache;

use Uncanny_Automator\App\Events\Dtos\App_Event_Received;
use Uncanny_Automator\App\Events\Dtos\Connection_Changed;
use Uncanny_Automator\App\Events\Dtos\Connection_Rebound;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Request;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Response;
use Uncanny_Automator\App\Infrastructure\Connections\Connection_Registry;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;
use function Uncanny_Automator\App\Infrastructure\automator_picker_caches;

/**
 * When an app's picker caches ({@see Picker_Caches}) are emptied: whenever
 * what they were read through, or what they read, may have changed.
 *
 *  | Trip                                             | Heard on                                        |
 *  |--------------------------------------------------|-------------------------------------------------|
 *  | The platform delivered one of the app's events   | `automator_event_app_event_received`            |
 *  | A sign-in or take-over stored, a connection      | `automator_event_connection_changed` (every     |
 *  | rebound, replaced, handed an identity, deleted,  | write `Connection_Registry` makes but a row's   |
 *  | made the default, or marked down                 | last-used time)                                 |
 *  | A rebind written beside the registry (the        | `automator_event_connection_rebound`            |
 *  | trigger-intent journal's identity handover)      |                                                 |
 *  | A platform answer to a call made with one of the | `automator_platform_response`                   |
 *  | app's connections says the account, its scopes   |                                                 |
 *  | or what was asked for is gone: IDENTITY_REVOKED, |                                                 |
 *  | SCOPE_INSUFFICIENT, a CONNECTION_* answer,       |                                                 |
 *  | RESOURCE_NOT_FOUND, or the vendor's 403          |                                                 |
 *  | INSUFFICIENT_PRIVILEGES                          |                                                 |
 *
 * Every trip empties all of the app's picker caches: none of them is kept per
 * connection, and a cache read again costs one read when a picker next opens.
 *
 * Registered on every request from `Application_Bootstrap`: the trips happen
 * on any request (a platform webhook, a cron drain, a connection sync).
 *
 * @since 8.3.0
 */
final class Picker_Cache_Trips {

	/**
	 * Failure kinds that say a connection's account or scopes changed.
	 *
	 * @var array<int, string>
	 */
	private const CONNECTION_KINDS = array(
		Platform_Failure::KIND_IDENTITY_REVOKED,
		Platform_Failure::KIND_SCOPE_INSUFFICIENT,
		Platform_Failure::KIND_CONNECTION_OUT_OF_SYNC,
	);

	/**
	 * The platform's type for something a connection can no longer reach (an account, a list, a file).
	 *
	 * @var string
	 */
	private const NOT_FOUND_TYPE = 'RESOURCE_NOT_FOUND';

	/**
	 * The vendor refusing an operation for lack of permission (platform answers contract 4.5).
	 *
	 * @var string
	 */
	private const VENDOR_REFUSAL = '403 INSUFFICIENT_PRIVILEGES';

	/**
	 * @var Picker_Caches|null
	 */
	private ?Picker_Caches $caches;

	/**
	 * @var Connection_Registry|null
	 */
	private ?Connection_Registry $registry;

	/**
	 * @param Picker_Caches|null       $caches   The picker caches; the site's, read at each trip, when not given.
	 * @param Connection_Registry|null $registry The connections; the site's, read at each trip, when not given.
	 */
	public function __construct( ?Picker_Caches $caches = null, ?Connection_Registry $registry = null ) {
		$this->caches   = $caches;
		$this->registry = $registry;
	}

	/**
	 * Listen for every trip. Idempotent: WordPress drops a second identical listener.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'automator_event_app_event_received', array( $this, 'on_app_event' ) );
		add_action( 'automator_event_connection_changed', array( $this, 'on_connection_changed' ) );
		add_action( 'automator_event_connection_rebound', array( $this, 'on_rebound' ) );
		add_action( 'automator_platform_response', array( $this, 'on_platform_response' ), 10, 2 );
	}

	/**
	 * The platform delivered one of the app's events.
	 *
	 * @param mixed $event The event payload.
	 *
	 * @return void
	 */
	public function on_app_event( $event = null ): void {
		if ( $event instanceof App_Event_Received ) {
			$this->caches()->purge( $event->integration() );
		}
	}

	/**
	 * The registry changed one of the app's connections.
	 *
	 * @param mixed $event The event payload.
	 *
	 * @return void
	 */
	public function on_connection_changed( $event = null ): void {
		if ( $event instanceof Connection_Changed ) {
			$this->caches()->purge( $event->integration() );
		}
	}

	/**
	 * Connection sync rebound one of the app's connections.
	 *
	 * @param mixed $event The event payload.
	 *
	 * @return void
	 */
	public function on_rebound( $event = null ): void {
		if ( $event instanceof Connection_Rebound ) {
			$this->caches()->purge( $event->integration() );
		}
	}

	/**
	 * A platform answer to a call made with one of the app's connections. The
	 * action passes `(Response, Request)`; anything else is ignored.
	 *
	 * @param mixed $response The platform's answer.
	 * @param mixed $request  The request it answers.
	 *
	 * @return void
	 */
	public function on_platform_response( $response = null, $request = null ): void {

		if ( ! $response instanceof Response || ! $request instanceof Request ) {
			return;
		}

		$connection_id = (string) $request->connection_id();

		if ( '' === $connection_id || ! self::says_reach_changed( $response ) ) {
			return;
		}

		$connection = $this->registry()->get_by_connection_id( $connection_id );

		if ( null !== $connection ) {
			$this->caches()->purge( $connection->integration() );
		}
	}

	/**
	 * The picker caches.
	 *
	 * @return Picker_Caches
	 */
	private function caches(): Picker_Caches {
		return $this->caches ?? automator_picker_caches();
	}

	/**
	 * The connections.
	 *
	 * @return Connection_Registry
	 */
	private function registry(): Connection_Registry {
		return $this->registry ?? automator_connection_registry();
	}

	/**
	 * Whether a failed answer says what the connection reaches changed.
	 *
	 * @param Response $response The platform's answer.
	 *
	 * @return bool
	 */
	private static function says_reach_changed( Response $response ): bool {

		$failure = Platform_Failure::from_response( $response );

		if ( null === $failure ) {
			return false;
		}

		return in_array( $failure->kind(), self::CONNECTION_KINDS, true )
			|| self::NOT_FOUND_TYPE === $failure->type()
			|| self::VENDOR_REFUSAL === $failure->status() . ' ' . $failure->type();
	}
}
