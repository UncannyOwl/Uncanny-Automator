<?php
namespace Uncanny_Automator;

/**
 * Class Add_Ameliabooking_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Ameliabooking_Integration {

	use Recipe\Integrations;

	/**
	 * Add_Integration constructor.
	 */
	public function __construct() {
		$this->setup();
	}


	/**
	 * Integration Set-up.
	 */
	protected function setup() {
		$this->set_integration( 'AMELIABOOKING' );
		$this->set_name( 'Amelia' );
		$this->set_icon( __DIR__ . '/img/amelia-icon.svg' );

		$this->set_plugin_file_path( 'ameliabooking/ameliabooking.php' );
		$this->set_developer_name( 'TMS' );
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
		return Integration_Dependency::any_of( array( 'class' => '\AmeliaBooking\Plugin' ) );
	}

	/**
	 * Explicitly return true because its a 3rd-party plugin.
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}

}
