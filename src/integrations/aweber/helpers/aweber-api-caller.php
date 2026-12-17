<?php
//phpcs:disable PHPCompatibility.Operators.NewOperators.t_coalesceFound

namespace Uncanny_Automator\Integrations\Aweber;

use Exception;
use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;
use Uncanny_Automator\App_Integrations\Token_Refresh_Lock;

/**
 * Class Aweber_Api_Caller
 *
 * Each call goes where Aweber_Route says (core's App_V3_Route_Caller):
 * `/v3/aweber/<route>` on the site's platform connection once its owner signed
 * in again there, or `/v2/aweber` with the site's own access token until then,
 * or while the off-switch `automator_aweber_v3_actions` sends it back. Each
 * `/v2` action is its `/v3` route (`add_subscriber` is `add-subscriber`), and
 * the body is the same less the access token, which only `/v2` carries
 * (Automator-Platform `app/Integrations/AWeber/README.md`, "The actions on
 * `/v3`"). AWeber's answer is under `data` on both routes.
 *
 * `/v2`'s `refresh_access_token` has no `/v3` route: the platform refreshes
 * the account it holds. The site refreshes its own `/v2` token only for a
 * call that goes to `/v2`, and on `/v2`. On `/v3` the shared caller tells
 * every refusal; AWeber's own error check is `/v2` only.
 *
 * @package Uncanny_Automator
 * @property Aweber_App_Helpers $helpers
 */
class Aweber_Api_Caller extends App_V3_Route_Caller {

	use Token_Refresh_Lock;

	/** Where the calls go with the site's `/v2` token. */
	const V2_ENDPOINT = 'v2/aweber';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/aweber';

	/**
	 * The `/v2` access token the last `/v2` request was sent with, refreshed or not; '' while none was sent since it
	 * was last taken.
	 *
	 * @var string
	 */
	private $sent_v2_token = '';

	/**
	 * Set custom properties
	 *
	 * @return void
	 */
	public function set_properties() {
		// Set the credential request key for access token.
		$this->set_credential_request_key( 'access_token' );

		// AWeber uses a 10 minute buffer before token expiry.
		$this->set_token_refresh_buffer_seconds( 600 );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function v2_endpoint(): string {
		return self::V2_ENDPOINT;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function v3_endpoint(): string {
		return self::V3_ENDPOINT;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function helpers_class(): string {
		return Aweber_App_Helpers::class;
	}

	/**
	 * Prepare credentials for use in API requests: the `/v2` access token, refreshed first when it is about to
	 * expire. Only a `/v2` call asks for it.
	 *
	 * @param array $credentials The credentials to prepare.
	 * @param array $args        Additional arguments that may be needed for preparation.
	 *
	 * @return string Valid access token.
	 * @throws Exception If access token is missing or invalid.
	 */
	public function prepare_request_credentials( $credentials, $args ) {

		$token = $credentials['access_token'] ?? null;

		if ( empty( $token ) ) {
			throw new Exception( 'invalid credentials', 400 );
		}

		// Calculate expiry timestamp from date_added + expires_in.
		$date_added = absint( $credentials['date_added'] ?? 0 );
		$expires_in = absint( $credentials['expires_in'] ?? 0 );
		$expires_at = $date_added + $expires_in;

		// Check if token is expired or about to expire.
		if ( $this->is_token_expiring( $expires_at ) ) {
			$credentials = $this->handle_token_refresh_with_lock( $credentials, array( $this, 'refresh_and_store_token' ) );
			$token       = $credentials['access_token'] ?? null;

			if ( empty( $token ) ) {
				throw new Exception( 'invalid credentials', 400 );
			}
		}

		$this->sent_v2_token = (string) $token;

		return $token;
	}

	/**
	 * The `/v2` access token the last `/v2` request was sent with, and forget it: '' while none was sent since the
	 * last take. The token gate binds its proof to it ({@see Aweber_Local_Token}).
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function take_sent_v2_token(): string {
		$token               = $this->sent_v2_token;
		$this->sent_v2_token = '';

		return $token;
	}

	/**
	 * AWeber's error check of a `/v2` answer.
	 *
	 * @param array $response The response.
	 * @param array $args     The arguments.
	 *
	 * @return void
	 * @throws Exception If an error occurs.
	 */
	protected function check_for_v2_errors( $response, $args = array() ) {

		$status_code = isset( $response['statusCode'] ) ? absint( $response['statusCode'] ) : 0;

		// Check for internal invalid credentials error.
		if ( isset( $response['error'] ) && false !== strpos( strtolower( $response['error'] ), 'invalid credentials' ) ) {
			$this->handle_400_error( $response, $args );
			return;
		}

		// Success status codes.
		if ( in_array( $status_code, array( 200, 201, 209 ), true ) ) {
			return;
		}

		// Handle specific status codes.
		if ( 401 === $status_code ) {
			throw new Exception(
				esc_html_x( 'Authentication failed. Please check your AWeber connection.', 'AWeber', 'uncanny-automator' ),
				401
			);
		}

		// Handle 400 errors with parent method for formatted messages.
		if ( 400 === $status_code ) {
			$this->handle_400_error( $response, $args );
			return;
		}

		// Handle other error status codes.
		if ( $status_code >= 400 ) {
			// Check if API proxy already formatted the error message.
			if ( ! empty( $response['error'] ) ) {
				throw new Exception(
					esc_html( $response['error'] ),
					absint( $status_code )
				);
			}

			// Check for message in data.
			if ( ! empty( $response['data']['message'] ) ) {
				throw new Exception(
					esc_html( $response['data']['message'] ),
					absint( $status_code )
				);
			}

			// Generic error message.
			throw new Exception(
				sprintf(
					/* translators: %d: HTTP status code */
					esc_html_x( 'API error (status code: %d). Please try again later.', 'AWeber', 'uncanny-automator' ),
					absint( $status_code )
				),
				absint( $status_code )
			);
		}
	}

	////////////////////////////////////////////////////////////
	// OAuth methods
	////////////////////////////////////////////////////////////

	/**
	 * Refresh the `/v2` access token and store the updated credentials: `/v2`'s own call, whatever the route says.
	 *
	 * Used as callback for handle_token_refresh_with_lock().
	 *
	 * @param array $credentials Current credentials with refresh_token.
	 *
	 * @return array Updated credentials.
	 * @throws Exception If refresh fails.
	 */
	protected function refresh_and_store_token( $credentials ) {

		try {
			// Exclude credentials and error check for refresh request.
			$args = array(
				'include_timeout'     => 15,
				'exclude_error_check' => true,
				'exclude_credentials' => true,
			);

			$body = array(
				'action'        => 'refresh_access_token',
				'refresh_token' => $credentials['refresh_token'] ?? '',
			);

			$response = $this->request_on( false, $body, null, $args );

			if ( ! empty( $response['data'] ) && in_array( $response['statusCode'], array( 200, 201 ), true ) ) {
				// Assign the data to credentials and flag the new time.
				$new_credentials               = $response['data'];
				$new_credentials['date_added'] = time();

				// Store the refreshed credentials.
				$this->helpers->store_credentials( $new_credentials );

				return $this->helpers->get_credentials();
			}

			throw new Exception( 'Token refresh failed', 400 );

		} catch ( Exception $e ) {
			// Disconnect the integration to prevent further invalid requests.
			$this->helpers->delete_credentials();

			// Throw invalid credentials error to inform user they need to reconnect.
			throw new Exception( 'invalid credentials', 400 );
		}
	}

	////////////////////////////////////////////////////////////
	// API methods
	////////////////////////////////////////////////////////////

	/**
	 * Get AWeber accounts
	 *
	 * @return array
	 * @throws Exception If request fails.
	 */
	public function get_accounts() {
		return $this->api_request( 'get_accounts' );
	}

	/**
	 * Get AWeber lists
	 *
	 * @param string $account_id The account ID.
	 *
	 * @return array
	 * @throws Exception If request fails.
	 */
	public function get_lists( $account_id ) {

		if ( empty( $account_id ) ) {
			throw new Exception( esc_html_x( 'Account ID is required.', 'AWeber', 'uncanny-automator' ), 400 );
		}

		return $this->api_request(
			array(
				'action'     => 'get_lists',
				'account_id' => $account_id,
			)
		);
	}

	/**
	 * Get custom fields
	 *
	 * @param string $account_id The account ID.
	 * @param string $list_id    The list ID.
	 *
	 * @return array
	 * @throws Exception If request fails.
	 */
	public function get_custom_fields( $account_id, $list_id ) {

		if ( empty( $account_id ) || empty( $list_id ) ) {
			throw new Exception( esc_html_x( 'Account ID and list ID are required.', 'AWeber', 'uncanny-automator' ), 400 );
		}

		return $this->api_request(
			array(
				'action'     => 'get_custom_fields',
				'account_id' => $account_id,
				'list_id'    => $list_id,
			)
		);
	}

	/**
	 * The accounts the connection's login reaches, on `/v3` whatever route the actions take: the trigger watches the
	 * platform connection's account. Each as its integer id and its uuid in lower case, in AWeber's order.
	 *
	 * @since 8.3.0
	 *
	 * @return array<int, array{id: string, uuid: string, name: string}>
	 * @throws Exception When the site holds no connection, or the platform refuses.
	 */
	public function read_v3_accounts() {
		return $this->on_route(
			true,
			static function ( Aweber_Api_Caller $api ) {
				return self::account_entries( $api->get_accounts() );
			}
		);
	}

	/**
	 * The lists of one account on `/v3`, each as its uuid in lower case and its name, in AWeber's order: a webhook
	 * names a list by its uuid, which `get-lists` answers beside its integer id.
	 *
	 * @since 8.3.0
	 *
	 * @param string $account_id The account's integer id.
	 *
	 * @return array<int, array{uuid: string, name: string}>
	 * @throws Exception When the site holds no connection, or the platform refuses.
	 */
	public function read_v3_list_uuids( $account_id ) {
		return $this->on_route(
			true,
			static function ( Aweber_Api_Caller $api ) use ( $account_id ) {
				$lists = array();
				foreach ( (array) ( $api->get_lists( $account_id )['data']['entries'] ?? array() ) as $entry ) {
					$uuid = is_array( $entry ) ? Aweber_Target_Shape::uuid( $entry['uuid'] ?? null ) : '';
					if ( '' !== $uuid ) {
						$lists[] = array(
							'uuid' => $uuid,
							'name' => is_scalar( $entry['name'] ?? null ) ? (string) $entry['name'] : $uuid,
						);
					}
				}

				return $lists;
			}
		);
	}

	/**
	 * Each account of an answer as its integer id, its uuid in lower case and its name.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $response The answer to `get_accounts`.
	 *
	 * @return array<int, array{id: string, uuid: string, name: string}>
	 */
	public static function account_entries( $response ) {
		$accounts = array();
		foreach ( (array) ( $response['data']['entries'] ?? array() ) as $entry ) {
			if ( ! is_array( $entry ) || ! is_scalar( $entry['id'] ?? null ) ) {
				continue;
			}
			$accounts[] = array(
				'id'   => (string) $entry['id'],
				'uuid' => Aweber_Target_Shape::uuid( $entry['uuid'] ?? null ),
				'name' => is_scalar( $entry['company'] ?? null ) ? (string) $entry['company'] : '',
			);
		}

		return $accounts;
	}
}
