<?php

namespace Uncanny_Automator\Integrations\Suremail;

use Uncanny_Automator\Integration;

/**
 * Class Suremail_Integration
 *
 * @package Uncanny_Automator
 */
class Suremail_Integration extends Integration {

	/**
	 * Integration setup.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Suremail_Helpers();

		$this->set_integration( 'SUREMAIL' );
		$this->set_name( 'SureMail' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/suremail-icon.svg' );

		// Identical in Pro: Pro's registration replaces Free's.
		$this->set_plugin_file_path( 'suremails/suremails.php' );
		$this->set_developer_name( 'SureMail' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * Run-time listeners.
	 *
	 * @return void
	 */
	public function load_shared_hooks() {
		Suremail_Email_Dispatcher::boot();
	}

	/**
	 * Load triggers.
	 *
	 * @return void
	 */
	public function load() {

		$this->load_shared_hooks();

		new Suremail_Email_Sent( $this->helpers );
		new Suremail_Email_Failed( $this->helpers );
		new Suremail_Email_Blocked( $this->helpers );
	}

	/**
	 * Check if SureMail is active.
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'SUREMAILS_VERSION' );
	}
}
