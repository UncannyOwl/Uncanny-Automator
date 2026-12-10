<?php

namespace Uncanny_Automator\Integrations\Bit_Form;

use Uncanny_Automator\Integration;

/**
 * Class Bit_Form_Integration
 *
 * @package Uncanny_Automator\Integrations\Bit_Form
 */
class Bit_Form_Integration extends Integration {

	/**
	 * Integration setup. Metadata only.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Bit_Form_Helpers();

		$this->set_integration( 'BIT_FORM' );
		$this->set_name( 'Bit Form' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/bit-form-icon.svg' );

		$this->set_plugin_file_path( 'bit-form/bitforms.php' );
		$this->set_developer_name( 'Contact Form Builder - Bit Form' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
		$this->set_plugin_required( 'bit-form/bitforms.php' );
	}

	/**
	 * Run-time listeners. In full-load mode the framework calls only load(),
	 * which calls this first.
	 *
	 * @return void
	 */
	protected function load_shared_hooks() {
		Bit_Form_Entry_Dispatcher::boot();
	}

	/**
	 * Load the recipe parts.
	 *
	 * @return void
	 */
	protected function load() {

		$this->load_shared_hooks();

		new Bit_Form_Form_Submitted( $this->helpers );
		new Bit_Form_User_Submits_Form( $this->helpers );

		new Bit_Form_Add_Note( $this->helpers );
	}

	/**
	 * Is Bit Form 3.4.0 or later active?
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'BITFORMS_VERSION' ) && self::supports_version( BITFORMS_VERSION );
	}

	/**
	 * Is this Bit Form release supported? The integration calls Bit Form's
	 * classes by their 3.4.0 names (`BitApps\BitForm\…`).
	 *
	 * @param mixed $version
	 *
	 * @return bool
	 */
	public static function supports_version( $version ) {
		return is_string( $version ) && version_compare( $version, '3.4.0', '>=' );
	}
}
