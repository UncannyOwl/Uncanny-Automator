<?php
/**
 * Gmail Settings
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Gmail;

use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\Google_Resource_Table;
use Uncanny_Automator\Settings\Google_Sign_In_Buttons;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;

/**
 * Class Gmail_Settings
 *
 * Connect signs in to Google through the platform's `/app/v1/oauth/gmail`
 * flow; Disconnect ends the connection through `/app/v1/connections/{id}`,
 * as every `/v3` app's does.
 *
 * @property Gmail_App_Helpers $helpers
 * @property Gmail_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Gmail
 *
 * @since 8.3.0
 */
class Gmail_Settings extends App_Integration_Settings {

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
			esc_html_x( 'Connect Uncanny Automator to Gmail to send emails from your recipes.', 'Gmail', 'uncanny-automator' )
		);

		$this->output_available_items();
	}

	/**
	 * Display bottom-left disconnected content: Connect, unless the site holds
	 * Gmail accounts and the admin is choosing one.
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
	 * The connected panel holds the account, its buttons and the actions the site's recipes use: Gmail has no settings
	 * and no triggers, and the single-account notice is gone from the Google suite (the lead, 2026-11-24).
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_google_resource_cohort(
			$this->google_actions_cohort(
				array(
					'GMAIL_SEND_EMAIL' => esc_html_x( 'Send an email', 'Gmail', 'uncanny-automator' ),
				)
			)
		);
	}
}
