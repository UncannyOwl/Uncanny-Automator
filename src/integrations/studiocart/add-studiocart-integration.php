<?php

namespace Uncanny_Automator;

/**
 * Add Studiocart Integration
 */
class Add_Studiocart_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Divi_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 * Set up integration
	 */
	protected function setup() {
		$this->set_integration( 'STUDIOCART' );
		$this->set_name( 'Studiocart' );
		$this->set_icon( 'studiocart-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'studiocart/studiocart.php' );

		$this->set_developer_name( 'Studiocart' );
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
		return Integration_Dependency::any_of( array( 'class' => 'NCS_Cart' ) );
	}

	/**
	 * Check if Studiocart is active
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
