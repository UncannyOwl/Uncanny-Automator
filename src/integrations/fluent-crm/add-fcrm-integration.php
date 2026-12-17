<?php

namespace Uncanny_Automator;

/**
 * Class Add_Wpff_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Fcrm_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Fcrm_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}

	/**
	 *
	 */
	protected function setup() {
		$this->set_integration( 'FCRM' );
		$this->set_name( 'FluentCRM' );
		$this->set_icon( 'fluent-crm-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'fluent-crm/fluent-crm.php' );

		$this->set_developer_name( 'WP Fluent Forms' );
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
		return Integration_Dependency::any_of( array( 'constant' => 'FLUENTCRM' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
