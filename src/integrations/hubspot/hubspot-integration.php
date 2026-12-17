<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App_Integrations\App_Integration;

/**
 * Class HubSpot_Integration
 *
 * @package Uncanny_Automator
 */
class HubSpot_Integration extends App_Integration {

	/**
	 * The integration config.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'HUBSPOT',
			'name'          => 'HubSpot',
			'api_endpoint'  => 'v2/hubspot',
			'settings_id'   => 'hubspot-api',
			'platform_slug' => 'hubspot',
		);
	}

	/**
	 * Setup the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new HubSpot_App_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/hubspot-icon.svg' );
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'HubSpot' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration.
	 *
	 * @return void
	 */
	public function load() {

		// Credentials migration.
		new HubSpot_Credentials_Migration( 'hubspot_vault_credentials', $this->dependencies );

		// Settings.
		new HubSpot_Settings( $this->dependencies, $this->get_settings_config() );

		// Actions.
		new HUBSPOT_CREATE_CONTACT( $this->dependencies );
		new HUBSPOT_ADD_USER( $this->dependencies );
		new HUBSPOT_ADDUSERTOLIST( $this->dependencies );
		new HUBSPOT_ADDCONTACTTOLIST( $this->dependencies );
		new HUBSPOT_REMOVECONTACTFROMLIST( $this->dependencies );
		new HUBSPOT_REMOVEUSERFROMLIST( $this->dependencies );

		// Deprecated actions (kept for backwards compatibility).
		new HUBSPOT_CREATECONTACT( $this->dependencies );
		new HUBSPOT_ADDUSER( $this->dependencies );

		// Triggers.
		new HubSpot_Contact_Created( $this->dependencies );
		new HubSpot_Contact_Deleted( $this->dependencies );
		new HubSpot_Contact_Merged( $this->dependencies );
		new HubSpot_Contact_Restored( $this->dependencies );
		new HubSpot_Contact_Association_Changed( $this->dependencies );
		new HubSpot_Contact_Privacy_Deleted( $this->dependencies );
		new HubSpot_Company_Created( $this->dependencies );
		new HubSpot_Company_Deleted( $this->dependencies );
		new HubSpot_Company_Merged( $this->dependencies );
		new HubSpot_Company_Restored( $this->dependencies );
		new HubSpot_Company_Association_Changed( $this->dependencies );
		new HubSpot_Deal_Created( $this->dependencies );
		new HubSpot_Deal_Deleted( $this->dependencies );
		new HubSpot_Deal_Merged( $this->dependencies );
		new HubSpot_Deal_Restored( $this->dependencies );
		new HubSpot_Deal_Association_Changed( $this->dependencies );
		new HubSpot_Product_Created( $this->dependencies );
		new HubSpot_Product_Deleted( $this->dependencies );
		new HubSpot_Product_Restored( $this->dependencies );
		new HubSpot_Contact_Updated( $this->dependencies );
		new HubSpot_Company_Updated( $this->dependencies );
		new HubSpot_Deal_Updated( $this->dependencies );
		new HubSpot_Form_Submitted( $this->dependencies );
	}

	/**
	 * Check if the integration is connected: by the `/v2` sign-in, as before; once the gate deleted it, or on a site
	 * that signed in on the platform, by the site's own `hubspot` connection.
	 *
	 * @return bool
	 */
	protected function is_app_connected() {
		$route = $this->helpers->route();
		if ( ! $route->has_local_token() ) {
			return null !== $route->connection();
		}

		return true;
	}

	/**
	 * Register hooks: the take-over of the site's `/v2` sign-in, and the deletion of that sign-in once its calls are
	 * proven on `/v3`.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// Takes the existing HubSpot sign-in over, so it never signs in again.
		( new HubSpot_Account_Adoption() )->register();

		// Deletes the local /v2 sign-in once HubSpot is proven on /v3.
		$this->helpers->local_token_retirement()->register();

		// Turns each HubSpot event the platform delivers into its trigger's hook.
		( new HubSpot_Event_Fanout() )->register();

		// Keeps the platform's list of watched HubSpot accounts equal to the live triggers.
		( new HubSpot_Trigger_Intent() )->register();

		// Reads the chosen form's fields when a form trigger is saved, for its tokens.
		( new HubSpot_Form_Fields( $this->helpers ) )->register();

		// Recipe options AJAX handlers.
		add_action( 'wp_ajax_automator_hubspot_get_list_options', array( $this->helpers, 'get_list_options_ajax' ) );
		add_action( 'wp_ajax_automator_hubspot_get_fields', array( $this->helpers, 'get_fields_ajax' ) );
	}
}
