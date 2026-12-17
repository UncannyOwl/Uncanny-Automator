<?php

namespace Uncanny_Automator\Integrations\Ifttt;

use Uncanny_Automator\Integration;

/**
 * Class Ifttt_Integration
 *
 * Registers the IFTTT integration and loads its send-webhook action.
 *
 * @package Uncanny_Automator
 */
class Ifttt_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->set_integration( 'IFTTT' );
		$this->set_name( 'IFTTT' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/ifttt-icon.svg' );

		$this->set_plugin_file_path( 'uncanny-automator/uncanny-automator.php' );
		$this->set_developer_name( 'IFTTT' );
		$this->set_integration_type( 'built-in' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration's action.
	 *
	 * @return void
	 */
	protected function load() {
		new IFTTT_SENDWEBHOOK();
	}
}
