<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

/**
 * Class Constant_Contact_Integration
 *
 * @package Uncanny_Automator
 */
class Constant_Contact_Integration extends \Uncanny_Automator\App_Integrations\App_Integration {

	/**
	 * Get the integration config.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'CONSTANT_CONTACT',
			'name'          => 'Constant Contact',
			'api_endpoint'  => 'v2/constant-contact',
			'settings_id'   => 'constant-contact',
			'platform_slug' => 'constant-contact',
		);
	}

	/**
	 * Setup Automator integration.
	 *
	 * @return void
	 */
	protected function setup() {
		// Create helpers instance with config.
		$this->helpers = new Constant_Contact_App_Helpers( self::get_config() );

		// Set icon URL.
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/constant-contact-icon.svg' );

		// Finalize setup.
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'Constant Contact' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load Integration Classes.
	 *
	 * @return void
	 */
	public function load() {
		// The labels kept before the label store, copied before anything on this request can trip.
		new Constant_Contact_Field_Labels_Migration( Constant_Contact_Field_Labels_Migration::NAME, $this->dependencies );

		// Load settings page.
		new Constant_Contact_Settings(
			$this->dependencies,
			$this->get_settings_config()
		);

		// Load actions with dependencies.
		new CREATE_UPDATE_CONTACT( $this->dependencies );
		new CONTACT_LIST_ADD_TO( $this->dependencies );
		new CONTACT_TAG_ADD_TO( $this->dependencies );
		new CONTACT_DELETE( $this->dependencies );

		// Deprecated since Oct 2025
		new CREATE( $this->dependencies );

		// Load triggers.
		new Constant_Contact_Contact_Created( $this->dependencies );
		new Constant_Contact_Contact_Updated( $this->dependencies );
		new Constant_Contact_Contact_Unsubscribed( $this->dependencies );
		new Constant_Contact_List_Created( $this->dependencies );
		new Constant_Contact_Campaign_Sent( $this->dependencies );
	}

	/**
	 * Register hooks: the take-over of the site's `/v2` sign-in (which deletes the tokens it spends), the events the
	 * platform delivers, and the watched account. The shared gate that deletes a `/v2` token once both paths read the
	 * same is not registered: Constant Contact's tokens are spent by the take-over and deleted with it.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// Takes the existing Constant Contact sign-in over, so nobody signs in again.
		( new Constant_Contact_Account_Adoption() )->register();

		// Turns the event the platform delivers into its trigger's hook.
		( new Constant_Contact_Event_Fanout() )->register();

		// Keeps the platform's watched Constant Contact account equal to the live trigger.
		( new Constant_Contact_Trigger_Intent() )->register();
	}

	/**
	 * Check if app is connected: by the platform connection the site holds, else by the `/v2` access token, as before.
	 *
	 * @return bool
	 */
	protected function is_app_connected() {
		if ( null !== $this->helpers->route()->connection() ) {
			return true;
		}

		try {
			$credentials = $this->helpers->get_credentials();
			return ! empty( $credentials['access_token'] );
		} catch ( \Exception $e ) {
			return false;
		}
	}
}
