<?php

namespace Uncanny_Automator\Integrations\Integrately;

use Uncanny_Automator\Integration;

/**
 * Class Integrately_Integration
 *
 * Registers the Integrately integration and loads its send-webhook action.
 *
 * @package Uncanny_Automator
 */
class Integrately_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->set_integration( 'INTEGRATELY' );
		$this->set_name( 'Integrately' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/integrately-icon.svg' );

		$this->set_plugin_file_path( 'uncanny-automator/uncanny-automator.php' );
		$this->set_developer_name( 'Integrately' );
		$this->set_integration_type( 'built-in' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration's action.
	 *
	 * @return void
	 */
	protected function load() {
		new INTEGRATELY_SENDWEBHOOK();
	}
}
