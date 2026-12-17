<?php

namespace Uncanny_Automator\Integrations\Konnectz_It;

use Uncanny_Automator\Integration;

/**
 * Class Konnectz_It_Integration
 *
 * Registers the KonnectzIT integration and loads its send-webhook action.
 *
 * @package Uncanny_Automator
 */
class Konnectz_It_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->set_integration( 'KONNECTZ_IT' );
		$this->set_name( 'KonnectzIT' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/konnectzit-icon.svg' );

		$this->set_plugin_file_path( 'uncanny-automator/uncanny-automator.php' );
		$this->set_developer_name( 'KonnectzIT' );
		$this->set_integration_type( 'built-in' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration's action.
	 *
	 * @return void
	 */
	protected function load() {
		new KONNECTZ_IT_SENDWEBHOOK();
	}
}
