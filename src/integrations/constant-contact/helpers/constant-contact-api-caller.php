<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;
use Exception;

/**
 * Class Constant_Contact_Api_Caller
 *
 * Each call goes where Constant_Contact_Route says (core's App_V3_Route_Caller):
 * `/v3/constant-contact/<route>` on the site's platform connection once the
 * take-over gave it one, or `/v2/constant-contact` with the tokens the `/v2`
 * sign-in stored until then, or while the off-switch
 * `automator_constant-contact_v3_actions` sends it back. The `/v3` body is the
 * `/v2` body less `action` and `access_token`: the platform holds the account's
 * token and refreshes it, so the site refreshes only its `/v2` tokens, and only
 * on `/v2`. On `/v3` the shared caller tells every refusal; Constant Contact's
 * own error check is `/v2` only.
 *
 * @package Uncanny_Automator
 *
 * @property Constant_Contact_App_Helpers $helpers
 */
class Constant_Contact_Api_Caller extends App_V3_Route_Caller {

	/** Where the calls go with the site's `/v2` tokens. */
	const V2_ENDPOINT = 'v2/constant-contact';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/constant-contact';

	/** Each `/v2` action's `/v3` route, in the snake case the request builder turns into the path. */
	const V3_ACTIONS = array(
		'contact_fields_get'   => 'list_contact_fields',
		'list_memberships_get' => 'list_lists',
		'contact_delete'       => 'delete_contact',
		'contact_list_add_to'  => 'add_contact_to_list',
		'contact_tag_add_to'   => 'add_tag_to_contact',
	);

	/** How long a `/v2` refresh waits for a take-over in flight (the platform gives a take-over 10 seconds). */
	const REFRESH_WAIT = 12;

	/**
	 * The lock the `/v2` refresh shares with the take-over; built on first use.
	 *
	 * @var Constant_Contact_Token_Lock|null
	 */
	private $token_lock = null;

	/**
	 * Set properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Set the credential request key.
		$this->set_credential_request_key( 'access_token' );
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
		return Constant_Contact_App_Helpers::class;
	}

	/**
	 * The body as the `/v3` route takes it: the `/v2` action as its route.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $body The body, or the single action string.
	 *
	 * @return array
	 */
	protected function v3_body( $body ) {
		$body   = is_array( $body ) ? $body : array( 'action' => (string) $body );
		$action = (string) ( $body['action'] ?? '' );

		$body['action'] = self::V3_ACTIONS[ $action ] ?? $action;

		return $body;
	}

	/**
	 * Send a call where the route says. A `/v2` call whose token is about to expire refreshes it first, under the lock
	 * the take-over shares; the route is decided only after that, so a call that waited out a take-over (which deleted
	 * the spent tokens) goes to `/v3` instead of sending them.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $body        The body, or the single action string.
	 * @param mixed $action_data The action data, for the call that writes.
	 * @param array $args        Method arguments.
	 *
	 * @return array
	 * @throws Exception When the call fails.
	 */
	public function api_request( $body, $action_data = null, $args = array() ) {
		if ( empty( $args['exclude_credentials'] ) && ! $this->on_v3() ) {
			$stored = automator_get_option( Constant_Contact_Route::LOCAL_TOKEN_OPTION, array(), true );
			if ( is_array( $stored ) && $this->should_refresh_token( $stored ) ) {
				$this->refresh_access_token( $stored );
			}
		}

		return parent::api_request( $body, $action_data, $args );
	}

	/**
	 * Prepare the `/v2` request credentials: the access token, refreshed first when it is about to expire.
	 *
	 * @param mixed $credentials
	 * @param array $args
	 *
	 * @return string
	 * @throws Exception
	 */
	public function prepare_request_credentials( $credentials, $args = array() ) {
		// Check if token needs refresh.
		if ( $this->should_refresh_token( $credentials ) ) {
			$credentials = $this->refresh_access_token( $credentials );
		}

		return $credentials['access_token'];
	}

	/**
	 * Check if token should be refreshed.
	 *
	 * @param array $credentials
	 * @return bool
	 */
	private function should_refresh_token( $credentials ) {
		// Check if we have expires_in and refresh_token.
		if ( empty( $credentials['expires_in'] ) || empty( $credentials['refresh_token'] ) ) {
			return false;
		}

		// Check if token is about to expire (within 2 hours).
		$expires_at   = $credentials['expires_at'] ?? 0;
		$current_time = time();
		$buffer_time  = 2 * HOUR_IN_SECONDS;

		return ( $expires_at - $buffer_time ) <= $current_time;
	}

	/**
	 * Refresh the access token, under the lock the take-over shares ({@see Constant_Contact_Token_Lock}): both spend
	 * the refresh token. When the lock stays held (a take-over in flight), nothing is refreshed and the call goes
	 * with the tokens it has.
	 *
	 * @param array $credentials The tokens this call read.
	 *
	 * @return array The tokens to call with.
	 * @throws Exception When Constant Contact refuses the refresh.
	 */
	private function refresh_access_token( $credentials ) {
		$tokens = $credentials;

		$this->token_lock()->hold(
			function () use ( $credentials, &$tokens ) {
				$tokens = $this->refresh_unless_settled( $credentials );
			},
			self::REFRESH_WAIT
		);

		return $tokens;
	}

	/**
	 * Under the lock: refresh, unless another request already settled the tokens while this one waited.
	 *
	 * @param array $credentials The tokens this call read.
	 *
	 * @return array The tokens to call with.
	 * @throws Exception When Constant Contact refuses the refresh.
	 * @throws \RuntimeException When the stored tokens can't be read: nothing is refreshed or deleted.
	 */
	private function refresh_unless_settled( $credentials ) {
		// Read past every cache, and stop on a read that failed: a failed read is not "no tokens".
		$stored = automator_options()->get_option_strictly( Constant_Contact_Route::LOCAL_TOKEN_OPTION, array() );

		// The take-over landed: it spent the refresh token and deleted the row. Nothing to refresh, and nothing is deleted
		// here; this request drops its cached copy of the tokens it read before the wait, so the call decides its route
		// again ({@see api_request()}).
		if ( ! is_array( $stored ) || empty( $stored['refresh_token'] ) ) {
			automator_options()->forget_cached( Constant_Contact_Route::LOCAL_TOKEN_OPTION );
			return $credentials;
		}

		// Another request refreshed while this one waited: its tokens are the live ones.
		if ( ( $credentials['refresh_token'] ?? '' ) !== $stored['refresh_token'] ) {
			return $stored;
		}

		$body = array(
			'access_token'  => $credentials['access_token'],
			'refresh_token' => $credentials['refresh_token'],
			'action'        => 'refresh_access_token',
		);

		$response = $this->api_request( $body, null, array( 'exclude_credentials' => true ) );

		if ( ! isset( $response['data'] ) ) {
			throw new Exception( esc_html_x( 'Failed to refresh access token.', 'Constant Contact', 'uncanny-automator' ) );
		}

		// An answer that names no refresh token keeps the one presented, as the platform's own refresh does.
		if ( empty( $response['data']['refresh_token'] ) ) {
			$response['data']['refresh_token'] = $credentials['refresh_token'];
		}

		$response['data']['expires_at'] = time() + intval( $response['data']['expires_in'] );
		// The refresh is the same account's: its answer carries no account id, so the one stored stays.
		if ( '' !== Constant_Contact_Adoption_Context::account_id( $stored ) ) {
			$response['data']['encoded_account_id'] = $stored['encoded_account_id'];
		}
		$this->helpers->store_refreshed_credentials( $response['data'], $credentials );

		return $response['data'];
	}

	/**
	 * @return Constant_Contact_Token_Lock
	 */
	private function token_lock() {
		if ( null === $this->token_lock ) {
			$this->token_lock = new Constant_Contact_Token_Lock();
		}

		return $this->token_lock;
	}

	/**
	 * Get user info.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_user_info() {
		return $this->api_request( 'get_user_info' );
	}

	/**
	 * Get contact custom fields.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function contact_fields_get() {
		return $this->api_request( 'contact_fields_get' );
	}

	/**
	 * Get tags list.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function list_tags() {
		return $this->api_request( 'list_tags' );
	}

	/**
	 * Get list memberships.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function list_memberships_get() {
		return $this->api_request( 'list_memberships_get' );
	}

	/**
	 * Create or update a contact.
	 *
	 * @param array $body
	 * @param array $action_data
	 *
	 * @return array
	 * @throws Exception
	 */
	public function create_contact( $body, $action_data = null ) {
		$body['action'] = 'create_contact';
		return $this->api_request( $body, $action_data );
	}

	/**
	 * Delete a contact.
	 *
	 * @param string $email_address
	 * @param array $action_data
	 *
	 * @return array
	 * @throws Exception
	 */
	public function contact_delete( $email_address, $action_data = null ) {
		$body = array(
			'action'        => 'contact_delete',
			'email_address' => $email_address,
		);

		return $this->api_request( $body, $action_data );
	}

	/**
	 * Add contact to list.
	 *
	 * @param string $email_address
	 * @param string $list_id
	 * @param array $action_data
	 * @return array
	 * @throws Exception
	 */
	public function contact_list_add_to( $email_address, $list_id, $action_data = null ) {
		$body = array(
			'action'        => 'contact_list_add_to',
			'email_address' => $email_address,
			'list'          => $list_id,
		);

		return $this->api_request( $body, $action_data );
	}

	/**
	 * Add tag to contact.
	 *
	 * @param string $email_address
	 * @param string $tag_id
	 * @param array $action_data
	 *
	 * @return array
	 * @throws Exception
	 */
	public function contact_tag_add_to( $email_address, $tag_id, $action_data = null ) {
		$body = array(
			'action'        => 'contact_tag_add_to',
			'email_address' => $email_address,
			'tag'           => $tag_id,
		);

		return $this->api_request( $body, $action_data );
	}

	/**
	 * Check a `/v2` answer for errors.
	 *
	 * @param array $response
	 * @param array $args
	 * @return void
	 * @throws Exception
	 */
	protected function check_for_v2_errors( $response, $args = array() ) {

		if ( ! empty( $response['data']['error_key'] ) ) {
			$message = sprintf( '[%s] &mdash; %s', $response['data']['error_key'], $response['data']['error_message'] );
			throw new Exception( esc_html( $message ), absint( $response['statusCode'] ) );
		}

		if ( ! in_array( $response['statusCode'], array( 200, 201, 204 ), true ) ) {

			// The platform's description says what went wrong; the status and data are the fallback.
			$this->throw_platform_description( $response );

			$error_message = sprintf(
				// translators: 1: status code, 2: response data
				esc_html_x( "Constant Contact has responded with status code %1\$d\n%2\$s", 'Constant Contact', 'uncanny-automator' ),
				$response['statusCode'],
				wp_json_encode( $response['data'] ?? array() )
			);

			throw new Exception( esc_html( $error_message ) );
		}
	}
}
