<?php

namespace Uncanny_Automator\Integrations\Integromat;

use Uncanny_Automator\Integration;

/**
 * Class Integromat_Integration
 *
 * Registers the Integromat integration and loads its send-webhook action.
 *
 * @package Uncanny_Automator
 */
class Integromat_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->set_integration( 'INTEGROMAT' );
		$this->set_name( 'Integromat' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/integromat-icon.svg' );

		$this->set_plugin_file_path( 'uncanny-automator/uncanny-automator.php' );
		$this->set_developer_name( 'Make' );
		$this->set_integration_type( 'built-in' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration's action.
	 *
	 * @return void
	 */
	protected function load() {
		new INTEGROMAT_SENDWEBHOOK();
	}
}
