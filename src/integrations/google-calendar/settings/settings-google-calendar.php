<?php
namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\Google_Sign_In_Buttons;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;
use Uncanny_Automator\Settings\V3_OAuth_Start_Refused;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\Settings\App_Trigger_Settings;
use Uncanny_Automator\Settings\Google_Resource_Table;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Exception;

/**
 * @package Uncanny_Automator\Integrations\Google Calendar
 *
 * @since 5.0
 *
 * @property Google_Calendar_Helpers $helpers
 * @property Google_Calendar_Api_Caller $api
 */
class Google_Calendar_Settings extends App_Integration_Settings {

	// Alerts and the connect button come from the older OAuth trait; each sign-in method is the one of the sign-in
	// the request started: the platform's own Google Calendar sign-in, or the `/v2` one.
	use OAuth_App_Integration, OAuth_App_Integration_V3 {
		OAuth_App_Integration_V3::handle_oauth_init insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::process_oauth_authentication insteadof OAuth_App_Integration;
		OAuth_App_Integration::validate_vault_signature insteadof OAuth_App_Integration_V3;
		OAuth_App_Integration::handle_oauth_init as private legacy_oauth_init;
		OAuth_App_Integration::process_oauth_authentication as private legacy_oauth_authentication;
		OAuth_App_Integration_V3::handle_oauth_init as private platform_oauth_init;
		OAuth_App_Integration_V3::process_oauth_authentication as private platform_oauth_authentication;
	}
	use Google_Sign_In_Buttons;
	use App_Trigger_Settings;
	use Google_Resource_Table;

	/**
	 * The triggers' intent; built on first use, set by tests.
	 *
	 * @var Google_Calendar_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * The take-over of the site's `/v2` sign-in; built on first use, set by tests.
	 *
	 * @var Google_Calendar_Account_Adoption|null
	 */
	private $account_adoption = null;

	/**
	 * The connection Calendar's calls carried when this request's Reconnect or Disconnect started, and whether they
	 * went to `/v3` then: what the disconnect ends, whatever the take-over's cancellation changed meanwhile. Null until
	 * {@see pin_v3_connection()} runs.
	 *
	 * @var array{connection_id: string, v3: bool}|null
	 */
	private $pinned_v3_connection = null;

	/**
	 * Returns each watched calendar, by client_target_key, as
	 * Google_Calendar_Trigger_Targets::collect_calendars() does; set by tests.
	 *
	 * @var callable|null
	 */
	private $calendars = null;

	/**
	 * Set properties.
	 *
	 * While the default `/v3` connection is revoked (Google no longer accepts
	 * its account), the page is drawn disconnected, even while the site still
	 * holds its `/v2` sign-in: it says the app needs reconnecting and offers
	 * "Sign in with Google", whose sign-in replaces the old one. The app
	 * itself stays connected, so its actions still reach `/v3` and say to
	 * reconnect; nothing is cleared, and no account is read.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->show_connect_arrow = true;

		if ( $this->is_connected && $this->helpers->route()->is_revoked() ) {
			$this->set_is_connected( false );
			$this->set_status( '' );
			return;
		}

		// Early connection validation - only on settings page
		if ( $this->is_current_page_settings() && $this->is_connected ) {
			$this->validate_user_transient_status();
		}
	}

	/**
	 * Validate if the user is still connected by checking account info
	 * If not connected, disconnect the account and update connection status
	 *
	 * On `/v3` the connection is the platform's, and connection sync keeps its
	 * state: an account the platform can't give now clears nothing here, and
	 * the page says why in the shared caller's words.
	 *
	 * @return void
	 */
	private function validate_user_transient_status() {
		$v3 = $this->helpers->route()->uses_v3();

		try {
			// Try to get account info to verify connection is still valid.
			$this->helpers->get_account_info();
		} catch ( Exception $e ) {
			// The read met the account's refusal and revoked the row: this load draws the sign-in page, whose notice
			// says why (seen live, 2026-11-21: the page was drawn connected beside a "couldn't read" alert).
			if ( $this->helpers->route()->is_revoked() ) {
				$this->set_is_connected( false );
				$this->set_status( '' );
				return;
			}

			if ( $v3 ) {
				$this->register_alert(
					$this->get_error_alert(
						esc_html( $e->getMessage() ),
						esc_html_x( "Automator couldn't read the connected Google account", 'Google Calendar', 'uncanny-automator' )
					)
				);
				return;
			}

			// Connection is no longer valid. The watched calendars go first,
			// while the sign-in is still on file, then the stored data. Nothing
			// is disconnected here, so nothing on the platform ends them.
			$this->trigger_intent()->turn_off();
			$this->helpers->clear_connection();

			// Update the connection status for proper templating.
			$this->set_is_connected( false );

			// Say why, in the shared caller's sentence, as on `/v3`.
			$this->register_alert(
				$this->get_error_alert(
					esc_html( $e->getMessage() ),
					esc_html_x( "Automator couldn't read the connected Google account", 'Google Calendar', 'uncanny-automator' )
				)
			);
		}
	}

	/////////////////////////////////////////////////////////////
	// Triggers.
	/////////////////////////////////////////////////////////////

	/**
	 * A save that turned the switch on reloads the page, which draws the
	 * watched calendars and says so in the framework's success alert.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function triggers_on_alert() {
		return esc_html_x( 'Google Calendar triggers are now enabled.', 'Google Calendar', 'uncanny-automator' );
	}

	/**
	 * A disconnect ends the connection Calendar's calls carried when the
	 * request started ({@see pin_v3_connection()}), and the platform ends its
	 * watched calendars in the same step: on
	 * `/v3` through Calendar's own route, `DELETE /v3/google-calendar/connection`,
	 * which also releases the Google account once no other connection holds
	 * it; on `/v2` the Calendar `/v3` row the site held, on the generic route,
	 * as before. The framework's disconnect then ends nothing more.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The current response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the platform did not disconnect the connection; nothing else has changed.
	 */
	protected function before_disconnect( $response = array(), $data = array() ) {
		$this->disconnect_v3_connection();

		return parent::before_disconnect( $response, $data );
	}

	/**
	 * End the connection Calendar's calls carried when this request started ({@see pin_v3_connection()}), and no
	 * other: on `/v3` through Calendar's own route, which also releases the Google account once no other connection
	 * holds it; on `/v2` the Calendar `/v3` row the site holds, on the generic route, as before. A connection the
	 * take-over's cancellation already ended or retired needs nothing more. Safe to run twice: once the platform
	 * confirmed, the row is gone and there is nothing to send. Calendar decides which connection ends, so the
	 * framework's own disconnect never ends one: another Google login's row may be the default by then, and Reconnect
	 * and Disconnect both reach here.
	 *
	 * @return void
	 * @throws Exception When the platform did not disconnect it.
	 */
	private function disconnect_v3_connection() {
		if ( $this->v3_disconnect_settled ) {
			return;
		}

		$pinned  = $this->pin_v3_connection();
		$row     = '' === $pinned['connection_id'] ? null : \Uncanny_Automator\App\Infrastructure\automator_connection_registry()->get_by_connection_id( $pinned['connection_id'] );
		$service = \Uncanny_Automator\App\Infrastructure\automator_disconnect_service();

		if ( null !== $row && $row->is_active() && null !== $service ) {
			$result = $pinned['v3']
				? $service->disconnect_through( $row->connection_id(), Google_Calendar_Api_Caller::V3_ENDPOINT . '/connection' )
				: $service->disconnect( $row->connection_id() );

			if ( $result->is_failure() ) {
				throw new Exception(
					sprintf(
						/* translators: 1: app name, e.g. "Google Docs"; 2: HTTP status */
						esc_html_x( '%1$s could not be disconnected (HTTP %2$d). Please try again.', 'Google account connection', 'uncanny-automator' ),
						esc_html( $this->get_name() ),
						absint( $result->http_status() )
					)
				);
			}
		}

		$this->v3_disconnect_settled = true;
	}

	/**
	 * The connection Calendar's calls carry now, kept for the rest of this request: the take-over's or the site's
	 * own connection while they go to `/v3`, else the Calendar `/v3` row the site holds (its default, unless it is a
	 * pre-lift row). Read once, before the take-over's cancellation can change which connection resolves.
	 *
	 * @return array{connection_id: string, v3: bool}
	 */
	private function pin_v3_connection() {
		if ( null !== $this->pinned_v3_connection ) {
			return $this->pinned_v3_connection;
		}

		$route = $this->helpers->route();
		if ( $route->uses_v3() ) {
			$connection = $route->connection();
			$pinned     = array(
				'connection_id' => null === $connection ? '' : $connection->connection_id(),
				'v3'            => true,
			);
		} else {
			$default = \Uncanny_Automator\App\Infrastructure\automator_connection_registry()->get_default( 'google_calendar' );
			$pinned  = array(
				'connection_id' => null === $default || $default->is_legacy() ? '' : $default->connection_id(),
				'v3'            => false,
			);
		}

		$this->pinned_v3_connection = $pinned;

		return $pinned;
	}

	/**
	 * Once the platform confirmed the disconnect, and before the sign-in is
	 * removed: fence the take-over and send its cancellation once. A
	 * cancellation the platform does not acknowledge never stops the
	 * disconnect; it stays owed.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The current response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function after_platform_disconnect( $response = array(), $data = array() ) {
		$this->account_adoption()->before_disconnect();

		return parent::after_platform_disconnect( $response, $data );
	}

	/**
	 * Reconnect as the take-over needs it; every other action as the framework
	 * does it. Reconnect disconnects before it starts a new consent, and the
	 * new consent can take the account over only once the old take-over's
	 * cancellation is acknowledged. So the cancellation runs first: when the
	 * platform cannot confirm it, Reconnect stops before anything is
	 * disconnected, and the sign-in and its actions keep working.
	 *
	 * @since 8.3.0
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param mixed            $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the action fails; the admin sees its message.
	 */
	public function process_rest_request( $request, $manager ) {
		$action = (string) $request->get_param( 'action' );

		if ( in_array( $action, array( 'reconnect', 'disconnect' ), true ) && $manager->check_rest_permissions( $request ) ) {
			// The connection to end is the one Calendar uses now, before the take-over's cancellation retires it.
			$this->pin_v3_connection();
		}

		if ( 'reconnect' === $action && $manager->check_rest_permissions( $request ) ) {
			$this->account_adoption()->before_reconnect();
			$this->account_adoption()->before_disconnect();
			$this->account_adoption()->require_cancelled();
		}

		return parent::process_rest_request( $request, $manager );
	}

	/**
	 * A new consent is explicit intent; the old take-over must already be
	 * cancelled, except while its connection is revoked, when the sign-in
	 * leaves it alone ({@see Google_Calendar_Account_Adoption::before_new_consent()}).
	 *
	 * @since 8.3.0
	 *
	 * @param array $data    The posted data.
	 * @param mixed $manager The action manager.
	 *
	 * @return array
	 * @throws \RuntimeException When the platform has not acknowledged the old cancellation yet.
	 */
	protected function handle_oauth_init( $data, $manager ) {
		$this->account_adoption()->before_new_consent();

		if ( $this->signs_in_through_platform() ) {
			try {
				return $this->platform_oauth_init( $data, $manager );
			} catch ( V3_OAuth_Start_Refused $refused ) {
				// The cached listing can be six hours old: a start the platform refused for Calendar's account mode is
				// read again, and a listing that closed since sends the owner to the `/v2` sign-in.
				if ( ! $this->listing_closed_since( $refused ) ) {
					throw $refused;
				}
			}
		}

		return $this->legacy_oauth_init( $data, $manager );
	}

	/**
	 * Whether the platform refused the start the way it refuses a sign-in for an account mode that is off (503
	 * FAILED_DEPENDENCY, before Google is reached), and the listing, read again now, no longer reads Calendar open.
	 * Any other refusal, or a listing that still reads open, keeps the refusal.
	 *
	 * @since 8.3.0
	 *
	 * @param V3_OAuth_Start_Refused $refused The refusal.
	 *
	 * @return bool
	 */
	private function listing_closed_since( V3_OAuth_Start_Refused $refused ) {
		if ( 503 !== $refused->failure()->status() || 'FAILED_DEPENDENCY' !== $refused->failure()->type() ) {
			return false;
		}

		$capabilities = new Capability_Discovery();

		return $capabilities->refresh() && Capability_Discovery::ADOPTION_OPEN !== $capabilities->adoption_state( 'google_calendar' );
	}

	/**
	 * Whether Connect signs in through the platform's own Google Calendar sign-in (the lead, 2026-11-24): a site that
	 * holds no `/v2` Calendar grant gets its `/v3` connection straight from the platform, as Gmail and Meet do, while
	 * the platform's listing reads Calendar's account mode open for the license (its start refuses otherwise, before
	 * Google is reached). A site with the grant keeps the `/v2` sign-in, whose grant the take-over moves.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	private function signs_in_through_platform() {
		return ! $this->helpers->route()->has_local_token()
			&& Capability_Discovery::ADOPTION_OPEN === ( new Capability_Discovery() )->adoption_state( 'google_calendar' );
	}

	/**
	 * The OAuth return: the platform sign-in's while the state its start left for this user is pending, else the
	 * `/v2` sign-in's. Each path verifies its own return.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the return cannot be stored.
	 */
	public function process_oauth_authentication( $manager ) {
		if ( '' !== (string) get_transient( $this->v3_state_transient_key( $this->get_v3_oauth_slug() ) ) ) {
			return $this->platform_oauth_authentication( $manager );
		}

		return $this->legacy_oauth_authentication( $manager );
	}

	/**
	 * The platform sign-in stored the connection: the triggers' intent is brought to the switch.
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug        The app's platform slug.
	 * @param string $identity_id The account's identity id.
	 *
	 * @return void
	 */
	protected function after_v3_oauth_connected( $slug, $identity_id ) {
		unset( $slug, $identity_id );
		$this->trigger_intent()->on_connected();
	}

	/**
	 * A watched calendar's item is its id, as the platform knows it: `primary` for the account's own.
	 *
	 * @since 8.3.0
	 *
	 * @param array $calendar The calendar, as collect_calendars() gives it.
	 *
	 * @return string
	 */
	protected function watched_target_item( array $calendar ) {
		return (string) ( $calendar['calendar'] ?? '' );
	}

	/**
	 * Each calendar the live triggers watch, by client_target_key.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$collect = $this->calendars ?? static function () {
			return ( new Google_Calendar_Trigger_Targets() )->collect_calendars();
		};

		return $collect();
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Google_Calendar_Watch_Status
	 */
	protected function watched_target_words() {
		return new Google_Calendar_Watch_Status();
	}

	/**
	 * @since 8.3.0
	 *
	 * @param array $calendar The calendar, as collect_calendars() gives it.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $calendar ) {
		return ( new Google_Calendar_Watch_Status() )->visible( $calendar['name'] );
	}

	/**
	 * Why a calendar can't be watched, for one the platform's bounds refuse;
	 * that it is not on the connected account's list, for one the set leaves
	 * out for that; that the site already watches as many as it may, for one
	 * the limit leaves out; otherwise what the platform's status says, or,
	 * while it reports none, what the last sync says.
	 *
	 * @since 8.3.0
	 *
	 * @param array                      $calendar The calendar, as collect_calendars() gives it.
	 * @param Trigger_Target_Status|null $status   The platform's status for it.
	 * @param array                      $last     The last sync's outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $calendar, $status, array $last ) {
		$words = new Google_Calendar_Watch_Status();
		if ( $calendar['refused'] ) {
			return $words->out_of_bounds();
		}
		if ( $calendar['over_limit'] ) {
			return $words->over_limit();
		}
		if ( null !== $status ) {
			return $words->line( $status );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}

	/**
	 * @return Google_Calendar_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Google_Calendar_Trigger_Intent( null, null, null, null, null, null, $this->account_adoption() );
		}

		return $this->trigger_intent;
	}

	/**
	 * @return Google_Calendar_Account_Adoption
	 */
	private function account_adoption() {
		if ( null === $this->account_adoption ) {
			$this->account_adoption = new Google_Calendar_Account_Adoption();
		}

		return $this->account_adoption;
	}

	/**
	 * While the triggers have no connection, why: the take-over's final answer
	 * (a new sign-in, the local-site sentence, or, for a grant the owner just
	 * signed in with, that the triggers aren't available yet); past the quick rungs, that
	 * the account is still being prepared; or the general reconnect notice for
	 * a take-over that stopped otherwise. Nothing on a build without the
	 * Calendar triggers, nor on the quick rungs.
	 *
	 * @return void
	 */
	private function output_take_over_notice() {
		$intent = $this->trigger_intent();
		if ( null !== $intent->connection() ) {
			return;
		}

		$said = $this->account_adoption()->refusal();
		$said = '' !== $said ? $said : $this->account_adoption()->waiting();
		if ( '' !== $said ) {
			$this->alert_html(
				array(
					'content' => $said,
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		if ( 'reconnect_required' === automator_get_option( 'automator_google_calendar_adoption_status', '' ) ) {
			$this->alert_html(
				array(
					'heading' => esc_html_x( 'Please reconnect your account to use triggers.', 'Google Calendar', 'uncanny-automator' ),
					'content' => esc_html_x( 'Your connection needs a new sign-in for triggers. Your actions keep working.', 'Google Calendar', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
	}

	/////////////////////////////////////////////////////////////
	// Templating methods.
	/////////////////////////////////////////////////////////////

	/**
	 * Display - Main disconnected content
	 *
	 * @return void - Outputs HTML directly
	 */
	public function output_main_disconnected_content() {
		$this->output_revoked_connection_notice( 'google_calendar' );

		$this->output_disconnected_header(
			esc_html_x(
				'Connect Uncanny Automator to Google Calendar to create calendar events.',
				'Google Calendar',
				'uncanny-automator'
			)
		);

		// Output available recipe items.
		$this->output_available_items();
	}

	/**
	 * Display - Main panel connected content.
	 *
	 * @return void - Outputs HTML directly
	 */
	public function output_main_connected_content() {
		// Why the triggers can't use this sign-in yet, when the take-over says so.
		$this->output_take_over_notice();

		// Enable triggers first: a long list must never push it out of sight (the lead, 2026-11-20).
		$this->output_trigger_switch();

		$this->output_calendar_list();
	}

	/**
	 * Validate integration-specific credentials
	 *
	 * @param array $credentials
	 * @return array
	 */
	protected function validate_integration_credentials( $credentials ) {
		if ( $this->has_missing_scopes( $credentials ) ) {
			$this->register_alert(
				$this->get_error_alert(
					sprintf(
						/* translators: %s: the app, e.g. "Google Calendar" */
						esc_html_x( "Your connection to %s is incomplete. Please sign in again, tick every box on Google's screen, and allow access.", 'Google Calendar', 'uncanny-automator' ),
						esc_html( $this->get_name() )
					)
				)
			);
		}

		return $credentials;
	}

	/**
	 * Authorize the account.
	 *
	 * @param array $response
	 * @param array $credentials
	 *
	 * @return array
	 * @throws Exception
	 */
	protected function authorize_account( $response, $credentials ) {
		// Validate the account the new grant is for, through that grant, and let it throw if it fails.
		// Abstract will handle it from there.
		$account = $this->helpers->read_signed_in_account();
		$address = is_array( $account ) && is_string( $account['email'] ?? null ) ? strtolower( trim( $account['email'] ) ) : '';

		// The validated sign-in takes its grant over for the triggers, in this request. The address of the account
		// read above, through the new grant, says whether it is a revoked connection's account signing in again.
		$this->account_adoption()->after_reconnect(
			static function () use ( $address ) {
				return $address;
			}
		);

		// The platform may also write the triggers' `/v3` connection from this sign-in.
		$this->trigger_intent()->on_connected();

		return $response;
	}

	/////////////////////////////////////////////////////////////
	// Custom form handling.
	/////////////////////////////////////////////////////////////

	/**
	 * Handle calendar sync
	 *
	 * @param array $response - The current response array
	 * @param array $data - The data posted to the settings page.
	 *
	 * @return array
	 */
	protected function handle_calendar_sync( $response = array(), $data = array() ) {
		try {
			// Clear the calendar list transient to force refresh
			$this->helpers->get_calendars( true );

			$this->register_alert(
				array(
					'type'    => 'success',
					'heading' => esc_html_x( 'Calendar list refreshed', 'Google Calendar', 'uncanny-automator' ),
					'content' => esc_html_x( 'The list of available calendars has been refreshed successfully.', 'Google Calendar', 'uncanny-automator' ),
				)
			);
		} catch ( Exception $e ) {
			$this->register_alert(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Calendar refresh failed', 'Google Calendar', 'uncanny-automator' ),
					'content' => $e->getMessage(),
				)
			);
		}

		// Reload the page.
		$response['reload'] = true;
		return $response;
	}

	/////////////////////////////////////////////////////////////
	// OAuth custom methods.
	/////////////////////////////////////////////////////////////

	/**
	 * Check if the user has missing scopes.
	 *
	 * @param array $token The access token combination.
	 *
	 * @return boolean True if there are scopes missing. Otherwise, false.
	 */
	private function has_missing_scopes( $token ) {

		if ( ! isset( $token['scope'] ) || empty( $token['scope'] ) ) {
			return true;
		}

		$scopes = array(
			'https://www.googleapis.com/auth/calendar',
			'https://www.googleapis.com/auth/calendar.events',
		);

		$has_missing_scope = false;

		foreach ( $scopes as $scope ) {
			if ( false === strpos( $token['scope'], $scope ) ) {
				$has_missing_scope = true;
			}
		}

		return $has_missing_scope;
	}

	/////////////////////////////////////////////////////////////
	// Custom Google Calendar templating.
	/////////////////////////////////////////////////////////////

	/**
	 * Output the calendar list: the linked calendars as a cohort of {@see Google_Resource_Table}, Refresh calendars in
	 * its header.
	 *
	 * @return void - Outputs HTML directly
	 */
	private function output_calendar_list() {
		try {
			$calendars = (array) $this->helpers->get_calendars();
		} catch ( Exception $e ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Error loading calendars', 'Google Calendar', 'uncanny-automator' ),
					'content' => esc_html( $e->getMessage() ),
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		$this->output_google_resource_cohort( $this->calendar_cohort( array_values( $calendars ) ) );
	}

	/**
	 * The linked calendars as a cohort: each calendar a row with its access role under the name, the actions that use
	 * it and what its triggers say. There is no Remove: the list is the account's.
	 *
	 * @since 8.3.0
	 *
	 * @param array $calendars The account's calendars.
	 *
	 * @return array
	 */
	private function calendar_cohort( array $calendars ) {
		$words  = new Google_Calendar_Watch_Status();
		$states = $this->trigger_item_states();
		$items  = array();

		foreach ( $calendars as $calendar ) {
			$id = (string) ( $calendar['id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}

			$primary = ! empty( $calendar['primary'] );
			// The account's own calendar is `primary` to the platform, whatever its id on the list.
			if ( $primary && isset( $states['primary'] ) && ! isset( $states[ $id ] ) ) {
				$states[ $id ] = $states['primary'];
				unset( $states['primary'] );
			}

			$item = array(
				'id'   => $id,
				'name' => $words->visible( (string) ( $calendar['summary'] ?? $id ) ),
			);
			if ( $primary ) {
				$item['kind'] = esc_html_x( 'Primary', 'Google Calendar', 'uncanny-automator' );
			}
			// A role only when the answer gives one: `/v3`'s list names none, and "Reader" would be a guess.
			if ( is_string( $calendar['accessRole'] ?? null ) ) {
				$item['sub'] = ucfirst( $calendar['accessRole'] );
			}

			$items[] = $item;
		}

		return array(
			'id'          => 'calendars',
			'title'       => esc_html_x( 'Linked calendars', 'Google Calendar', 'uncanny-automator' ),
			'description' => esc_html_x( "If you've added or removed calendars since connecting, refresh the list.", 'Google Calendar', 'uncanny-automator' ),
			'column'      => esc_html_x( 'Calendar', 'Google Calendar', 'uncanny-automator' ),
			'icon'        => 'GOOGLE_CALENDAR',
			'items'       => $this->google_resource_items( $items, $states ),
			'actions'     => array(
				'GCALENDAR_ADDEVENT_CODE'       => array(
					'label' => esc_html_x( 'Add an event', 'Google Calendar', 'uncanny-automator' ),
					'meta'  => 'GCALENDAR_ADDEVENT_calendar',
				),
				'GCALENDAR_ADDATTENDEE_CODE'    => array(
					'label' => esc_html_x( 'Add an attendee', 'Google Calendar', 'uncanny-automator' ),
					'meta'  => 'GCALENDAR_ADDATTENDEE_calendar_id',
				),
				'GCALENDAR_REMOVEATTENDEE_CODE' => array(
					'label' => esc_html_x( 'Remove an attendee', 'Google Calendar', 'uncanny-automator' ),
					'meta'  => 'GCALENDAR_REMOVEATTENDEE_calendar_id',
				),
			),
			'triggers'    => $this->triggers_offered(),
			'buttons'     => function () {
				$this->output_action_button(
					'calendar_sync',
					esc_html_x( 'Refresh calendars', 'Google Calendar', 'uncanny-automator' ),
					array(
						'color' => 'secondary',
						'icon'  => 'rotate',
					)
				);
			},
			'empty'       => array(
				'type'    => 'warning',
				'heading' => esc_html_x( 'No calendars found.', 'Google Calendar', 'uncanny-automator' ),
				'content' => esc_html_x( 'Please make sure you have access to Google Calendar and try refreshing the list.', 'Google Calendar', 'uncanny-automator' ),
			),
			'sentences'   => array(
				'revoked' => $words->revoked_all(),
			),
		);
	}
}
