<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;
use Exception;

/**
 * Class HubSpot_Api_Caller
 *
 * Each call goes where HubSpot_Route says (core's App_V3_Route_Caller):
 * `/v3/hubspot/<route>` on the site's platform connection once the take-over or
 * the platform's own sign-in gave it one, or `/v2/hubspot` with the reference
 * the `/v2` sign-in left until then, or while the off-switch
 * `automator_hubspot_v3_actions` sends it back. The `/v3` body is the `/v2`
 * body: the platform holds the grant, so the reference never goes on it, and the
 * `/v2` action is the route (`get_lists` is `list-lists`). HubSpot's answer is
 * under `data` on both routes, so the actions read one shape. On `/v3` the
 * shared caller tells every refusal; HubSpot's own error check is `/v2` only.
 *
 * `/v2`'s `disconnect` is not a route of `/v3`, and the caller never sends it
 * once the site moved ({@see HubSpot_Route::has_moved()}).
 *
 * @package Uncanny_Automator
 *
 * @property HubSpot_App_Helpers $helpers
 */
class HubSpot_Api_Caller extends App_V3_Route_Caller {

	/** Where the calls go with the site's `/v2` reference. */
	const V2_ENDPOINT = 'v2/hubspot';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/hubspot';

	/** Each `/v2` action's `/v3` route, in the snake case the request builder turns into the path. */
	const V3_ACTIONS = array(
		'get_fields'        => 'list_fields',
		'get_lists'         => 'list_lists',
		'access_token_info' => 'get_account_info',
	);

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
		return HubSpot_App_Helpers::class;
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

	////////////////////////////////////////////////////////////
	// Abstract override methods
	////////////////////////////////////////////////////////////

	/**
	 * Prepare credentials for use in API requests.
	 *
	 * @param array $credentials The raw credentials from options to prepare.
	 * @param array $args        Additional arguments that may be needed for preparation.
	 *
	 * @return string - The prepared credentials JSON string.
	 */
	public function prepare_request_credentials( $credentials, $args ) {

		if ( empty( $credentials['hubspot_id'] ) || empty( $credentials['vault_signature'] ) ) {
			throw new Exception( esc_html_x( 'Invalid credentials', 'HubSpot', 'uncanny-automator' ) );
		}

		return wp_json_encode(
			array(
				'vault_signature' => $credentials['vault_signature'],
				'hubspot_id'      => $credentials['hubspot_id'],
			)
		);
	}

	/**
	 * Check for errors in API response.
	 *
	 * @param array $response
	 * @param array $args
	 * @return void
	 *
	 * @throws Exception
	 */
	protected function check_for_v2_errors( $response, $args = array() ) {

		if ( isset( $response['data']['status'] ) && 'error' === $response['data']['status'] ) {

			$message = $this->extract_error_message( $response );

			throw new Exception( esc_html( $message ) );
		}

		if ( 200 !== intval( $response['statusCode'] ) ) {
			throw new Exception(
				sprintf(
					// translators: %s: API status code
					esc_html_x( 'API returned an error: %s', 'HubSpot', 'uncanny-automator' ),
					absint( $response['statusCode'] )
				),
				absint( $response['statusCode'] )
			);
		}
	}

	////////////////////////////////////////////////////////////
	// Integration specific methods
	////////////////////////////////////////////////////////////

	/**
	 * Extract error message from API response.
	 *
	 * @param  array $response
	 * @return string
	 */
	public function extract_error_message( $response ) {

		$message = esc_html_x( 'API returned an error:', 'HubSpot', 'uncanny-automator' ) . $response['statusCode'];

		if ( ! empty( $response['data']['message'] ) ) {
			$message = $response['data']['message'] . "\n";
		}

		if ( ! empty( $response['data']['validationResults'] ) ) {

			foreach ( $response['data']['validationResults'] as $result ) {

				if ( ! empty( $result['error'] ) ) {
					$message .= '(' . $result['error'] . ')';
				}

				if ( ! empty( $result['name'] ) ) {
					$message .= ' Field: ' . $result['name'];
				}

				if ( ! empty( $result['message'] ) ) {
					$message .= "\n" . $result['message'] . ')';
				}
			}
		}

		return $message;
	}

	/**
	 * An object's properties, for an updated trigger's picker: a contact's on the route the site's calls take, as the
	 * actions read them (`get_fields`, `list-fields`); a company's or a deal's on `/v3` (`list-fields` with `object`),
	 * which `/v2` does not offer. Each in v1's field shape, under `data`.
	 *
	 * @since 8.3.0
	 *
	 * @param string $crm_object `contacts`, `companies` or `deals`.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the read or cannot be reached.
	 */
	public function list_object_properties( $crm_object ) {
		if ( 'contacts' === $crm_object ) {
			return $this->api_request( 'get_fields' );
		}

		return $this->request_on(
			true,
			array(
				'action' => 'get_fields',
				'object' => $crm_object,
			)
		);
	}

	/**
	 * One page of the account's forms, for the form trigger's picker (`/v3` `list-forms`): `forms` and `after`, the
	 * next page's cursor, null on the last.
	 *
	 * @since 8.3.0
	 *
	 * @param string $after The cursor of the page to read; '' for the first.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the read or cannot be reached.
	 */
	public function list_forms( $after = '' ) {
		$body = array( 'action' => 'list_forms' );
		if ( '' !== $after ) {
			$body['after'] = $after;
		}

		return $this->request_on( true, $body );
	}

	/**
	 * A form's fields, for the form trigger's tokens (`/v3` `list-form-fields`): `id`, `name` and `fields`, each its
	 * `name`, `label` and `type`.
	 *
	 * @since 8.3.0
	 *
	 * @param string $form_id The form's GUID.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the read or cannot be reached.
	 */
	public function list_form_fields( $form_id ) {
		return $this->request_on(
			true,
			array(
				'action'  => 'list_form_fields',
				'form_id' => $form_id,
			)
		);
	}

	/**
	 * Get token info from API.
	 *
	 * @return array|false
	 */
	public function get_connected_account_info() {
		try {
			return $this->read_account_info();
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * HubSpot's word on the connection's token: who is connected (`user`) and the portal's domain (`hub_domain`).
	 * `/v3`'s answer keeps those two and withholds the token.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 * @throws Exception When HubSpot can't be read, or says nothing.
	 */
	public function read_account_info() {
		$response = $this->api_request( 'access_token_info' );

		if ( empty( $response['data'] ) || ! is_array( $response['data'] ) ) {
			throw new Exception( esc_html_x( 'HubSpot answered no account.', 'HubSpot', 'uncanny-automator' ) );
		}

		return $response['data'];
	}

	/**
	 * Create or update a contact.
	 *
	 * @param  mixed $properties
	 * @param  bool $update
	 * @param  mixed $action_data
	 * @return array
	 */
	public function create_contact( $properties, $update = true, $action_data = null ) {

		$params = array(
			'action'     => $update ? 'create_or_update_contact' : 'create_contact',
			'properties' => wp_json_encode( $properties ),
		);

		$response = $this->api_request( $params, $action_data );

		return $response;
	}

	/**
	 * Add contact to segment.
	 *
	 * @param  mixed $list_id
	 * @param  mixed $email
	 * @param  mixed $action_data
	 * @return array
	 */
	public function add_contact_to_list( $list_id, $email, $action_data ) {

		if ( empty( $email ) ) {
			throw new Exception( esc_html_x( 'Email is missing', 'HubSpot', 'uncanny-automator' ) );
		}

		if ( empty( $list_id ) ) {
			throw new Exception( esc_html_x( 'Segment is missing', 'HubSpot', 'uncanny-automator' ) );
		}

		$params = array(
			'action' => 'add_contact_to_list',
			'email'  => $email,
			'list'   => $list_id,
		);

		return $this->api_request( $params, $action_data );
	}

	/**
	 * Remove contact from segment.
	 *
	 * @param  mixed $list_id
	 * @param  mixed $email
	 * @param  mixed $action_data
	 * @return array
	 */
	public function remove_contact_from_list( $list_id, $email, $action_data ) {

		if ( empty( $email ) ) {
			throw new Exception( esc_html_x( 'Email is missing', 'HubSpot', 'uncanny-automator' ) );
		}

		if ( empty( $list_id ) ) {
			throw new Exception( esc_html_x( 'Segment is missing', 'HubSpot', 'uncanny-automator' ) );
		}

		$params = array(
			'action' => 'remove_contact_from_list',
			'email'  => $email,
			'list'   => $list_id,
		);

		return $this->api_request( $params, $action_data );
	}
}
