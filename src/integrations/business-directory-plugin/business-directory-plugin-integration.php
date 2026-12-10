<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use Uncanny_Automator\Integration;

/**
 * Class Business_Directory_Plugin_Integration
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 */
class Business_Directory_Plugin_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Business_Directory_Plugin_Helpers();

		$this->set_integration( 'BUSINESS_DIRECTORY' );
		$this->set_name( 'Business Directory Plugin' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/business-directory-plugin-icon.svg' );

		// Identical in Pro (R19).
		$this->set_plugin_file_path( 'business-directory-plugin/business-directory-plugin.php' );
		$this->set_developer_name( 'Business Directory Team' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * Load triggers and actions.
	 *
	 * @return void
	 */
	public function load() {

		// Triggers.
		new Business_Directory_Listing_Submitted( $this->helpers );
		new Business_Directory_Listing_Edited( $this->helpers );
		new Business_Directory_Listing_Status_Changed( $this->helpers );
		new Business_Directory_Payment_Completed( $this->helpers );

		// Actions.
		new Business_Directory_Create_Listing( $this->helpers );
		new Business_Directory_Update_Listing( $this->helpers );
		new Business_Directory_Set_Listing_Status( $this->helpers );
	}

	/**
	 * Only load this integration when Business Directory Plugin is active.
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'WPBDP_VERSION' );
	}
}
