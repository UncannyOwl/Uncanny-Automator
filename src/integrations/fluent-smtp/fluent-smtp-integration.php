<?php

namespace Uncanny_Automator\Integrations\Fluent_Smtp;

use Uncanny_Automator\Integration;

/**
 * Class Fluent_Smtp_Integration
 *
 * @package Uncanny_Automator\Integrations\Fluent_Smtp
 */
class Fluent_Smtp_Integration extends Integration {

	/**
	 * Integration setup.
	 *
	 * @return void
	 */
	protected function setup() {

		// Assigned here, never as a local in load(): targeted loading skips
		// load() entirely and injects this into each recipe part itself.
		$this->helpers = new Fluent_Smtp_Helpers();

		$this->set_integration( 'FLUENT_SMTP' );
		$this->set_name( 'FluentSMTP' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/fluent-smtp-icon.svg' );

		// Identical in Pro: Pro's registration replaces Free's.
		$this->set_plugin_file_path( 'fluent-smtp/fluent-smtp.php' );
		$this->set_developer_name( 'FluentSMTP & WPManageNinja Team' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * Run-time listeners. In full-load mode the framework calls only load(),
	 * which calls this first.
	 *
	 * @return void
	 */
	protected function load_shared_hooks() {
		Fluent_Smtp_Email_Failed_Dispatcher::boot();
	}

	/**
	 * Load triggers.
	 *
	 * @return void
	 */
	public function load() {

		$this->load_shared_hooks();

		new Fluent_Smtp_Email_Failed( $this->helpers );
	}

	/**
	 * Is FluentSMTP active?
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'FLUENTMAIL_PLUGIN_FILE' );
	}
}
