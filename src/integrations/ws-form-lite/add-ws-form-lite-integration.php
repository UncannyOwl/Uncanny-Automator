<?php

namespace Uncanny_Automator;

/**
 * Class Add_Ws_Form_Lite_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Ws_Form_Lite_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Edd_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'WSFORMLITE' );
		$this->set_name( 'WS Form' );
		$this->set_icon( 'ws-form-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );

		$this->set_plugin_file_path( 'ws-form/ws-form.php' );
		$this->set_plugin_variations( array( 'ws-form-pro/ws-form.php' ) );
		$this->set_developer_name( 'WS Form' );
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
		return Integration_Dependency::any_of( array( 'class' => 'WS_Form' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}

}
