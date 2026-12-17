<?php

namespace Uncanny_Automator\Integrations\Aweber;

/**
 * Class Aweber_Integration
 *
 * @package Uncanny_Automator
 * @property Aweber_App_Helpers $helpers
 */
class Aweber_Integration extends \Uncanny_Automator\App_Integrations\App_Integration {

	/**
	 * Get the integration config.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'AWEBER',
			'name'          => 'AWeber',
			'api_endpoint'  => 'v2/aweber',
			'settings_id'   => 'aweber',
			'platform_slug' => 'aweber',
		);
	}

	/**
	 * Spin up the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$config = self::get_config();

		// Create helpers with config.
		$this->helpers = new Aweber_App_Helpers( $config );

		// Set icon URL.
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/aweber-icon.svg' );

		// Setup app integration with same config.
		$this->setup_app_integration( $config );

		$this->set_developer_name( 'AWeber' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration components.
	 *
	 * @return void
	 */
	public function load() {
		// Settings page.
		new Aweber_Settings( $this->dependencies, $this->get_settings_config() );

		// Actions.
		new AWEBER_SUBSCRIBER_ADD( $this->dependencies );
		new AWEBER_SUBSCRIBER_UPDATE( $this->dependencies );
		new AWEBER_SUBSCRIBER_TAG_ADD( $this->dependencies );

		// Triggers.
		new Aweber_Subscriber_Added_To_List( $this->dependencies );
		new Aweber_Subscriber_Unsubscribed_From_List( $this->dependencies );
	}

	/**
	 * Check if the app is connected: by the `/v2` tokens, as before; once the gate deleted them, or on a site that
	 * signed in on the platform, by the site's own `aweber` connection.
	 *
	 * @return bool
	 */
	protected function is_app_connected() {
		$route = $this->helpers->route();
		if ( $route->has_local_token() ) {
			return true;
		}

		return null !== $route->connection();
	}

	/**
	 * Register hooks: the deletion of the `/v2` tokens once AWeber is proven on `/v3`, the events the platform
	 * delivers, and the watched account.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// Deletes the local /v2 tokens once AWeber is proven on /v3.
		$this->helpers->local_token_retirement()->register();

		// Turns each AWeber event the platform delivers into its trigger's hook.
		( new Aweber_Event_Fanout() )->register();

		// Keeps the platform's list of watched AWeber accounts equal to the live triggers.
		( new Aweber_Trigger_Intent() )->register();

		// Refuses a typed list that is no list UUID, before it is saved or published.
		( new Aweber_Trigger_Save_Refusals() )->register();
	}
}
