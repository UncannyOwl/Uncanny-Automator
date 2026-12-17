<?php
namespace Uncanny_Automator\Integrations\Google_Contacts;

use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\Google_Resource_Table;
use Uncanny_Automator\Settings\Google_Sign_In_Buttons;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Exception;

/**
 * @package Uncanny_Automator\Integrations\Google Contacts
 *
 * @since 5.0
 *
 * @property Google_Contacts_Helpers $helpers
 * @property Google_Contacts_Api_Caller $api
 */
class Google_Contacts_Settings extends App_Integration_Settings {

	use OAuth_App_Integration;
	use Google_Sign_In_Buttons;
	use Google_Resource_Table;

	/**
	 * Set properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->show_connect_arrow = true;

		// Early connection validation - only on settings page
		if ( $this->is_current_page_settings() && $this->is_connected ) {
			$this->validate_user_transient_status();
		}
	}

	/**
	 * Validate if the user is still connected by checking account info
	 * If not connected, disconnect the account and update connection status
	 *
	 * @return void
	 */
	private function validate_user_transient_status() {
		try {
			// Try to get account info to verify connection is still valid.
			$this->helpers->get_account_info();
		} catch ( Exception $e ) {
			// Connection is no longer valid, clear stored data.
			$this->helpers->clear_connection();

			// Update the connection status for proper templating.
			$this->set_is_connected( false );

			// Say why, in the shared caller's sentence, as Calendar's page does.
			$this->register_alert(
				$this->get_error_alert(
					esc_html( $e->getMessage() ),
					esc_html_x( "Automator couldn't read the connected Google account", 'Google Contacts', 'uncanny-automator' )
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
		$this->output_disconnected_header(
			esc_html_x(
				'Connect Uncanny Automator to Google Contacts to create contacts from your recipes.',
				'Google Contacts',
				'uncanny-automator'
			)
		);

		// Output available recipe items.
		$this->output_available_items();
	}

	/////////////////////////////////////////////////////////////
	// OAuth handling overrides.
	/////////////////////////////////////////////////////////////

	/**
	 * Register error message alert - override to handle auth_error formatting.
	 *
	 * @return void
	 */
	public function register_oauth_error_alert( $message ) {
		$message = str_replace( ' ', '_', strtolower( rawurlencode( $message ) ) );
		$this->register_alert( $this->get_error_alert( $message ) );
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
						/* translators: %s: the app, e.g. "Google Contacts" */
						esc_html_x( "Your connection to %s is incomplete. Please sign in again, tick every box on Google's screen, and allow access.", 'Google Contacts', 'uncanny-automator' ),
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
		// Ensure any transients are cleared.
		$this->helpers->delete_account_info();

		// Validate the connected account and let it throw an exception if it fails.
		// Abstract will handle it from there.
		$this->helpers->get_account_info();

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
			'https://www.googleapis.com/auth/contacts',
			'https://www.googleapis.com/auth/userinfo.profile',
			'https://www.googleapis.com/auth/userinfo.email',
		);

		$has_missing_scope = false;

		foreach ( $scopes as $scope ) {
			if ( false === strpos( $token['scope'], $scope ) ) {
				$has_missing_scope = true;
			}
		}

		return $has_missing_scope;
	}

	/**
	 * The connected panel holds the account, its buttons and the actions the site's recipes use: the single-account
	 * notice is gone from the Google suite (the lead, 2026-11-24).
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_google_resource_cohort(
			$this->google_actions_cohort(
				array(
					'GOOGLE_CONTACTS_CREATE'               => esc_html_x( 'Create a contact', 'Google Contacts', 'uncanny-automator' ),
					'GOOGLE_CONTACTS_CONTACT_GROUP_CREATE' => esc_html_x( 'Create a label', 'Google Contacts', 'uncanny-automator' ),
					'GOOGLE_CONTACTS_CONTACT_GROUP_ADD_TO' => esc_html_x( 'Add a label to a contact', 'Google Contacts', 'uncanny-automator' ),
				)
			)
		);
	}
}
