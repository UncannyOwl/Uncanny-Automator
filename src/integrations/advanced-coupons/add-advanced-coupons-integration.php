<?php

namespace Uncanny_Automator;

/**
 * Class Add_Advanced_Coupons_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Advanced_Coupons_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Advanced_Coupons constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 * Initial plugin setup method
	 */
	protected function setup() {
		$this->set_integration( 'ACFWC' );
		$this->set_name( 'Advanced Coupons' );
		$this->set_icon( 'advanced-coupons-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'advanced-coupons-for-woocommerce-free/advanced-coupons-for-woocommerce-free.php' );

		$this->set_developer_name( 'Josh Kohlbach' );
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
		return Integration_Dependency::any_of(
			array(
				'plugin' => 'advanced-coupons-for-woocommerce-free/advanced-coupons-for-woocommerce-free.php',
				'class'  => 'ACFWF',
			)
		);
	}

	/**
	 * Checks if parent plugin is active or not.
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}

}
