<?php

namespace Uncanny_Automator;

/**
 * Class Add_Pmp_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Pmp_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Pmp_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'PMP' );
		$this->set_name( 'Paid Memberships Pro' );
		$this->set_icon( 'paid-memberships-pro-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'paid-memberships-pro/paid-memberships-pro.php' );

		$this->set_developer_name( 'Paid Memberships Pro' );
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
		return Integration_Dependency::any_of( array( 'constant' => 'PMPRO_BASE_FILE' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
