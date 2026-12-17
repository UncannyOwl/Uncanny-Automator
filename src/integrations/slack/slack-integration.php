<?php

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App_Integrations\App_Integration;
use Exception;

/**
 * Class Slack_Integration
 *
 * @package Uncanny_Automator
 */
class Slack_Integration extends App_Integration {

	/**
	 * Get the integration config.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'SLACK',       // Integration code.
			'name'          => 'Slack',       // Integration name.
			'api_endpoint'  => 'v2/slack',    // Automator API server endpoint; Slack_Route sends a signed-in site to `v3/slack`.
			'settings_id'   => 'slack-api',   // Settings ID ( Settings url / tab id ).
			'platform_slug' => 'slack',       // Slack's slug on the Automator App Platform.
		);
	}

	/**
	 * Spins up new integration.
	 *
	 * @return void
	 */
	protected function setup() {
		// Define helpers with common config values.
		$this->helpers = new Slack_App_Helpers( self::get_config() );

		// Set the icon URL.
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/slack-icon.svg' );

		// Finalize setup via the parent class with the common config.
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'Slack' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Bootstrap actions, triggers, settings page, etc.
	 *
	 * @return void
	 */
	public function load() {
		// Load settings page
		new Slack_Settings( $this->dependencies, $this->get_settings_config() );
		// Load actions
		new SLACK_CREATECHANNEL( $this->dependencies );
		new SLACK_ADDUSERTOCHANNEL( $this->dependencies );
		new SLACK_SENDDIRECTMESSAGE( $this->dependencies );
		new SLACK_SENDMESSAGE( $this->dependencies );

		// Triggers the platform delivers.
		new Slack_Message_Posted( $this->dependencies );
		new Slack_Message_Mention_Keyword( $this->dependencies );
		new Slack_Reaction_Added( $this->dependencies );
		new Slack_Person_Joined( $this->dependencies );
		new Slack_Channel_Joined( $this->dependencies );
		new Slack_File_Shared( $this->dependencies );
		new Slack_Channel_Created( $this->dependencies );
	}

	/**
	 * Check if app is connected: by the `/v2` bot token, as before; once the
	 * gate deleted it, by the site's own `slack` connection.
	 *
	 * @return bool
	 */
	protected function is_app_connected() {
		$route = $this->helpers->route();
		if ( ! $route->has_local_token() ) {
			return null !== $route->connection();
		}

		try {
			$this->helpers->get_credentials();
			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// Deletes the local /v2 bot token once Slack is proven on /v3.
		$this->helpers->local_token_retirement()->register();

		// Turns each Slack event the platform delivers into its trigger's hook.
		( new Slack_Event_Fanout() )->register();

		// Keeps the platform's list of watched channels equal to the live triggers and the listening switches.
		( new Slack_Trigger_Intent() )->register();

		// Refuses a trigger save that could never run with the listening switches as they are.
		( new Slack_Trigger_Save_Refusals() )->register();
	}
}
