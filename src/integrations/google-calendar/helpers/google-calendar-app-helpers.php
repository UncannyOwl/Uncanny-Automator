<?php
namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\App_Integrations\App_Local_Token;
use Uncanny_Automator\App_Integrations\App_V3_Route;
use Uncanny_Automator\App_Integrations\App_V3_Route_Helpers;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\Recipe\App_Trigger;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * Class Google_Calendar_Helpers
 *
 * @property Google_Calendar_Api_Caller $api
 *
 * @method Google_Calendar_Route route()
 */
class Google_Calendar_Helpers extends App_Helpers {

	use App_V3_Route_Helpers;

	/**
	 * "Account info" transient key.
	 *
	 * @var string
	 */
	const RESOURCE_OWNER_KEY = 'automator_google_calendar_user_info';

	/**
	 * What the saved account was read through: `v2`, or `v3:` and the connection's id.
	 *
	 * @since 8.3.0
	 */
	const ACCOUNT_READ_THROUGH = 'automator_google_calendar_account_read_through';

	/** @since 8.3.0 */
	const THROUGH_V2 = 'v2';

	/**
	 * "Calendar list" transient key.
	 *
	 * @var string
	 */
	const CALENDARS_KEY = 'automator_google_calendar_calendar_list';

	/**
	 * The transient the account's calendars are kept in: every trip empties it
	 * (the connection changed, a Google Calendar event was delivered, a call
	 * was refused for the account).
	 *
	 * @since 8.3.0
	 *
	 * @return array<int, string>
	 */
	public function get_picker_cache_transients() {
		return array( self::CALENDARS_KEY );
	}

	/**
	 * Which Google Calendar connection the site holds, and where its calls go.
	 *
	 * @since 8.3.0
	 *
	 * @return App_V3_Route
	 */
	protected function new_route(): App_V3_Route {
		return new Google_Calendar_Route();
	}

	/**
	 * The `/v2` grant, as the gate that deletes it once Calendar is proven on
	 * `/v3` sees it.
	 *
	 * @since 8.3.0
	 *
	 * @return App_Local_Token
	 */
	protected function new_local_token(): App_Local_Token {
		return new Google_Calendar_Local_Token( $this, $this->api );
	}

	/////////////////////////////////////////////////////////////
	// Abstract overrides.
	/////////////////////////////////////////////////////////////

	/**
	 * Method get_user_info - Override to use transients like Google Contacts pattern
	 *
	 * On `/v3` the account is the platform's: a taken-over one holds its
	 * address alone until its owner signs in again. A read that fails there
	 * throws the shared caller's sentence and clears nothing, because the
	 * connection's state is the platform's and connection sync's to keep.
	 *
	 * @return array The user info.
	 * @throws Exception When the account can't be read.
	 */
	public function get_account_info() {

		$user_info = array(
			'avatar_uri' => '',
			'name'       => '',
			'email'      => '',
		);

		$saved_user_info = get_transient( self::RESOURCE_OWNER_KEY );

		if ( false !== $saved_user_info && ! empty( $saved_user_info['email'] ) && $this->is_saved_account_current() ) {
			return $saved_user_info;
		}

		if ( $this->route()->uses_v3() ) {
			return $this->read_platform_account();
		}

		return $this->read_google_account();
	}

	/**
	 * The account a sign-in just gave, read through that sign-in's own `/v2`
	 * grant, whatever the `/v3` row says (seen live, 2026-11-21: after a revoke,
	 * the revoked row sent the sign-in's account check to `/v3`, which refused it
	 * on the site, and the take-over that needs this account never started).
	 * Cached as get_account_info() caches it.
	 *
	 * @since 8.3.0
	 *
	 * @return array The user info.
	 * @throws Exception When Google can't give the account.
	 */
	public function read_signed_in_account() {
		$this->delete_account_info();

		$account = $this->api->on_route(
			false,
			function () {
				return $this->read_google_account();
			}
		);

		// Read through the sign-in's own `/v2` grant, whatever the route says.
		automator_update_option( self::ACCOUNT_READ_THROUGH, self::THROUGH_V2 );

		return $account;
	}

	/**
	 * The account as Google gives it on `/v2`, cached; a read Google refuses
	 * clears the sign-in.
	 *
	 * @return array The user info.
	 * @throws Exception When Google can't give the account.
	 */
	private function read_google_account() {

		$user_info = array(
			'avatar_uri' => '',
			'name'       => '',
			'email'      => '',
		);

		try {
			$user = $this->api->request_resource_owner();

			if ( empty( $user['data'] ) ) {
				throw new Exception( 'No user info found', 404 );
			}

			$user_info = array(
				'name'       => $user['data']['name'] ?? '',
				'avatar_uri' => $user['data']['picture'] ?? '',
				'email'      => $user['data']['email'] ?? '',
			);

			$this->store_account_info( $user_info );

			return $user_info;

		} catch ( Exception $e ) {
			// Clear the connection; the shared caller's sentence says why.
			$this->clear_connection();

			throw new Exception( esc_html( $e->getMessage() ), absint( $e->getCode() ) );
		}
	}

	/**
	 * The account as `/v3` gives it, cached as the `/v2` one is.
	 *
	 * @return array{name: string, avatar_uri: string, email: string}
	 * @throws Exception When the platform can't give it.
	 */
	private function read_platform_account() {
		$user = $this->api->request_resource_owner();
		$data = is_array( $user['data'] ?? null ) ? $user['data'] : array();

		$user_info = array(
			'name'       => is_string( $data['name'] ?? null ) ? $data['name'] : '',
			'avatar_uri' => is_string( $data['picture'] ?? null ) ? $data['picture'] : '',
			'email'      => is_string( $data['email'] ?? null ) ? $data['email'] : '',
		);

		$this->store_account_info( $user_info );

		return $user_info;
	}

	/**
	 * Store account info - Override to use transients like Google Contacts pattern
	 *
	 * @param array $user_info The user info.
	 *
	 * @return void
	 */
	public function store_account_info( $user_info ) {
		set_transient( self::RESOURCE_OWNER_KEY, $user_info, DAY_IN_SECONDS );
		automator_update_option( self::ACCOUNT_READ_THROUGH, $this->account_read_through() );

		$address = is_array( $user_info ) && is_string( $user_info['email'] ?? null ) ? strtolower( trim( $user_info['email'] ) ) : '';
		if ( '' !== $address ) {
			automator_update_option( 'automator_google_calendar_account_address', $address );
		}
	}

	/**
	 * What Calendar's calls go through now: the `/v2` grant, or the `/v3` connection, by its id. The saved account
	 * is the account of what it was read through, and of nothing else.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	private function account_read_through() {
		$route = $this->route();
		if ( ! $route->uses_v3() ) {
			return self::THROUGH_V2;
		}
		$connection = $route->connection();

		return 'v3:' . ( null === $connection ? '' : $connection->connection_id() );
	}

	/**
	 * Whether the saved account was read through what Calendar's calls go through now. Once another connection
	 * carries them (an account revoked, then a sign-in as another), the saved address is the earlier account's: no
	 * recipe that saved it is matched to the new account's `primary` calendar. An account saved without it (no
	 * release saved one) is read as it is.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	private function is_saved_account_current() {
		$read_through = automator_get_option( self::ACCOUNT_READ_THROUGH, null );

		return ! is_string( $read_through ) || $read_through === $this->account_read_through();
	}

	/**
	 * Delete account info - Override to use transients like Google Contacts pattern.
	 *
	 * @return void
	 */
	public function delete_account_info() {
		delete_transient( self::RESOURCE_OWNER_KEY );
		automator_delete_option( 'automator_google_calendar_account_address' );
		automator_delete_option( self::ACCOUNT_READ_THROUGH );
		delete_transient( self::CALENDARS_KEY );
	}

	/**
	 * The connected account's address, lowercase, as the site last read the
	 * account, '' when it never has, or read it through another connection than
	 * the one Calendar's calls go through now. Read from what the site saved,
	 * never from Google: the `/v2` account read clears the connection when it
	 * fails, and this runs on cron and for every delivered event.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function own_calendar_address() {
		if ( ! $this->is_saved_account_current() ) {
			return '';
		}

		$saved   = get_transient( self::RESOURCE_OWNER_KEY );
		$address = is_array( $saved ) && is_string( $saved['email'] ?? null ) ? $saved['email'] : '';
		if ( '' === $address ) {
			$address = (string) automator_get_option( 'automator_google_calendar_account_address', '' );
		}

		return strtolower( trim( $address ) );
	}

	/**
	 * A calendar's id as the platform knows it: the connected account's own
	 * calendar is `primary`, never its address, so one calendar is never two
	 * sources and a target's key holds no address (the platform's Calendar
	 * contract). Every other calendar keeps its id.
	 *
	 * @since 8.3.0
	 *
	 * @param string $calendar_id The id as the builder saved it or an event names it.
	 * @param string|null $own    The account's address, lowercase; null reads it.
	 *
	 * @return string
	 */
	public function platform_calendar_id( $calendar_id, $own = null ) {
		$calendar_id = (string) $calendar_id;
		if ( 'primary' === $calendar_id || false === strpos( $calendar_id, '@' ) ) {
			return $calendar_id;
		}
		$own = null === $own ? $this->own_calendar_address() : $own;

		return '' !== $own && strtolower( $calendar_id ) === $own ? 'primary' : $calendar_id;
	}

	/**
	 * Keep the `/v2` sign-in for the actions, and owe its take-over for the
	 * triggers ({@see Google_Calendar_Account_Adoption}).
	 *
	 * @since 8.3.0
	 *
	 * @param array $credentials The credentials.
	 *
	 * @return bool
	 */
	public function store_credentials( $credentials ) {
		$result = parent::store_credentials( $credentials );
		( new Google_Calendar_Account_Adoption() )->request();
		return $result;
	}

	/**
	 * Fence the take-over before a disconnect or a refused sign-in removes
	 * the grant it would hand over.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function delete_credentials() {
		( new Google_Calendar_Account_Adoption() )->before_credentials_removed();
		return parent::delete_credentials();
	}

	/////////////////////////////////////////////////////////////
	// Data methods.
	/////////////////////////////////////////////////////////////

	/**
	 * The connected account's calendars: the list cached for that account in
	 * the last five minutes, else Google's, which is cached. A list cached for
	 * another account is read again.
	 *
	 * @param bool $refresh Whether to refresh the options.
	 *
	 * @return array The calendar options.
	 * @throws Exception If no calendars are found.
	 */
	public function get_calendars( $refresh = false ) {

		$own      = $this->own_calendar_address();
		$response = $refresh ? array() : get_transient( self::CALENDARS_KEY );
		$data     = is_array( $response ) && ( $response['account'] ?? null ) === $own ? ( $response['data'] ?? array() ) : array();

		if ( ! empty( $data ) ) {
			return $data;
		}

		$response = $this->api->api_request( 'list_calendars' );
		$data     = $response['data'] ?? array();

		if ( empty( $data ) || ! is_array( $data ) ) {
			throw new Exception( 'No calendars found', 404 );
		}

		$response['account'] = $own;
		set_transient( self::CALENDARS_KEY, $response, 5 * MINUTE_IN_SECONDS );

		return $data;
	}

	/**
	 * Method ajax_get_calendar_options.
	 *
	 * A wp_ajax callback method.
	 *
	 * @return void.
	 */
	public function ajax_get_calendar_options() {
		Automator()->utilities->ajax_auth_check();

		try {
			$calendars = $this->get_calendars( $this->is_ajax_refresh() );
			wp_send_json(
				array(
					'success' => true,
					'options' => $this->parse_response( $calendars ),
				)
			);

		} catch ( Exception $e ) {
			wp_send_json(
				array(
					'success' => false,
					'error'   => esc_html( $e->getMessage() ),
				)
			);
		}
	}

	/**
	 * Get events data.
	 *
	 * @param string $calendar_id The calendar ID.
	 *
	 * @return array The event options.
	 * @throws Exception If no events are found.
	 */
	public function get_event_options( $calendar_id ) {

		if ( empty( $calendar_id ) ) {
			throw new Exception(
				esc_html_x( 'Please select a calendar.', 'Google Calendar', 'uncanny-automator' )
			);
		}

		$response = $this->api->api_request(
			array(
				'action'      => 'list_events',
				'calendar_id' => $calendar_id,
				'timezone'    => Automator()->get_timezone_string(),
			)
		);

		$events = $response['data'] ?? array();

		if ( empty( $events ) || ! is_array( $events ) ) {
			throw new Exception( 'No events found', 404 );
		}

		$options = array();

		foreach ( $events as $event ) {

			if ( empty( $event['summary'] ) ) {
				continue;
			}

			// Date start can either be from [date_start] or from [datetime_start].
			// Google API returns date_start if its wholeday event. Otherwise, datetime_start.
			$date_start = $event['datetime_start'] ?? '';
			$type       = 'datetime';

			if ( empty( $date_start ) ) {
				// Try the [date_start]. The [date_start] AND the [datetime_start] cannot be both nulled at the same time.
				$date_start = $event['date_start'] ?? '';
				$type       = 'date';
			}

			$date        = new \DateTime( $date_start, new \DateTimeZone( Automator()->get_timezone_string() ) );
			$date_string = $date->format( 'F j, Y' );

			if ( 'datetime' === $type ) {
				$date_string = $date->format( 'F j, Y g:i A' );
			}

			$options[] = array(
				'text'  => sprintf( '%1$s (%2$s)', $event['summary'], $date_string ),
				'value' => $event['id'],
			);
		}

		return $options;
	}

	/**
	 * Ajax get event options for a calendar.
	 *
	 * @return void.
	 */
	public function ajax_get_event_options() {
		Automator()->utilities->ajax_auth_check();

		// Get values array.
		$values = automator_filter_has_var( 'values', INPUT_POST )
			? automator_filter_input_array( 'values', INPUT_POST )
			: array();

		// Get the calendar ID by replacing _event_id with _calendar_id from the field_id.
		$field_id     = automator_filter_input( 'field_id', INPUT_POST );
		$calendar_key = str_replace( '_event_id', '_calendar_id', $field_id );
		$calendar_id  = $values[ $calendar_key ] ?? '';

		try {
			$events = $this->get_event_options( $calendar_id );
			wp_send_json(
				array(
					'success' => true,
					'options' => $events,
				)
			);
		} catch ( Exception $e ) {
			wp_send_json(
				array(
					'success' => false,
					'error'   => esc_html( $e->getMessage() ),
				)
			);
		}
	}

	/////////////////////////////////////////////////////////////
	// Helper methods.
	/////////////////////////////////////////////////////////////

	/**
	 * Method parse_response.
	 *
	 * @param mixed $response The response from API Call.
	 *
	 * @return array The parsed response.
	 */
	public function parse_response( $response ) {
		return array_map(
			function ( $response ) {
				return array(
					'text'  => $response['summary'],
					'value' => $response['id'],
				);
			},
			$response
		);
	}

	/**
	 * Clears the connection data.
	 *
	 * @return true
	 */
	public function clear_connection() {
		$this->delete_credentials();
		$this->delete_account_info();
		return true;
	}

	/////////////////////////////////////////////////////////////
	// Common recipe config methods.
	/////////////////////////////////////////////////////////////

	/**
	 * Method get_calendar_config.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array The calendar config.
	 */
	public function get_calendar_config( $option_code ) {
		return array(
			'option_code'           => $option_code,
			'label'                 => esc_attr_x( 'Calendar', 'Google Calendar', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'supports_custom_value' => true,
			'options'               => array(),
			'options_show_id'       => false,
			'ajax'                  => array(
				'event'    => 'on_load',
				'endpoint' => 'automator_google_calendar_get_calendar_options',
			),
		);
	}

	/**
	 * Method get_event_config.
	 *
	 * @param string $option_code The option code.
	 * @param string $listen_field_code The listen field code.
	 *
	 * @return array The event config.
	 */
	public function get_event_config( $option_code, $listen_field_code ) {
		return array(
			'option_code'           => $option_code,
			'label'                 => esc_attr_x( 'Event', 'Google Calendar', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'supports_custom_value' => true,
			'options_show_id'       => false,
			'ajax'                  => array(
				'event'         => 'parent_fields_change',
				'endpoint'      => 'automator_google_calendar_get_event_options',
				'listen_fields' => array( $listen_field_code ),
			),
		);
	}

	/**
	 * Method get_attendee_email_config.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array The attendee email config.
	 */
	public function get_attendee_email_config( $option_code ) {
		return array(
			'option_code'           => $option_code,
			'label'                 => esc_attr_x( 'Attendee email', 'Google Calendar', 'uncanny-automator' ),
			'input_type'            => 'email',
			'required'              => true,
			'supports_custom_value' => true,
		);
	}

	/////////////////////////////////////////////////////////////
	// Triggers.
	/////////////////////////////////////////////////////////////

	/**
	 * Whether the Calendar triggers run: the platform takes
	 * configured Calendar targets (a trigger intent version above 0), and the
	 * site turned on Enable triggers on the Google Calendar settings page. The
	 * switch is stored as 'on'/'off' as well as booleans, as App_Webhooks stores it.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return 0 < ( new Capability_Discovery() )->trigger_intent_version( 'google_calendar' )
			&& filter_var( automator_get_option( 'automator_google_calendar_triggers_enabled', false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The Calendar field of the Calendar triggers: "Primary calendar" first,
	 * then the account's other calendars (the lead, G34). No "Any calendar",
	 * since the platform watches one calendar a target, and no custom value.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function calendar_trigger_field() {
		return array(
			'option_code'           => 'CALENDAR',
			'label'                 => esc_html_x( 'Calendar', 'Google Calendar', 'uncanny-automator' ),
			'description'           => esc_html_x( "Changes made before a calendar is watched don't run this recipe.", 'Google Calendar', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_load_config( 'calendars_strict' ),
		);
	}

	/**
	 * The calendars a trigger may watch: "Primary calendar" (`primary`, the
	 * connected account's own) first, then the account's other calendars. The
	 * list Google gives holds the account's own calendar under the account's
	 * address, which the platform refuses as a target, so that entry is left
	 * out. A calendar the trigger being edited saved, and the list no longer
	 * holds, stays offered under its saved name.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_calendars_strict( $request ): array {
		try {
			$address = strtolower( $this->account_address() );
			$options = array(
				array(
					'text'  => esc_html_x( 'Primary calendar', 'Google Calendar', 'uncanny-automator' ),
					'value' => 'primary',
				),
			);
			$listed  = array( 'primary' );

			foreach ( $this->get_calendars() as $calendar ) {
				$id = is_string( $calendar['id'] ?? null ) ? $calendar['id'] : '';
				if ( '' === $id || strtolower( $id ) === $address || in_array( $id, $listed, true ) ) {
					continue;
				}
				$listed[]  = $id;
				$name      = is_string( $calendar['summary'] ?? null ) ? $calendar['summary'] : '';
				$options[] = array(
					'text'  => '' !== $name ? $name : $id,
					'value' => $id,
				);
			}

			$saved = $this->saved_calendar_option( $request, $listed );
			if ( null !== $saved ) {
				$options[] = $saved;
			}

			return $this->remote_data_success( $options );

		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The calendar the item being edited saved, when the list doesn't hold it,
	 * under the name the builder saved or else its id.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request|null $request The remote-data request.
	 * @param string[]                                                                       $listed  The ids already offered.
	 *
	 * @return array{text: string, value: string}|null
	 */
	private function saved_calendar_option( $request, array $listed ) {
		$item = null !== $request ? $request->get_item_id() : 0;
		if ( 0 === $item ) {
			return null;
		}

		$id = (string) get_post_meta( $item, 'CALENDAR', true );
		if ( '' === $id || in_array( $id, $listed, true ) ) {
			return null;
		}

		$name = sanitize_text_field( (string) get_post_meta( $item, 'CALENDAR_readable', true ) );

		return array(
			'text'  => '' !== $name ? $name : $id,
			'value' => $id,
		);
	}

	/**
	 * The connected account's address: as the settings page cached it, or
	 * read from Google and cached. Unlike get_account_info(), a failed read
	 * never clears the connection: a recipe field must not disconnect it.
	 *
	 * @return string
	 * @throws Exception When the account can't be read.
	 */
	private function account_address() {
		$cached = get_transient( self::RESOURCE_OWNER_KEY );
		if ( is_array( $cached ) && is_string( $cached['email'] ?? null ) && '' !== $cached['email'] && $this->is_saved_account_current() ) {
			return $cached['email'];
		}

		$owner = $this->api->request_resource_owner();
		$email = is_string( $owner['data']['email'] ?? null ) ? $owner['data']['email'] : '';
		if ( '' === $email ) {
			throw new Exception( esc_html_x( "Automator couldn't read the connected Google account. Reload the page, or sign in to Google Calendar again.", 'Google Calendar', 'uncanny-automator' ) );
		}

		$this->store_account_info(
			array(
				'name'       => $owner['data']['name'] ?? '',
				'avatar_uri' => $owner['data']['picture'] ?? '',
				'email'      => $email,
			)
		);

		return $email;
	}

	/**
	 * Whether an event is on the calendar a trigger's Calendar field names:
	 * the event's `calendar_id`, as the target saved it, byte for byte. A
	 * field left empty matches nothing: there is no "Any calendar".
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger The trigger, with its meta.
	 * @param mixed $event   The event the fanout passed.
	 *
	 * @return bool
	 */
	public function event_in_calendar( $trigger, $event ) {
		$meta   = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$wanted = $meta['CALENDAR'] ?? null;

		if ( ! is_array( $event ) || ! is_string( $wanted ) || '' === $wanted || ! is_string( $event['calendar_id'] ?? null ) ) {
			return false;
		}

		// The platform names the account's own calendar `primary`; the builder may have saved its address.
		return $event['calendar_id'] === $wanted || $this->platform_calendar_id( $event['calendar_id'] ) === $this->platform_calendar_id( $wanted );
	}

	/**
	 * The trigger intent: its connection is the one the Calendar triggers watch. Every account names its own
	 * calendar `primary`, so an event another account's connection delivered would otherwise match
	 * ({@see App_Helpers::delivered_on_trigger_connection()}).
	 *
	 * @since 8.3.0
	 *
	 * @return Google_Calendar_Trigger_Intent
	 */
	protected function new_trigger_intent() {
		return new Google_Calendar_Trigger_Intent();
	}

	/**
	 * The key that makes a Calendar trigger run's credit charge count once:
	 * the platform's event id, which a redelivery repeats, then the recipe and
	 * the trigger. Null, so the charge goes without a key, when one of them is
	 * missing. The id is opaque, 64 lowercase hex characters; only its form is
	 * checked.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $event_id   The event id the fanout passed.
	 * @param mixed $recipe_id  The recipe.
	 * @param mixed $trigger_id The trigger.
	 *
	 * @return string|null
	 */
	public function event_charge_key( $event_id, $recipe_id, $trigger_id ) {
		return App_Trigger::platform_event_charge_key( $event_id, $recipe_id, $trigger_id );
	}

	/**
	 * An event's start or end in the site's date and time format, at the
	 * event's own offset, so it reads as Google Calendar shows the event; an
	 * all-day event's as a date. '' when there is none, and the value as it is
	 * when it can't be read as a time.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $value   The start or end, as Google wrote it.
	 * @param bool  $all_day Whether the event is all day.
	 *
	 * @return string
	 */
	public function event_time_text( $value, $all_day = false ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return '';
		}

		$utc = new DateTimeZone( 'UTC' );
		try {
			if ( $all_day || 1 === preg_match( '/\A\d{4}-\d{2}-\d{2}\z/', $value ) ) {
				return (string) wp_date( get_option( 'date_format' ), ( new DateTimeImmutable( $value, $utc ) )->getTimestamp(), $utc );
			}
			$time = new DateTimeImmutable( $value );
		} catch ( Exception $e ) {
			return $value;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time->getTimestamp(), $time->getTimezone() );
	}

	/**
	 * A time Google gives (RFC 3339), in the site's date and time format and
	 * time zone; '' when there is none, and the value as it is when it can't
	 * be read as a time.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $value The time.
	 *
	 * @return string
	 */
	public function date_time_text( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );
		if ( false === $timestamp ) {
			return $value;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/////////////////////////////////////////////////////////////
	// Common recipe parsing methods.
	/////////////////////////////////////////////////////////////

	/**
	 * Get calendar ID from parsed data.
	 *
	 * @param array $parsed The parsed data.
	 * @param string $option_code The option code.
	 *
	 * @return string The calendar ID.
	 * @throws Exception If the calendar ID is not found.
	 */
	public function get_calendar_from_parsed( $parsed, $option_code ) {
		$calendar_id = sanitize_text_field( $parsed[ $option_code ] ?? '' );
		if ( empty( $calendar_id ) ) {
			throw new Exception( esc_html_x( 'Invalid calendar ID', 'Google Calendar', 'uncanny-automator' ) );
		}
		return $calendar_id;
	}

	/**
	 * Get event ID from parsed data.
	 *
	 * @param array $parsed The parsed data.
	 * @param string $option_code The option code.
	 *
	 * @return string The event ID.
	 * @throws Exception If the event ID is not found.
	 */
	public function get_event_from_parsed( $parsed, $option_code ) {
		$event_id = sanitize_text_field( $parsed[ $option_code ] ?? '' );
		if ( empty( $event_id ) ) {
			throw new Exception( esc_html_x( 'Invalid event ID', 'Google Calendar', 'uncanny-automator' ) );
		}
		return $event_id;
	}

	/**
	 * Get attendee email from parsed data.
	 *
	 * @param array $parsed The parsed data.
	 * @param string $option_code The option code.
	 *
	 * @return string The attendee email.
	 * @throws Exception If the attendee email is not found.
	 */
	public function get_attendee_email_from_parsed( $parsed, $option_code ) {
		$email = sanitize_text_field( $parsed[ $option_code ] ?? '' );
		if ( empty( $email ) || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			throw new Exception( esc_html_x( 'Invalid attendee email', 'Google Calendar', 'uncanny-automator' ) );
		}
		return $email;
	}
}
