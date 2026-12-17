<?php

namespace Uncanny_Automator\Integrations\Academy_Lms;

use Uncanny_Automator\Integration;

/**
 * Class Academy_Lms_Integration
 *
 * @package Uncanny_Automator
 */
class Academy_Lms_Integration extends Integration {

	/**
	 * Integration setup.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Academy_Lms_Helpers();

		$this->set_integration( 'ACADEMY_LMS' );
		$this->set_name( 'Academy LMS' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/academy-lms-icon.svg' );

		// Identical in Pro: Pro's registration replaces Free's.
		$this->set_plugin_file_path( 'academy/academy.php' );
		$this->set_developer_name( 'Academy LMS' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * Load triggers and actions.
	 *
	 * @return void
	 */
	public function load() {

		// Triggers.
		new Academy_Lms_User_Enrolls_Course( $this->helpers );
		new Academy_Lms_User_Completes_Course( $this->helpers );
		new Academy_Lms_User_Completes_Lesson( $this->helpers );
		new Academy_Lms_User_Passes_Quiz( $this->helpers );
		new Academy_Lms_User_Fails_Quiz( $this->helpers );

		// Actions.
		new Academy_Lms_Enroll_User( $this->helpers );
	}

	/**
	 * Check if Academy LMS is active.
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'ACADEMY_VERSION' );
	}
}
