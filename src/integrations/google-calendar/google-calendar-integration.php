<?php
namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App_Integrations\App_Integration;

/**
 * Class Google_Calendar_Integration
 *
 * @package Uncanny_Automator
 */
class Google_Calendar_Integration extends App_Integration {

	/**
	 * Define configuration.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'GOOGLE_CALENDAR',
			'name'          => 'Google Calendar',
			'api_endpoint'  => 'v2/google-calendar',
			'settings_id'   => 'google-calendar',
			'platform_slug' => 'google_calendar',
		);
	}

	/**
	 * Setup the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$config = self::get_config();

		// Create helpers with config
		$this->helpers = new Google_Calendar_Helpers( $config );

		// Set icon URL.
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/google-calendar-icon.svg' );

		// Setup app integration with same config.
		$this->setup_app_integration( $config );

		$this->set_developer_name( 'Google' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration.
	 *
	 * @return void
	 */
	protected function load() {
		// Settings page.
		new Google_Calendar_Settings( $this->dependencies, $this->get_settings_config() );

		// Actions.
		new GCALENDAR_ADDEVENT( $this->dependencies );
		new GCALENDAR_ADDATTENDEE( $this->dependencies );
		new GCALENDAR_REMOVEATTENDEE( $this->dependencies );

		// Triggers.
		new Google_Calendar_Event_Created( $this->dependencies );
		new Google_Calendar_Event_Updated( $this->dependencies );
		new Google_Calendar_Event_Cancelled( $this->dependencies );
		new Google_Calendar_Guest_Replied( $this->dependencies );
	}

	/**
	 * Register hooks: the actions' recipe UI endpoints; the take-over of the
	 * site's `/v2` sign-in for the triggers; the triggers' turn of each event
	 * the platform delivers into its trigger's hook; the list of watched
	 * calendars kept equal to the live triggers; and the deletion of a
	 * taken-over site's `/v2` grant once its calls are proven on `/v3`.
	 *
	 * @return void
	 */
	protected function register_hooks() {
		// Recipe UI endpoints.
		add_action( 'wp_ajax_automator_google_calendar_get_calendar_options', array( $this->helpers, 'ajax_get_calendar_options' ) );
		add_action( 'wp_ajax_automator_google_calendar_get_event_options', array( $this->helpers, 'ajax_get_event_options' ) );

		// Takes the existing Calendar sign-in over for the triggers, so it never signs in again.
		( new Google_Calendar_Account_Adoption() )->register();

		// Turns each Calendar event the platform delivers into its trigger's hook.
		( new Google_Calendar_Event_Fanout() )->register();

		// Keeps the platform's list of watched calendars equal to the live triggers.
		( new Google_Calendar_Trigger_Intent() )->register();

		// Deletes the local /v2 grant once Calendar is proven on /v3.
		$this->helpers->local_token_retirement()->register();
	}

	/**
	 * Check if the app is connected: by the `/v2` sign-in, as before; once
	 * the gate deleted it, by the site's own `google_calendar` connection.
	 *
	 * @return bool
	 */
	protected function is_app_connected() {
		$route = $this->helpers->route();
		if ( ! $route->has_local_token() ) {
			return null !== $route->connection();
		}

		$credentials = $this->helpers->get_credentials();
		if ( ! is_array( $credentials ) || ! isset( $credentials['access_token'] ) ) {
			return false;
		}

		return true;
	}
}
