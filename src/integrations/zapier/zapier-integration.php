<?php

namespace Uncanny_Automator\Integrations\Zapier;

use Uncanny_Automator\Integration;

/**
 * Class Zapier_Integration
 *
 * Registers the Zapier integration and loads its send-webhook action.
 *
 * @package Uncanny_Automator
 */
class Zapier_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->set_integration( 'ZAPIER' );
		$this->set_name( 'Zapier' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/zapier-icon.svg' );

		$this->set_plugin_file_path( 'uncanny-automator/uncanny-automator.php' );
		$this->set_developer_name( 'Zapier' );
		$this->set_integration_type( 'built-in' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration's action.
	 *
	 * @return void
	 */
	protected function load() {
		new ZAPIER_SENDWEBHOOK();
	}
}
