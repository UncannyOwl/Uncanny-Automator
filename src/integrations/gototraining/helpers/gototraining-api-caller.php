<?php

namespace Uncanny_Automator\Integrations\Gototraining;

use Uncanny_Automator\Api_Server;
use Uncanny_Automator\App_Integrations\Api_Caller;
use Uncanny_Automator\App_Integrations\Token_Refresh_Lock;
use Exception;

/**
 * Class Gototraining_Api_Caller
 *
 * @package Uncanny_Automator
 * @property Gototraining_App_Helpers $helpers
 */
class Gototraining_Api_Caller extends Api_Caller {

	use Token_Refresh_Lock;

	/**
	 * GoTo OAuth base URL.
	 *
	 * @var string
	 */
	const OAUTH_BASE_URL = 'https://api.getgo.com/oauth/v2/';

	/**
	 * Get the OAuth base URL.
	 *
	 * @return string
	 */
	public function get_oauth_base_url() {
		return self::OAUTH_BASE_URL;
	}

	////////////////////////////////////////////////////////////
	// Abstract methods
	////////////////////////////////////////////////////////////

	/**
	 * Set properties for API caller.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Use 'client' key for legacy API proxy compatibility.
		$this->set_credential_request_key( 'client' );
	}

	/**
	 * Prepare request credentials for API requests.
	 *
	 * Checks token expiry and refreshes if needed before returning credentials.
	 * Uses locking to prevent concurrent token refresh attempts.
	 *
	 * @param array $credentials The stored credentials (access_token, organizer_key, expires_at).
	 * @param array $args Additional arguments.
	 *
	 * @return array Client credentials for the request.
	 * @throws Exception If required credentials are missing.
	 */
	public function prepare_request_credentials( $credentials, $args ) {

		if ( empty( $credentials['access_token'] ) || empty( $credentials['organizer_key'] ) ) {
			throw new Exception( esc_html_x( 'GoTo Training credentials are missing or invalid. Please reconnect your account.', 'GoToTraining', 'uncanny-automator' ) );
		}

		// Check if token is expired or about to expire (uses trait's buffer).
		$expires_at = $credentials['expires_at'] ?? 0;
		if ( $this->is_token_expiring( $expires_at ) ) {
			$credentials = $this->handle_token_refresh_with_lock( $credentials, array( $this, 'refresh_and_store_token' ) );
		}

		return array(
			'access_token'  => $credentials['access_token'],
			'organizer_key' => $credentials['organizer_key'],
		);
	}

	////////////////////////////////////////////////////////////
	// OAuth methods
	////////////////////////////////////////////////////////////

	/**
	 * Exchange authorization code for access tokens.
	 *
	 * @param string $code  The authorization code from GoTo.
	 * @param string $state The state/nonce parameter for validation.
	 *
	 * @return array Token data from GoTo.
	 * @throws Exception If token exchange fails.
	 */
	public function exchange_code_for_tokens( $code, $state ) {

		// Validate nonce (includes user ID for uniqueness).
		if ( ! wp_verify_nonce( $state, 'automator_gtt_oauth_' . get_current_user_id() ) ) {
			throw new Exception( esc_html_x( 'Invalid OAuth state. Please try again.', 'GoToTraining', 'uncanny-automator' ) );
		}

		$params = array(
			'method'  => 'POST',
			'url'     => self::OAUTH_BASE_URL . 'token',
			'headers' => array(
				'Content-Type'  => 'application/x-www-form-urlencoded; charset=utf-8',
				'Authorization' => 'Basic ' . base64_encode( $this->helpers->get_client_id() . ':' . $this->helpers->get_client_secret() ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'Accept'        => 'application/json',
			),
			'body'    => array(
				'code'         => $code,
				'grant_type'   => 'authorization_code',
				'redirect_uri' => $this->helpers->get_settings_page_url(),
			),
		);

		$response = Api_Server::call( $params );

		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			throw new Exception( esc_html_x( 'Error validating OAuth tokens', 'GoToTraining', 'uncanny-automator' ) );
		}

		$token_data = json_decode( $response['body'], true );

		if ( empty( $token_data['access_token'] ) ) {
			throw new Exception( esc_html_x( 'Invalid token response from GoTo', 'GoToTraining', 'uncanny-automator' ) );
		}

		return $token_data;
	}

	/**
	 * Refresh access token and store updated credentials.
	 *
	 * Used as callback for handle_token_refresh_with_lock().
	 *
	 * @param array $credentials Current credentials with refresh_token.
	 *
	 * @return array Updated credentials.
	 * @throws Exception If refresh fails.
	 */
	protected function refresh_and_store_token( $credentials ) {

		if ( empty( $credentials['refresh_token'] ) ) {
			throw new Exception( esc_html_x( 'GoTo Training credentials have expired. Please reconnect your account.', 'GoToTraining', 'uncanny-automator' ) );
		}

		// Another request may have refreshed since these credentials were read: its pair is the one to use.
		try {
			$rotated = $this->credentials_rotated_since( $credentials, array( 'organizer_key', 'email' ) );
		} catch ( \RuntimeException $unusable ) {
			unset( $unusable );
			throw new Exception( esc_html_x( 'The GoTo credentials could not be read or changed while they were refreshed. Please try again.', 'GoTo', 'uncanny-automator' ) );
		}
		if ( null !== $rotated ) {
			return $rotated;
		}

		$token_data = $this->refresh_access_token( $credentials['refresh_token'] );

		// Merge the new token data onto what is stored now (preserves organizer_key, user info), written only while
		// that is still what was read.
		$helpers = $this->helpers;
		try {
			$stored = $this->store_refreshed_credentials(
				$credentials,
				array( 'organizer_key', 'email' ),
				static function ( array $stored ) use ( $helpers, $token_data ) {
					return $helpers->prepare_credentials_for_storage( array_merge( $stored, $token_data ) );
				}
			);
		} catch ( \RuntimeException $unsaved ) {
			unset( $unsaved );
			throw new Exception( esc_html_x( 'The refreshed credentials could not be saved. Please try again.', 'GoToTraining', 'uncanny-automator' ) );
		}

		return $stored;
	}

	/**
	 * Refresh access token using refresh token.
	 *
	 * @param string $refresh_token The refresh token.
	 *
	 * @return array Token data from GoTo.
	 * @throws Exception If refresh fails.
	 */
	private function refresh_access_token( $refresh_token ) {

		$params = array(
			'method'  => 'POST',
			'url'     => self::OAUTH_BASE_URL . 'token',
			'headers' => array(
				'Content-Type'  => 'application/x-www-form-urlencoded; charset=utf-8',
				'Authorization' => 'Basic ' . base64_encode( $this->helpers->get_client_id() . ':' . $this->helpers->get_client_secret() ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'Accept'        => 'application/json',
			),
			'body'    => array(
				'refresh_token' => $refresh_token,
				'grant_type'    => 'refresh_token',
			),
		);

		$response = Api_Server::call( $params );

		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			throw new Exception( esc_html_x( 'GoTo Training credentials have expired. Please reconnect your account.', 'GoToTraining', 'uncanny-automator' ) );
		}

		$token_data = json_decode( $response['body'], true );
		if ( empty( $token_data['access_token'] ) ) {
			throw new Exception( esc_html_x( 'Failed to refresh GoTo Training token. Please reconnect your account.', 'GoToTraining', 'uncanny-automator' ) );
		}

		return $token_data;
	}

	////////////////////////////////////////////////////////////
	// API methods
	////////////////////////////////////////////////////////////

	/**
	 * Register a specific attendee to a training session.
	 *
	 * Shared by the user action (GTT_REGISTERUSER, resolves the WP user)
	 * and the non-user action (GTT_REGISTERATTENDEE, fields supplied
	 * directly). GoTo requires givenName + surname, so fall back to the
	 * email local-part when either is empty.
	 *
	 * @param string $training_key Training key.
	 * @param string $given_name   Attendee first name.
	 * @param string $surname      Attendee last name.
	 * @param string $email        Attendee email.
	 * @param mixed  $action_data  Action data for logging.
	 *
	 * @return array The registration data (joinUrl, confirmationUrl, registrantKey).
	 * @throws Exception On API errors.
	 */
	public function register_attendee( $training_key, $given_name, $surname, $email, $action_data = null ) {

		if ( ! empty( $email ) ) {
			$email_parts = explode( '@', $email );
			$given_name  = empty( $given_name ) ? $email_parts[0] : $given_name;
			$surname     = empty( $surname ) ? $email_parts[0] : $surname;
		}

		$body = array(
			'action'       => 'gtt_register_user',
			'training_key' => $training_key,
			'user'         => wp_json_encode(
				array(
					'givenName' => $given_name,
					'surname'   => $surname,
					'email'     => $email,
				)
			),
		);

		$response = $this->api_request( $body, $action_data );

		$jsondata = $response['data'];
		$code     = $response['statusCode'];

		if ( 200 !== $code && 201 !== $code ) {
			throw new Exception( esc_html( $jsondata['description'] ), absint( $code ) );
		}

		if ( ! isset( $jsondata['joinUrl'] ) ) {
			throw new Exception( esc_html_x( 'Error adding attendee to GoTo Training', 'GoToTraining', 'uncanny-automator' ) );
		}

		return $jsondata;
	}

	/**
	 * Register the recipe's WP user to a training session.
	 *
	 * @param int    $user_id     User ID.
	 * @param string $training_key Training key.
	 * @param mixed  $action_data Action data for logging.
	 *
	 * @return array The registration data (joinUrl, confirmationUrl, registrantKey).
	 * @throws Exception On API errors.
	 */
	public function register_user_to_training( $user_id, $training_key, $action_data = null ) {

		$user = get_userdata( $user_id );

		if ( empty( $user ) ) {
			throw new Exception( esc_html_x( 'GoTo Training user not found.', 'GoToTraining', 'uncanny-automator' ) );
		}

		$jsondata = $this->register_attendee( $training_key, $user->first_name, $user->last_name, $user->user_email, $action_data );

		update_user_meta( $user_id, '_uncannyowl_gtt_training_' . $training_key . '_registrantKey', $jsondata['registrantKey'] );
		update_user_meta( $user_id, '_uncannyowl_gtt_training_' . $training_key . '_joinUrl', $jsondata['joinUrl'] );
		update_user_meta( $user_id, '_uncannyowl_gtt_training_' . $training_key . '_confirmationUrl', $jsondata['confirmationUrl'] );

		return $jsondata;
	}

	/**
	 * Unregister a registrant from a training session by registrant key.
	 *
	 * Shared by the user action (GTT_UNREGISTERUSER, key from user meta)
	 * and the non-user action (GTT_UNREGISTERATTENDEE, key supplied
	 * directly).
	 *
	 * @param string $training_key   Training key.
	 * @param string $registrant_key Registrant key.
	 * @param mixed  $action_data    Action data for logging.
	 *
	 * @return void
	 * @throws Exception On API errors.
	 */
	public function unregister_registrant( $training_key, $registrant_key, $action_data = null ) {

		$body = array(
			'action'              => 'gtt_unregister_user',
			'training_key'        => $training_key,
			'user_registrant_key' => $registrant_key,
		);

		$response = $this->api_request( $body, $action_data );

		$jsondata = $response['data'];
		$code     = $response['statusCode'];

		if ( 200 !== $code && 201 !== $code && 204 !== $code ) {
			throw new Exception( esc_html( $jsondata['description'] ) );
		}
	}

	/**
	 * Unregister the recipe's WP user from a training session.
	 *
	 * @param int    $user_id     User ID.
	 * @param string $training_key Training key.
	 * @param mixed  $action_data Action data for logging.
	 *
	 * @return void
	 * @throws Exception On API errors.
	 */
	public function unregister_user_from_training( $user_id, $training_key, $action_data = null ) {

		$user_registrant_key = get_user_meta( $user_id, '_uncannyowl_gtt_training_' . $training_key . '_registrantKey', true );

		if ( empty( $user_registrant_key ) ) {
			throw new Exception( esc_html_x( 'User was not registered for training session.', 'GoToTraining', 'uncanny-automator' ) );
		}

		$this->unregister_registrant( $training_key, $user_registrant_key, $action_data );

		delete_user_meta( $user_id, '_uncannyowl_gtt_training_' . $training_key . '_registrantKey' );
		delete_user_meta( $user_id, '_uncannyowl_gtt_training_' . $training_key . '_joinUrl' );
		delete_user_meta( $user_id, '_uncannyowl_gtt_training_' . $training_key . '_confirmationUrl' );
	}
}
