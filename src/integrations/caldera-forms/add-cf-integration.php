<?php

namespace Uncanny_Automator;

/**
 * Class Add_Cf_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Cf_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Cf_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'CF' );
		$this->set_name( 'Caldera Forms' );
		$this->set_icon( 'caldera-forms-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'caldera-forms/caldera-core.php' );

		$this->set_developer_name( 'CalderaWP' );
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
		return Integration_Dependency::any_of( array( 'class' => 'Caldera_Forms' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
