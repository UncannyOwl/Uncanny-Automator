<?php

namespace Uncanny_Automator;

/**
 * Class Add_WpFusion_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Wf_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Wf_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'WF' );
		$this->set_name( 'WP Fusion' );
		$this->set_icon( 'wp-fusion-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		// Both editions satisfy plugin_active(), which gates on
		// class_exists( 'WP_Fusion_Lite' ) || class_exists( 'WP_Fusion' ).
		$this->set_plugin_file_path( 'wp-fusion-lite/wp-fusion-lite.php' );
		$this->set_plugin_variations( array( 'wp-fusion/wp-fusion.php' ) );

		$this->set_developer_name( 'Very Good Plugins' );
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
			array( 'class' => 'WP_Fusion_Lite' ),
			array( 'class' => 'WP_Fusion' )
		);
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
