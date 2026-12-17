<?php

namespace Uncanny_Automator;

/**
 * Class Add_Esaf_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Esaf_Integration {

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
		$this->set_integration( 'ESAF' );
		$this->set_name( 'Easy Affiliate' );
		$this->set_icon( 'easy-affiliate-icon.svg' );
		$this->set_icon_path( __DIR__ . '/img/' );
		$this->set_plugin_file_path( 'easy-affiliate/easy-affiliate.php' );

		$this->set_developer_name( 'Caseproof, LLC' );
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
		return Integration_Dependency::any_of( array( 'constant' => 'ESAF_PLUGIN_SLUG' ) );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}
}
