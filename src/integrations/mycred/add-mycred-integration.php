<?php

namespace Uncanny_Automator;

/**
 * Class Add_Mycred_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Mycred_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Mycred_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'MYCRED' );
		$this->set_name( 'myCred' );
		$this->set_icon( 'mycred-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'mycred/mycred.php' );

		$this->set_developer_name( 'myCred' );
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
		return Integration_Dependency::any_of( array( 'class' => 'myCRED_Core' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
