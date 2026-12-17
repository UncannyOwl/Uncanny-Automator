<?php
namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;
use Exception;

/**
 * Class Google_Calendar_Api_Caller
 *
 * Each call goes where Google_Calendar_Route says (core's App_V3_Route_Caller):
 * `/v3/google-calendar/<route>` on the site's platform connection, or
 * `/v2/google-calendar` with the site's `/v2` grant while its take-over has
 * not landed or the off-switch sends it back. The route is decided once per
 * call, and the body follows it: on `/v2` the body goes as the caller built
 * it; on `/v3` the action becomes the route (`user_info` is
 * `get-account-info`) and "Add an event"'s flags and minutes go as the
 * booleans and integers the route takes. On `/v3` the shared caller tells
 * every refusal (Platform_Failure_Message); Calendar's own error check is
 * `/v2` only.
 *
 * @property Google_Calendar_Helpers $helpers
 */
class Google_Calendar_Api_Caller extends App_V3_Route_Caller {

	/** Where the calls go with the site's `/v2` grant. */
	const V2_ENDPOINT = 'v2/google-calendar';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/google-calendar';

	/** Each `/v2` action's `/v3` route, in the snake case the request builder turns into the path. */
	const V3_ACTIONS = array(
		'user_info'       => 'get_account_info',
		'list_calendars'  => 'list_calendars',
		'list_events'     => 'list_events',
		'create_event'    => 'create_event',
		'add_attendee'    => 'add_attendee',
		'remove_attendee' => 'remove_attendee',
	);

	/** "Add an event"'s checkboxes, which `/v3` takes as booleans. */
	const EVENT_FLAGS = array( 'notification_email', 'notification_popup', 'guests_can_modify', 'guests_can_invite_others', 'guests_can_see_other_guests' );

	/** "Add an event"'s reminder minutes, which `/v3` takes as integers. */
	const EVENT_MINUTES = array( 'notification_time_email', 'notification_time_popup' );

	/** "Add an event"'s text fields, which `/v3` takes as strings. */
	const EVENT_TEXT = array( 'calendar_id', 'summary', 'location', 'description', 'start_date', 'start_time', 'end_date', 'end_time', 'attendees', 'timezone', 'date_format', 'time_format', 'visibility', 'transparency' );

	/**
	 * Set properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Override the default 'credentials' request key until migration to vault.
		$this->set_credential_request_key( 'access_token' );
	}

	/**
	 * Prepare request credentials - Override to send full credentials as JSON string
	 *
	 * @param array $credentials The credentials to prepare.
	 * @param array $args        Additional arguments.
	 *
	 * @return string The prepared credentials as JSON string.
	 */
	public function prepare_request_credentials( $credentials, $args = array() ) {
		// Google Calendar API expects the full credentials object as JSON-encoded string
		return wp_json_encode( $credentials );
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
		return Google_Calendar_Helpers::class;
	}

	/**
	 * Check a `/v2` answer for errors.
	 *
	 * @param array $response The response.
	 * @param array $args     The arguments.
	 *
	 * @return void
	 * @throws Exception If an error occurs
	 */
	protected function check_for_v2_errors( $response, $args ) {

		if ( ! in_array( $response['statusCode'], array( 200, 201 ), true ) ) {
			$this->throw_platform_description( $response );
			throw new Exception( esc_html( wp_json_encode( $response ) ), absint( $response['statusCode'] ) );
		}
	}

	/**
	 * Request the resource owner: on `/v3` the account as the platform keeps
	 * it, with nothing to check; on `/v2` Google's, once the grant holds a scope.
	 *
	 * @return void|mixed[]
	 * @throws Exception When the account can't be read.
	 */
	public function request_resource_owner() {

		if ( $this->on_v3() ) {
			return $this->request_on( true, 'user_info' );
		}

		$credentials = $this->helpers->get_credentials();

		if ( empty( $credentials['scope'] ) ) {
			throw new Exception( 'Invalid credentials', 400 );
		}

		return $this->request_on( false, 'user_info' );
	}

	/**
	 * The body as the `/v3` route takes it: the action as its route, and "Add
	 * an event"'s fields typed. Every value `/v2` reads the same way: a flag
	 * by `FILTER_VALIDATE_BOOLEAN`, minutes by `(int)`.
	 *
	 * @param mixed $body The body, or the single action string.
	 *
	 * @return array
	 */
	protected function v3_body( $body ) {
		$body   = is_array( $body ) ? $body : array( 'action' => (string) $body );
		$action = (string) ( $body['action'] ?? '' );

		$body['action'] = self::V3_ACTIONS[ $action ] ?? $action;

		if ( 'create_event' !== $action ) {
			return $body;
		}

		foreach ( self::EVENT_FLAGS as $flag ) {
			if ( array_key_exists( $flag, $body ) ) {
				$body[ $flag ] = filter_var( $body[ $flag ], FILTER_VALIDATE_BOOLEAN );
			}
		}

		foreach ( self::EVENT_MINUTES as $minutes ) {
			if ( array_key_exists( $minutes, $body ) ) {
				$body[ $minutes ] = (int) $body[ $minutes ];
			}
		}

		foreach ( self::EVENT_TEXT as $text ) {
			if ( array_key_exists( $text, $body ) && is_scalar( $body[ $text ] ) ) {
				$body[ $text ] = (string) $body[ $text ];
			}
		}

		return $body;
	}
}
