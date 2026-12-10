<?php

namespace Uncanny_Automator\Integrations\Backwpup;

use Uncanny_Automator\Integration;

/**
 * Class Backwpup_Integration
 *
 * @package Uncanny_Automator
 */
class Backwpup_Integration extends Integration {

	/**
	 * Integration setup.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new Backwpup_Helpers();

		$this->set_integration( 'BACKWPUP' );
		$this->set_name( 'BackWPup' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/backwpup-icon.svg' );

		$this->set_plugin_file_path( 'backwpup/backwpup.php' );
		$this->set_developer_name( 'BackWPup – WordPress Backup & Restore Plugin' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * The end-of-run dispatcher listens whenever a BackWPup recipe is live; Pro's
	 * "is cancelled" trigger rides it too.
	 *
	 * @return void
	 */
	protected function load_shared_hooks() {
		Job_End_Dispatcher::boot();
	}

	/**
	 * Load triggers and actions.
	 *
	 * @return void
	 */
	protected function load() {

		$this->load_shared_hooks();

		new Backwpup_Job_Completed( $this->helpers );
		new Backwpup_Job_Failed( $this->helpers );

		new Backwpup_Run_Job( $this->helpers );
	}

	/**
	 * Is BackWPup 5.7.6 or later active?
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'BACKWPUP_PLUGIN_LOADED' ) && class_exists( '\BackWPup' ) && self::supports_version( \BackWPup::get_plugin_data( 'Version' ) );
	}

	/**
	 * Is this BackWPup release supported? 5.7.6 is the oldest release the
	 * integration was read against.
	 *
	 * @param mixed $version
	 *
	 * @return bool
	 */
	public static function supports_version( $version ) {
		return is_string( $version ) && version_compare( $version, '5.7.6', '>=' );
	}
}
