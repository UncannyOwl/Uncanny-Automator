<?php
/**
 * Google Meet Settings
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\Google_Resource_Table;
use Uncanny_Automator\Settings\Google_Sign_In_Buttons;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;
use Uncanny_Automator\Settings\Premium_Integration_Webhook_Settings;
use Exception;

/**
 * Class Google_Meet_Settings
 *
 * Connect signs in to Google through the platform's `/app/v1/oauth/google_meet`
 * flow; Disconnect ends the connection through `/app/v1/connections/{id}`,
 * as every `/v3` app's does, and the platform unsubscribes it. Enable
 * triggers subscribes the connection to the events the live Meet triggers
 * wait for (Google_Meet_Trigger_Intent).
 *
 * @property Google_Meet_App_Helpers $helpers
 * @property Google_Meet_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 *
 * @since 8.3.0
 */
class Google_Meet_Settings extends App_Integration_Settings {

	// Alerts and the connect button come from the older OAuth trait; the
	// three methods that talk to the platform come from the v3 one. Google's
	// Sign in and Disconnect come from Google_Sign_In_Buttons.
	use OAuth_App_Integration, OAuth_App_Integration_V3 {
		OAuth_App_Integration_V3::handle_oauth_init insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::process_oauth_authentication insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::validate_vault_signature insteadof OAuth_App_Integration;
	}
	use Google_Sign_In_Buttons;
	use Google_Resource_Table;
	use Premium_Integration_Webhook_Settings;

	/**
	 * Meet's triggers register only once its triggers are on, so its page lists them from the items hidden
	 * until then: a disconnected Meet shows every trigger it will offer.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	protected function lists_items_hidden_by_requirements(): bool {
		return true;
	}

	/**
	 * The triggers' intent; built on first use, set by tests.
	 *
	 * @var Google_Meet_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * Register Enable triggers, on a build that offers the Meet triggers.
	 *
	 * @return void
	 */
	protected function register_connected_options() {
		$this->register_webhook_options();
	}

	/**
	 * Off to on registers the subscriptions first and a refusal aborts the
	 * save, so the switch never says on when the platform did not take them.
	 * On to off withdraws them and never blocks the save.
	 *
	 * @param array $response Current response.
	 * @param array $data     Posted data.
	 *
	 * @return array
	 * @throws Exception When the platform cannot or will not take the subscriptions.
	 */
	protected function before_save_settings( $response = array(), $data = array() ) {
		$intent = $this->trigger_intent();
		// The stored switch, never the page's: on a site the platform registered as local the page shows it off, yet
		// what the platform was given while it was on still has to be withdrawn.
		$current = $intent->switch_on();
		$posted  = (bool) $this->get_data_option( $this->webhooks->get_webhooks_enabled_option_name(), $data );

		if ( ! $current && $posted ) {
			$intent->turn_on();
		}

		if ( $current && ! $posted ) {
			$intent->turn_off();
		}

		return $this->handle_webhook_status_before_save( $response, $data );
	}

	/**
	 * A sign-in stored the connection: its subscriptions are brought to the
	 * switch by the next run, never in this request.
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
	 * Enable triggers, drawn where it can be used: the platform takes Meet
	 * triggers, or the switch is on and must stay reachable to turn off. A
	 * cache that does not show the platform taking them yet is read again
	 * first, at most once every five minutes. A setting row: the switch alone.
	 *
	 * @return void
	 */
	protected function output_trigger_switch() {
		$intent = $this->trigger_intent();
		$intent->refresh_availability();
		if ( ! $intent->available() && ! $intent->switch_on() ) {
			return;
		}

		$this->output_setting_row(
			function () {
				$this->output_enable_webhook_switch();
			}
		);
	}

	/**
	 * Enable triggers saves the moment it is toggled (the lead, 2026-11-24).
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	protected function switch_saves_on_toggle() {
		return true;
	}

	/**
	 * @return Google_Meet_Trigger_Intent
	 */
	private function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Google_Meet_Trigger_Intent();
		}

		return $this->trigger_intent;
	}

	/**
	 * Display main disconnected content.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		if ( $this->output_default_connection_chooser() ) {
			return;
		}

		$this->output_revoked_connection_notice( $this->get_v3_oauth_slug() );

		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to Google Meet to create and end meetings.', 'Google Meet', 'uncanny-automator' )
		);

		$this->output_available_items();
	}

	/**
	 * Display bottom-left disconnected content: Connect, unless the site holds
	 * Google Meet accounts and the admin is choosing one.
	 *
	 * @return void
	 */
	public function output_bottom_left_disconnected_content() {
		if ( $this->is_default_connection_unchosen() ) {
			return;
		}

		$this->output_oauth_connect_button();
	}

	/**
	 * Output main connected content.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_trigger_switch();

		$this->output_google_resource_cohort(
			$this->google_actions_cohort(
				array(
					'GOOGLE_MEET_CREATE_MEETING' => esc_html_x( 'Create a meeting', 'Google Meet', 'uncanny-automator' ),
					'GOOGLE_MEET_END_MEETING'    => esc_html_x( 'End a meeting', 'Google Meet', 'uncanny-automator' ),
					'GOOGLE_MEET_GET_ATTENDEES'  => esc_html_x( 'Get the attendees of a meeting', 'Google Meet', 'uncanny-automator' ),
				)
			)
		);
	}
}
