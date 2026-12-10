<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

use Uncanny_Automator\Integration;

/**
 * Class Supportcandy_Integration
 *
 * SupportCandy has no Pro plugin: its paid tier is a set of add-ons, and every
 * item in Free and Pro runs on the base plugin.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 */
class Supportcandy_Integration extends Integration {

	/**
	 * Integration setup.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Supportcandy_Helpers();

		$this->set_integration( 'SUPPORTCANDY' );
		$this->set_name( 'SupportCandy' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/supportcandy-icon.svg' );

		// Identical in Pro (R19).
		$this->set_plugin_file_path( 'supportcandy/supportcandy.php' );
		$this->set_developer_name( 'SupportCandy' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'WPSC_VERSION' );
	}

	/**
	 * Load triggers and actions.
	 *
	 * @return void
	 */
	public function load() {

		new Supportcandy_Ticket_Created( $this->helpers );
		new Supportcandy_Ticket_Status_Changed( $this->helpers );
		new Supportcandy_Reply_Posted( $this->helpers );
		new Supportcandy_Ticket_Assigned( $this->helpers );
		new Supportcandy_Ticket_Priority_Changed( $this->helpers );

		new Supportcandy_Create_Ticket( $this->helpers );
		new Supportcandy_Add_Reply( $this->helpers );
	}
}
