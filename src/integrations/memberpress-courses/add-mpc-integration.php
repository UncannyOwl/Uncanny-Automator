<?php

namespace Uncanny_Automator;

/**
 * Class Add_Mpc_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Mpc_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Mpc_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'MPC' );
		$this->set_name( 'MemberPress Courses' );
		$this->set_icon( 'memberpress-courses.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'memberpress-courses/main.php' );

		$this->set_developer_name( 'Caseproof' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'commercial' );
		$this->set_plugin_required( 'memberpress/memberpress.php' );
		$this->set_integration_required( 'MP' );
	}

	/**
	 * The plugin this integration needs, as data the loader reads without loading the integration.
	 *
	 * @since 8.3.0
	 *
	 * @return Integration_Dependency
	 */
	public static function dependency() {
		return Integration_Dependency::any_of(
			array(
				'plugin' => 'memberpress-courses/main.php',
				'class'  => 'MeprCtrlFactory',
			)
		);
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
