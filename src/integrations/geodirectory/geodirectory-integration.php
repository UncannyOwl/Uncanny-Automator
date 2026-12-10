<?php

namespace Uncanny_Automator\Integrations\Geodirectory;

use Uncanny_Automator\Integration;

/**
 * Class Geodirectory_Integration
 *
 * Free half of the GeoDirectory integration.
 *
 * @package Uncanny_Automator\Integrations\Geodirectory
 */
class Geodirectory_Integration extends Integration {

	/**
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Geodirectory_Helpers();

		$this->set_integration( 'GEODIRECTORY' );
		$this->set_name( 'GeoDirectory' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/geodirectory-icon.svg' );

		$this->set_plugin_file_path( 'geodirectory/geodirectory.php' );
		$this->set_developer_name( 'AyeCode - WP Business Directory Plugins' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'GEODIRECTORY_VERSION' );
	}

	/**
	 * @return void
	 */
	protected function load_shared_hooks() {
		Geodirectory_Review_Dispatcher::boot();
	}

	/**
	 * @return void
	 */
	protected function load() {

		$this->load_shared_hooks();

		new Geodirectory_User_Publishes_Listing( $this->helpers );
		new Geodirectory_User_Submits_Review( $this->helpers );
		new Geodirectory_Review_Submitted( $this->helpers );
	}
}
