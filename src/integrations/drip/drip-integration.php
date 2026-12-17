<?php

namespace Uncanny_Automator\Integrations\Drip;

/**
 * Drip Integration
 *
 * @package Uncanny_Automator
 */
class Drip_Integration extends \Uncanny_Automator\App_Integrations\App_Integration {

	////////////////////////////////////////////////////////////
	// Abstract method implementations
	////////////////////////////////////////////////////////////

	/**
	 * Get the integration config.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'DRIP',
			'name'          => 'Drip',
			'api_endpoint'  => 'v2/drip',
			'settings_id'   => 'drip',
			'platform_slug' => 'drip',
		);
	}

	/**
	 * Integration Set-up.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new Drip_App_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/drip-icon.svg' );
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'Drip' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load Integration Classes.
	 *
	 * @return void
	 */
	public function load() {
		// Settings.
		new Drip_Settings(
			$this->dependencies,
			$this->get_settings_config()
		);

		// Actions.
		new DRIP_CREATE_SUBSCRIBER( $this->dependencies );
		new DRIP_ADD_TAG( $this->dependencies );
		new DRIP_REMOVE_TAG( $this->dependencies );
		new DRIP_UNSUBSCRIBE_ALL( $this->dependencies );
		new DRIP_DELETE_SUBSCRIBER( $this->dependencies );
		new DRIP_SUBSCRIBE_TO_CAMPAIGN( $this->dependencies );
		new DRIP_REMOVE_FROM_CAMPAIGN( $this->dependencies );
		new Drip_Record_Event( $this->dependencies );
		new Drip_Record_Order( $this->dependencies );
		new Drip_Start_Workflow( $this->dependencies );
		new Drip_Remove_From_Workflow( $this->dependencies );
		new Drip_Find_Subscriber( $this->dependencies );

		// Triggers.
		new Drip_Subscriber_Unsubscribed_All( $this->dependencies );
		new Drip_Tag_Added( $this->dependencies );
		new Drip_Email_Link_Clicked( $this->dependencies );
		new Drip_Alias_Updated( $this->dependencies );
		new Drip_Campaign_Completed( $this->dependencies );
		new Drip_Campaign_Removed( $this->dependencies );
		new Drip_Campaign_Subscribed( $this->dependencies );
		new Drip_Campaign_Unsubscribed( $this->dependencies );
		new Drip_Custom_Event_Performed( $this->dependencies );
		new Drip_Custom_Field_Updated( $this->dependencies );
		new Drip_Email_Address_Updated( $this->dependencies );
		new Drip_Email_Bounced( $this->dependencies );
		new Drip_Email_Marked_As_Spam( $this->dependencies );
		new Drip_Email_Marketing_Subscribed( $this->dependencies );
		new Drip_Lead_Score_Updated( $this->dependencies );
		new Drip_Lifetime_Value_Updated( $this->dependencies );
		new Drip_Page_Visited( $this->dependencies );
		new Drip_Subscriber_Became_Lead( $this->dependencies );
		new Drip_Subscriber_Became_Non_Prospect( $this->dependencies );
		new Drip_Subscriber_Created( $this->dependencies );
		new Drip_Subscriber_Deleted( $this->dependencies );
		new Drip_Subscriber_Marked_Deliverable( $this->dependencies );
		new Drip_Subscriber_Marked_Undeliverable( $this->dependencies );
		new Drip_Subscriber_Reactivated( $this->dependencies );
		new Drip_Tag_Removed( $this->dependencies );
		new Drip_Time_Zone_Updated( $this->dependencies );
		new Drip_Trigger_Link_Clicked( $this->dependencies );
	}

	/**
	 * Check if the app is connected: by the `/v2` sign-in, as before; once
	 * the gate deleted it, or on a site that signed in on the platform, by
	 * the site's own `drip` connection.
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
	 * Register hooks: the take-over of the site's `/v2` sign-in, and the
	 * deletion of that sign-in once its calls are proven on `/v3`.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// Takes the existing Drip sign-in over, so it never signs in again.
		( new Drip_Account_Adoption() )->register();

		// Deletes the local /v2 sign-in once Drip is proven on /v3.
		$this->helpers->local_token_retirement()->register();

		// Turns each Drip event the platform delivers into its trigger's hook.
		( new Drip_Event_Fanout() )->register();

		// Keeps the platform's list of watched Drip accounts equal to the live triggers.
		( new Drip_Trigger_Intent() )->register();

		// The released pickers, for a recipe page opened before the update. Remove after 2027-06.
		add_action( 'wp_ajax_automator_drip_get_tags_options', array( $this->helpers, 'get_tags_options_ajax' ) );
		add_action( 'wp_ajax_automator_drip_get_campaigns_options', array( $this->helpers, 'get_campaigns_options_ajax' ) );
		add_action( 'wp_ajax_automator_drip_get_campaigns_with_unsubscribe_options', array( $this->helpers, 'get_campaigns_with_unsubscribe_options_ajax' ) );
		add_action( 'wp_ajax_automator_drip_custom_fields_handler', array( $this->helpers, 'get_custom_fields_handler_ajax' ) );
	}
}
