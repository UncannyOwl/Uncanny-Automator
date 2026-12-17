<?php

namespace Uncanny_Automator;

/**
 * Class Add_Mp_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Mp_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Mp_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'MP' );
		$this->set_name( 'MemberPress' );
		$this->set_icon( 'memberpress-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'memberpress/memberpress.php' );

		$this->set_developer_name( 'Caseproof' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'commercial' );
	}

	/**
	 * The plugin this integration needs, as data the loader reads without loading the integration.
	 *
	 * @since 8.3.0
	 *
	 * @return Integration_Dependency
	 */
	public static function dependency() {
		return Integration_Dependency::any_of( array( 'class' => 'MeprCtrlFactory' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
