<?php

namespace Uncanny_Automator\Integrations\Metform;

use Uncanny_Automator\Integration;

/**
 * Class Metform_Integration
 *
 * Free half of the MetForm integration.
 *
 * @package Uncanny_Automator\Integrations\Metform
 */
class Metform_Integration extends Integration {

	/**
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Metform_Helpers();

		$this->set_integration( 'METFORM' );
		$this->set_name( 'MetForm' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/metform-icon.svg' );

		$this->set_plugin_file_path( 'metform/metform.php' );
		$this->set_developer_name( 'Wpmet' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
		$this->declare_elementor();
	}

	/**
	 * MetForm below 4.3.3 runs only on Elementor; from 4.3.3 it has its own form
	 * builder. So Elementor is declared only for a loaded MetForm that needs it.
	 *
	 * @return void
	 */
	protected function declare_elementor() {

		if ( $this->helpers->plugin_ready() && $this->helpers->needs_elementor() ) {
			$this->set_plugin_required( 'elementor/elementor.php' );
			$this->set_integration_required( 'ELEM' );
		}
	}

	/**
	 * MetForm's main class exists on every version (4.2.0 defines no version
	 * constant). Below 4.3.3 MetForm registers nothing without Elementor 3.0.1 or
	 * later; from 4.3.3 it needs no Elementor.
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return $this->helpers->ready();
	}

	/**
	 * Run-time listeners. In full-load mode the framework calls only load(),
	 * which calls this first.
	 *
	 * @return void
	 */
	protected function load_shared_hooks() {
		Metform_Entry_Recorder::boot();
	}

	/**
	 * @return void
	 */
	protected function load() {

		$this->load_shared_hooks();

		new Metform_Form_Submitted( $this->helpers );
		new Metform_User_Submits_Form( $this->helpers );
	}
}
