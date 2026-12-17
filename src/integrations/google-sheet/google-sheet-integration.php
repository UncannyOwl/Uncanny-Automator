<?php
namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App_Integrations\App_Integration;

/**
 * Google Sheets App Integration
 *
 * @package Uncanny_Automator\Integrations\Google_Sheet
 * @since 5.0
 *
 * @property Google_Sheet_Helpers $helpers
 * @property Google_Sheet_Api_Caller $api
 */
class Google_Sheet_Integration extends App_Integration {

	/**
	 * Get the integration configuration.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'GOOGLESHEET',
			'name'          => 'Google Sheets',
			'api_endpoint'  => 'v2/google',
			'settings_id'   => 'google-sheet',
			'platform_slug' => 'google_sheets',
		);
	}

	/**
	 * Setup the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new Google_Sheet_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/google-sheet-icon.svg' );
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'Google' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration components.
	 *
	 * @return void
	 */
	public function load() {
		// Load settings.
		new Google_Sheet_Settings( $this->dependencies, $this->get_settings_config() );

		// Load actions.
		new GOOGLESHEET_ADD_ROW_V2( $this->dependencies );
		new GOOGLESHEET_UPDATERECORD_V2( $this->dependencies );

		// Triggers.
		new Google_Sheet_Row_Added( $this->dependencies );
		new Google_Sheet_Row_Updated( $this->dependencies );
	}

	/**
	 * Register hooks: Sheets keeps its connection adopted for native triggers, turns delivered row
	 * events into the row triggers' hooks, refuses a row trigger whose key
	 * columns do not tell the rows apart, saves the row actions' column names
	 * byte for byte, and deletes a taken-over site's `/v2` grant once its calls
	 * are proven on `/v3`.
	 *
	 * @return void
	 */
	protected function register_hooks() {
		( new Google_Sheet_Account_Adoption() )->register();

		// Deletes the local /v2 grant once Sheets is proven on /v3.
		$this->helpers->local_token_retirement()->register();

		// Turns each row event the platform delivers into its trigger's hook.
		( new Google_Sheet_Event_Fanout() )->register();

		// Keeps the platform's list of watched sheets equal to the live row triggers.
		( new Google_Sheet_Trigger_Intent() )->register();

		// Refuses to save a row trigger whose key the set-up check refuses.
		( new Google_Sheet_Key_Check_Refusals( new Google_Sheet_Key_Check( $this->helpers ) ) )->register();

		// Saves the row actions' column names as the header listing gave them.
		( new Google_Sheet_Column_Names() )->register();
	}

	/**
	 * Check if the app is connected: through the shared Google account, by the
	 * site's own `google_sheets` connection; with the `/v2` grant, as before.
	 *
	 * @return bool
	 */
	public function is_app_connected() {
		try {
			if ( $this->helpers->route()->is_shared_account() ) {
				return null !== $this->helpers->route()->connection();
			}

			// Check if we have credentials and no missing scopes (same logic as legacy)
			$google_client = $this->helpers->get_credentials();
			if ( ! $google_client ) {
				return false;
			}

			// Check for missing scopes
			if ( $this->helpers->has_missing_scope() ) {
				return false;
			}

			// Show as disconnected if the user has generic drive scope
			if ( $this->helpers->has_generic_drive_scope() ) {
				return false;
			}

			return true;

		} catch ( \Exception $e ) {
			return false;
		}
	}
}
