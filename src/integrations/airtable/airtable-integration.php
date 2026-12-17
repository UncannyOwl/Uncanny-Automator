<?php

namespace Uncanny_Automator\Integrations\Airtable;

use Uncanny_Automator\Integration;

/**
 * Class Airtable_Integration
 *
 * Registers the Airtable integration and loads its send-webhook action.
 *
 * @package Uncanny_Automator
 */
class Airtable_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->set_integration( 'AIRTABLE' );
		$this->set_name( 'Airtable' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/airtable-icon.svg' );

		$this->set_plugin_file_path( 'uncanny-automator/uncanny-automator.php' );
		$this->set_developer_name( 'Airtable' );
		$this->set_integration_type( 'built-in' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load the integration's action.
	 *
	 * @return void
	 */
	protected function load() {
		new AIRTABLE_SENDWEBHOOK();
	}
}
