<?php

namespace Uncanny_Automator;

/**
 * Class Add_H5P_Integration
 *
 * @package Uncanny_Automator
 */
class Add_H5P_Integration {

	use Recipe\Integrations;

	/**
	 * Add_H5P_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'H5P' );
		$this->set_name( 'H5P' );
		$this->set_icon( 'h5p-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'h5p/h5p.php' );

		$this->set_developer_name( 'H5P' );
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
		return Integration_Dependency::any_of( array( 'class' => 'H5PCore' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
