<?php

namespace Uncanny_Automator\Integrations\Pabbly_Connect;

use Uncanny_Automator\Integration;

/**
 * Class Pabbly_Connect_Integration
 *
 * Registers the Pabbly Connect integration and loads its send-webhook action.
 *
 * @package Uncanny_Automator
 */
class Pabbly_Connect_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->set_integration( 'PABBLYCONNECT' );
		$this->set_name( 'Pabbly Connect' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/pabbly-icon.svg' );

		$this->set_plugin_file_path( 'uncanny-automator/uncanny-automator.php' );
		$this->set_developer_name( 'Pabbly' );
		$this->set_integration_type( 'built-in' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration's action.
	 *
	 * @return void
	 */
	protected function load() {
		new PABBLYCONNECT_SENDWEBHOOK();
	}
}
