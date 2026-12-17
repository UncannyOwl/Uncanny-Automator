<?php

namespace Uncanny_Automator;

/**
 * Class Add_Bo_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Bo_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Bo_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'BO' );
		$this->set_name( 'BadgeOS' );
		$this->set_icon( 'badgeos-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'badgeos/badgeos.php' );

		$this->set_developer_name( 'BadgeOS' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * The plugin this integration needs, as data the loader reads without loading the integration.
	 *
	 * @since 8.3.0
	 *
	 * @return Integration_Dependency
	 */
	public static function dependency() {
		return Integration_Dependency::any_of( array( 'class' => 'BadgeOS' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
