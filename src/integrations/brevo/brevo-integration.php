<?php

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App_Integrations\App_Integration;

/**
 * Class Brevo_Integration
 *
 * @package Uncanny_Automator
 */
class Brevo_Integration extends App_Integration {

	/**
	 * Get the integration config.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'BREVO',       // Integration code.
			'name'          => 'Brevo',       // Integration name.
			'api_endpoint'  => 'v2/brevo',    // Automator API server endpoint.
			'settings_id'   => 'brevo',       // Settings ID ( Settings url / tab id ).
			'platform_slug' => 'brevo',       // The Automator platform's slug.
		);
	}

	/**
	 * Setup Automator integration.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Brevo_App_Helpers( self::get_config() );

		// Set the icon URL.
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/brevo-icon.svg' );

		// Finalize setup via the parent class with the common config.
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'Brevo' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load Integration Classes.
	 *
	 * @return void
	 */
	public function load() {
		// Load actions.
		new BREVO_CREATE_OR_UPDATE_CONTACT( $this->dependencies );
		new BREVO_DELETE_CONTACT( $this->dependencies );
		new BREVO_ADD_CONTACT_TO_LIST( $this->dependencies );
		new BREVO_REMOVE_CONTACT_FROM_LIST( $this->dependencies );

		// Deprecated since May 2026 — kept registered so existing recipes still execute.
		new BREVO_ADD_UPDATE_CONTACT( $this->dependencies );

		// Load triggers.
		new Brevo_Contact_Added_To_List( $this->dependencies );
		new Brevo_Contact_Unsubscribed_From_List( $this->dependencies );
		new Brevo_Contact_Updated( $this->dependencies );
		new Brevo_Contact_Deleted( $this->dependencies );
		new Brevo_Campaign_Email_Hard_Bounced( $this->dependencies );
		new Brevo_Campaign_Email_Soft_Bounced( $this->dependencies );
		new Brevo_Campaign_Email_Marked_Spam( $this->dependencies );

		// Load settings.
		new Brevo_Settings(
			$this->dependencies,
			$this->get_settings_config()
		);
	}

	/**
	 * Check if app is connected: by the platform connection the site holds, whatever Brevo says of the key at the
	 * moment (the connection stays, and Brevo's own words are shown); else by the `/v2` key's account, as before.
	 *
	 * @return bool
	 */
	protected function is_app_connected() {
		if ( null !== $this->helpers->route()->connection() ) {
			return true;
		}

		$account = $this->helpers->get_saved_account_details();
		return ! empty( $account['status'] ) && 'success' === $account['status'];
	}

	/**
	 * Register hooks: the take-over of the site's `/v2` key, the deletion of that key once its calls are proven on
	 * `/v3`, the events the platform delivers, and the watched account.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// Takes the existing Brevo key over, so it is never pasted again.
		( new Brevo_Account_Adoption() )->register();

		// Deletes the local /v2 key once Brevo is proven on /v3.
		$this->helpers->local_token_retirement()->register();

		// Turns the Brevo event the platform delivers into its trigger's hook.
		( new Brevo_Event_Fanout() )->register();

		// Keeps the platform's list of watched Brevo accounts equal to the live triggers.
		( new Brevo_Trigger_Intent() )->register();
	}
}
