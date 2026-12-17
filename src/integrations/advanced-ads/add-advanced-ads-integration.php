<?php

namespace Uncanny_Automator;

/**
 * Class Add_Advanced_Ads_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Advanced_Ads_Integration {
	use Recipe\Integrations;

	/**
	 * Add_Advanced_Ads_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'ADVADS' );
		$this->set_name( 'Advanced Ads' );
		$this->set_icon( 'advanced-a-d-s-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'advanced-ads/advanced-ads.php' );

		$this->set_developer_name( 'Thomas Maier' );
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
		return Integration_Dependency::any_of( array( 'class' => 'Advanced_Ads' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
