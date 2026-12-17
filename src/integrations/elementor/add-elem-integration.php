<?php

namespace Uncanny_Automator;

/**
 * Class Add_Elem_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Elem_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Elem_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'ELEM' );
		$this->set_name( 'Elementor' );
		$this->set_icon( 'elementor-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'elementor-pro/elementor-pro.php' );

		$this->set_developer_name( 'Elementor' );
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
		return Integration_Dependency::any_of(
			array( 'constant' => 'ELEMENTOR_PRO_VERSION' ),
			array( 'constant' => 'ELEMENTOR_VERSION' )
		);
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
