<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App_Integrations\App_Integration;
use Exception;

/**
 * Class Mailchimp_Integration
 *
 * @package Uncanny_Automator
 */
class Mailchimp_Integration extends App_Integration {

	/**
	 * Get the integration config.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'MAILCHIMP',     // Integration code.
			'name'          => 'Mailchimp',     // Integration name.
			'api_endpoint'  => 'v2/mailchimp',  // Automator API server endpoint.
			'settings_id'   => 'mailchimp_api', // Settings ID ( Settings url / tab id ).
			'platform_slug' => 'mailchimp',     // The integration's slug on the Automator platform.
		);
	}

	/**
	 * Integration Set-up.
	 */
	protected function setup() {

		// Define helpers with common config values.
		$this->helpers = new Mailchimp_App_Helpers( self::get_config() );

		// Set the icon URL.
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/mailchimp-icon.svg' );

		// Finalize setup via the parent class with the common config.
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'Mailchimp' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load Integration Classes.
	 */
	public function load() {

		// Load settings page.
		new Mailchimp_Settings(
			$this->dependencies,
			$this->get_settings_config()
		);

		// Load user-based actions (require logged-in user).
		new AUDIENCE_ADDAUSER( $this->dependencies );
		new AUDIENCE_ADDUSERNOTE( $this->dependencies );
		new AUDIENCE_ADDUSERTAG( $this->dependencies );
		new AUDIENCE_REMOVEUSERTAG( $this->dependencies );
		new AUDIENCE_UNSUBSCRIBEAUSER( $this->dependencies );

		// Load everyone/anonymous actions (work with any email).
		new MC_EVERYONE_ADD_CONTACT( $this->dependencies );
		new MC_EVERYONE_CONTACT_REMOVE( $this->dependencies );
		new MC_EVERYONE_USER_ADD_TAG( $this->dependencies );
		new MC_EVERYONE_USER_REMOVE_TAG( $this->dependencies );
		new MC_EVERYONE_USER_ADD_NOTE( $this->dependencies );

		// Load campaign action.
		new CAMPAIGN_CREATEANDSEND( $this->dependencies );

		// Load triggers.
		new ANON_MAILCHIMP_CONTACT_ADDED( $this->dependencies );
		new ANON_MAILCHIMP_CONTACT_EMAIL_CHANGED( $this->dependencies );
		new ANON_MAILCHIMP_CONTACT_UNSUBSCRIBED( $this->dependencies );

		// Load the triggers only the platform delivers.
		new Mailchimp_Contact_Profile_Updated( $this->dependencies );
		new Mailchimp_Contact_Cleaned( $this->dependencies );
		new Mailchimp_Campaign_Sent_Or_Cancelled( $this->dependencies );
	}

	/**
	 * Is App connected: by the `/v2` sign-in, as before; without one, by the site's own `mailchimp` connection.
	 *
	 * @return bool
	 */
	public function is_app_connected() {
		try {
			$route = $this->helpers->route();
			if ( ! $route->has_local_token() ) {
				return null !== $route->connection();
			}

			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Register hooks: the take-over of the site's `/v2` sign-in, the events the platform delivers, the watched
	 * audiences and their move from the hand-pasted webhook, and the token hooks of the triggers.
	 *
	 * The `/v2` sign-in is kept after the take-over: Mailchimp signs in on `/v2` only and its tokens never expire, so
	 * the gate that would delete it ({@see Mailchimp_Local_Token}) is not registered.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// Takes the existing Mailchimp sign-in over, so it never signs in again.
		( new Mailchimp_Account_Adoption() )->register();

		// Turns the events the platform delivers into the triggers' hooks.
		( new Mailchimp_Event_Fanout() )->register();

		// Keeps the platform's watched audiences equal to the live triggers.
		( new Mailchimp_Trigger_Intent() )->register();

		// Reads which audiences moved from the hand-pasted webhook to the platform's delivery.
		( new Mailchimp_Trigger_Move() )->register();

		// Register trigger token hooks (legacy approach for backwards compatibility).
		$tokens = new Mailchimp_Tokens();
		$tokens->register_hooks( $this->helpers );
	}
}
