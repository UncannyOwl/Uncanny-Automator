<?php

namespace Uncanny_Automator;

/**
 * Class Add_Wp_User_Manager_Integration
 * @package Uncanny_Automator
 */
class Add_Wp_User_Manager_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Wp_User_Manager_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'WPUSERMANAGER' );
		$this->set_name( 'WP User Manager' );
		$this->set_icon( 'wp-user-manager-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'wp-user-manager/wp-user-manager.php' );

		$this->set_developer_name( 'WP User Manager' );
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
		return Integration_Dependency::any_of( array( 'class' => 'WP_User_Manager' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
