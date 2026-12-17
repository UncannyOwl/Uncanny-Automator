<?php

namespace Uncanny_Automator\Integrations\Webhooks;

use Uncanny_Automator\Integration;

/**
 * Class Webhooks_Integration
 *
 * Registers the Webhooks integration and loads its "Send data to a webhook" and "Send raw JSON to a webhook" actions.
 *
 * @package Uncanny_Automator
 */
class Webhooks_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->set_integration( 'WEBHOOKS' );
		$this->set_name( 'Webhooks' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/webhooks-icon.svg' );

		$this->set_plugin_file_path( 'uncanny-automator/uncanny-automator.php' );
		$this->set_developer_name( 'Uncanny Automator' );
		$this->set_integration_type( 'built-in' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * Load the integration's actions.
	 *
	 * @return void
	 */
	protected function load() {
		new UOA_SENDWEBHOOK();
		new Send_Raw_Json_Webhook();
	}
}
