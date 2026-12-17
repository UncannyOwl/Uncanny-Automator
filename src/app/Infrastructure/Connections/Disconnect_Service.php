<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Exception;
use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Client_Interface;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Error_Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Request;

/**
 * Coordinator for v3 connection disconnect — keeps local
 * `uap_connections` state in lockstep with the platform-authoritative
 * `DELETE /app/v1/connections/{id}`, which marks the platform's
 * connection disconnected (wire contract W5).
 *
 * Rule table:
 *
 *  | Platform response                         | Local row | Result     |
 *  |-------------------------------------------|-----------|------------|
 *  | 2xx                                       | deleted   | deleted    |
 *  | 404 / 410 (the connection is gone)        | deleted   | reconciled |
 *  | 401 / 408 / 425 / 429 / 5xx / transport   | preserved | retry      |
 *  | a license, site-signature, throttle or    | preserved | retry      |
 *  | credit answer, whatever its status        |           |            |
 *  | any other status (400, 403, 409, 422 …)   | preserved | failed     |
 *  | (no call: the row is switched off)        | deleted   | removed_locally |
 *
 * Only 2xx, 404 and 410 say anything about the connection. A 401 (the
 * license check, the site-signature check, or the platform's throttle,
 * which also answers 401), a 409, a 422 or a 429 says only that the
 * platform did not act — deleting the local row on one of those would leave
 * a live platform connection this site can no longer see or disconnect.
 * The same holds for a 404 or 410 whose `error.type` puts it in one of those
 * layers (`SITE_NOT_REGISTERED`, for one, can be a 404): no such answer says
 * anything about a connection (platform answers contract 4.8,
 * {@see Platform_Failure::says_nothing_about_a_connection()}).
 * Status is read whether {@see Client_Interface::send()} returned the
 * response or threw it, so an error answered without an error body is
 * classified the same way.
 *
 * A row switched off because this site is a copy holds the source site's
 * connection; removing it is local, with no call (staging-copies R7).
 *
 * The four Google apps that share one Google account ({@see Google_Account_Apps})
 * are disconnected through their own route first, because the generic route
 * never releases the Google account:
 *
 *  | Step | Request                                       | Then                      |
 *  |------|-----------------------------------------------|---------------------------|
 *  | 1    | `DELETE /v3/google-<app>/connection`, the     | any answer but the two    |
 *  |      | connection's id and signature in a JSON body  | below: the rule table     |
 *  | 2    | on 409 `CONNECTION_INACTIVE` or 409           | the rule table, on this   |
 *  |      | `IDENTITY_REVOKED` only: `DELETE              | second answer             |
 *  |      | /app/v1/connections/{id}` for this connection |                           |
 *
 * The app route refuses a connection that is not active (or whose account
 * Google refused) and writes nothing, so the connection keeps the mark that
 * brings it back when the account is signed in again through another app. The
 * generic route withdraws only this connection's mark; it never releases the
 * account and leaves the other apps' marks alone (platform issue #1006 holds
 * the alternative of the app route doing it).
 *
 * {@see self::disconnect_through()} takes the same two steps for an app route
 * the caller names: Google Sheets on the shared Google account, whose slug is
 * not one of the four because a take-over's Sheets connection keeps the
 * generic route.
 *
 * On removal (deleted, reconciled or removed locally) the service fires
 * `automator_v3_connection_deleted` via Dispatcher::action carrying
 * `connection_id` + `integration` so recipe-builder account pickers
 * can refresh without reaching through the registry.
 *
 * @since 8.0.0
 */
final class Disconnect_Service {

	/**
	 * Statuses below 500 on which the platform did not act but a later
	 * attempt can succeed: an expired or throttled license / site-signature
	 * check (401 — the site re-registers on its own when the platform rejects
	 * its credentials), a timeout, too early, rate limited, or no HTTP status
	 * at all.
	 */
	private const RETRYABLE_STATUSES = array( 0, 401, 408, 425, 429 );

	/**
	 * @var Client_Interface
	 */
	private $client;

	/**
	 * @var Connection_Registry
	 */
	private $registry;

	/**
	 * @param Client_Interface    $client   Platform HTTP client.
	 * @param Connection_Registry $registry Local uap_connections store.
	 */
	public function __construct( Client_Interface $client, Connection_Registry $registry ) {

		$this->client   = $client;
		$this->registry = $registry;
	}

	/**
	 * Disconnect the v3 connection identified by `$connection_id`.
	 *
	 * Looks up the local row first — no row means nothing to call. The
	 * request carries no per-connection signature: like every platform-plane
	 * request it is signed with the per-site signing secret by
	 * `Platform_Request_Signature_Injector`. The platform marks its
	 * connection disconnected, ends the site's webhook subscription for it
	 * and keeps the record for its grace window (30 days); authorizing the
	 * same vendor account again within that window reactivates the same
	 * connection.
	 *
	 * @param string $connection_id The platform connection id.
	 *
	 * @return Disconnect_Result
	 */
	public function disconnect( string $connection_id ): Disconnect_Result {

		return $this->disconnect_on( $connection_id, null );
	}

	/**
	 * Disconnect a connection through the app route the caller names, then by
	 * the class's second table, as the four Google apps are: for an app that
	 * disconnects that way though its slug is not one of theirs. Google Sheets
	 * on the shared Google account is one; a connection a take-over adopted
	 * keeps the generic route through {@see self::disconnect()}.
	 *
	 * @since 8.3.0
	 *
	 * @param string $connection_id The platform connection id.
	 * @param string $app_route     The app's disconnect route, for example `v3/google-sheets/connection`.
	 *
	 * @return Disconnect_Result
	 *
	 * @throws \InvalidArgumentException When the route is empty.
	 */
	public function disconnect_through( string $connection_id, string $app_route ): Disconnect_Result {

		if ( '' === trim( $app_route ) ) {
			throw new \InvalidArgumentException( 'An app disconnect route is required.' );
		}

		return $this->disconnect_on( $connection_id, $app_route );
	}

	/**
	 * Disconnect a connection: through the app route given, or the one its
	 * slug names when it is one of the Google apps, else the generic route.
	 *
	 * @param string      $connection_id The platform connection id.
	 * @param string|null $app_route     The app route, or null to go by the connection's slug.
	 *
	 * @return Disconnect_Result
	 */
	private function disconnect_on( string $connection_id, ?string $app_route ): Disconnect_Result {

		// An unreadable registry is not an absent row: reporting it as one would let the caller remove the site's
		// credentials while the platform connection stays live.
		try {
			$connection = $this->registry->read_by_connection_id( $connection_id );
		} catch ( Registry_Read_Failed_Exception $error ) {
			return Disconnect_Result::retry( $error->getMessage() );
		}
		if ( null === $connection ) {
			return Disconnect_Result::not_found_local( $connection_id );
		}

		// A row this copy inherited and switched off holds the SOURCE site's
		// connection, never this site's: the platform would refuse it, and the
		// id must not be sent anywhere. Removing it is a local delete; the
		// source site keeps its connection.
		if ( $connection->is_quarantined() ) {
			return $this->delete_local( $connection, Disconnect_Result::removed_locally() );
		}

		if ( null === $app_route && Google_Account_Apps::is_app( $connection->integration() ) ) {
			$app_route = Google_Account_Apps::disconnect_endpoint( $connection->integration() );
		}

		$answer = null !== $app_route
			? $this->disconnect_google_app( $connection, $app_route )
			: $this->send( $this->generic_request( $connection_id ) );

		return $this->settle( $connection, $answer['status'], $answer['message'], $answer['refusal'] );
	}

	/**
	 * Disconnect a Google app's connection: its own route, then, when that
	 * route refuses a connection that is not active, the generic route for the
	 * same connection (the class's second table).
	 *
	 * @param Connection $connection The local row.
	 * @param string     $app_route  The app's disconnect route.
	 *
	 * @return array{status: int, message: string, refusal: bool, type: string} The answer the rule table settles.
	 */
	private function disconnect_google_app( Connection $connection, string $app_route ): array {

		$answer = $this->send(
			( new Request(
				$app_route,
				array(
					'connection_id'        => $connection->connection_id(),
					'connection_signature' => (string) $connection->connection_signature(),
				),
				'DELETE',
				null,
				null,
				array(),
				$connection->connection_id()
			) )->with_json_body()
		);

		if ( 409 === $answer['status'] && in_array( $answer['type'], array( 'CONNECTION_INACTIVE', 'IDENTITY_REVOKED' ), true ) ) {
			return $this->send( $this->generic_request( $connection->connection_id() ) );
		}

		return $answer;
	}

	/**
	 * The generic disconnect, `DELETE /app/v1/connections/{id}`.
	 *
	 * @param string $connection_id The platform connection id.
	 *
	 * @return Request
	 */
	private function generic_request( string $connection_id ): Request {

		return new Request(
			ltrim( AUTOMATOR_PLATFORM_API_PATH, '/' ) . '/connections/' . rawurlencode( $connection_id ),
			array(),
			'DELETE',
			null,
			null,
			array(),
			$connection_id
		);
	}

	/**
	 * Send a disconnect and read its answer, whether the client returned it or threw it.
	 *
	 * @param Request $request The disconnect request.
	 *
	 * @return array{status: int, message: string, refusal: bool, type: string}
	 */
	private function send( Request $request ): array {

		try {
			return array(
				'status'  => $this->client->send( $request )->status_code(),
				'message' => '',
				'refusal' => false,
				'type'    => '',
			);
		} catch ( Exception $e ) {
			// Client::send() throws an error envelope with its HTTP status as
			// the code, and a transport failure with 500.
			$typed = $e instanceof Platform_Error_Exception;

			return array(
				'status'  => (int) $e->getCode(),
				'message' => $e->getMessage(),
				'refusal' => $typed && $e->failure()->says_nothing_about_a_connection(),
				'type'    => $typed ? $e->failure()->type() : '',
			);
		}
	}

	/**
	 * Apply the rule table to the platform's answer.
	 *
	 * @param Connection $connection  The local row.
	 * @param int        $http_status The platform's status, or 0.
	 * @param string     $message     The platform's description, if any.
	 * @param bool       $refusal     Whether the answer's type puts it in the license,
	 *                                site-signature, throttle or credit layer, which
	 *                                refused before looking at the connection.
	 *
	 * @return Disconnect_Result
	 */
	private function settle( Connection $connection, int $http_status, string $message, bool $refusal ): Disconnect_Result {

		if ( $http_status >= 200 && $http_status < 300 ) {
			return $this->delete_local( $connection, Disconnect_Result::deleted( $http_status ) );
		}

		if ( ! $refusal && ( 404 === $http_status || 410 === $http_status ) ) {
			return $this->delete_local( $connection, Disconnect_Result::reconciled( $http_status, $message ) );
		}

		if ( '' === $message ) {
			$message = sprintf( 'The platform did not disconnect the connection (HTTP %d).', $http_status );
		}

		return ( $refusal || $http_status >= 500 || in_array( $http_status, self::RETRYABLE_STATUSES, true ) )
			? Disconnect_Result::retry( $message, $http_status )
			: Disconnect_Result::failed( $message, $http_status );
	}

	/**
	 * Remove the local row and broadcast the event.
	 *
	 * @param Connection        $connection The local row.
	 * @param Disconnect_Result $result     The outcome being reported.
	 *
	 * @return Disconnect_Result
	 */
	private function delete_local( Connection $connection, Disconnect_Result $result ): Disconnect_Result {

		$this->registry->delete( $connection->id() );

		// Down to one connection, that one is the app's default (Saad, 29 Oct).
		$this->registry->default_sole_connections();

		/**
		 * Fires after a v3 connection has been deleted locally as the
		 * result of a platform disconnect (`DELETE /app/v1/connections/{id}`,
		 * or a Google app's own route) — the platform disconnected it (2xx)
		 * or said it was gone (404 / 410).
		 *
		 * @param string $connection_id The platform connection ULID.
		 * @param string $integration   The integration slug.
		 * @param string $status        Disconnect_Result status constant.
		 */
		Dispatcher::action(
			'automator_v3_connection_deleted',
			$connection->connection_id(),
			$connection->integration(),
			$result->status()
		);

		return $result;
	}
}
