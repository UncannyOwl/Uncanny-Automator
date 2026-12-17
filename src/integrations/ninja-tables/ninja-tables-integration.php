<?php

namespace Uncanny_Automator\Integrations\Ninja_Tables;

use Uncanny_Automator\Integration;

/**
 * Class Ninja_Tables_Integration
 *
 * @package Uncanny_Automator\Integrations\Ninja_Tables
 */
class Ninja_Tables_Integration extends Integration {

	/**
	 * Integration setup. Metadata only.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Ninja_Tables_Helpers();

		$this->set_integration( 'NINJA_TABLES' );
		$this->set_name( 'Ninja Tables' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/ninja-tables-icon.svg' );

		$this->set_plugin_file_path( 'ninja-tables/ninja-tables.php' );
		$this->set_developer_name( 'WPManageNinja LLC' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * Load the recipe parts.
	 *
	 * @return void
	 */
	protected function load() {

		new Ninja_Tables_Row_Added( $this->helpers );
		new Ninja_Tables_Row_Updated( $this->helpers );

		new Ninja_Tables_Add_Row( $this->helpers );
	}

	/**
	 * Is Ninja Tables active?
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'NINJA_TABLES_VERSION' );
	}
}
