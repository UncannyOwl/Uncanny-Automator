<?php

namespace Uncanny_Automator;

/**
 * Class Add_Cf7_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Cf7_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Cf7_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'CF7' );
		$this->set_name( 'Contact Form 7' );
		$this->set_icon( 'contact-form-7-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'contact-form-7/wp-contact-form-7.php' );

		$this->set_developer_name( 'Takayuki Miyoshi' );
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
		return Integration_Dependency::any_of( array( 'class' => 'WPCF7' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
