<?php

namespace Uncanny_Automator;

/**
 * Class Add_WPCW_Integration
 * @package Uncanny_Automator
 */
class Add_WPCW_Integration {

	use Recipe\Integrations;

	/**
	 * Add_WPCW_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'WPCW' );
		$this->set_name( 'WP Courseware' );
		$this->set_icon( 'wp-courseware-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'wp-courseware/wp-courseware.php' );

		$this->set_developer_name( 'Fly Plugins' );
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
		return Integration_Dependency::any_of( array( 'class' => 'WPCW_Requirements' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
