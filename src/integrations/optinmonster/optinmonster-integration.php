<?php

namespace Uncanny_Automator\Integrations\Optinmonster;

use Uncanny_Automator\Integration;

/**
 * Class Optinmonster_Integration
 *
 * Registers the OptinMonster integration, loads its "Show a campaign" action and puts the action's script on
 * the front end.
 *
 * The integration itself needs no plugin. "Show a campaign" states that it needs the OptinMonster plugin.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class Optinmonster_Integration extends Integration {

	/**
	 * Set up the integration.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Optinmonster_Helpers();

		$this->set_integration( 'OPTINMONSTER' );
		$this->set_name( 'OptinMonster' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/optinmonster-icon.svg' );

		$this->set_plugin_file_path( 'uncanny-automator/uncanny-automator.php' );
		$this->set_developer_name( 'OptinMonster' );
		$this->set_integration_type( 'built-in' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Run-time listeners: the action's front-end script. Called first from load(), and alone on a request
	 * that loads only the items its recipes need.
	 *
	 * @return void
	 */
	protected function load_shared_hooks() {
		add_action( 'wp_loaded', array( OPTINMONSTER_SHOW_CAMPAIGN::class, 'enqueue_script' ) );
	}

	/**
	 * Load the integration's action.
	 *
	 * @return void
	 */
	protected function load() {

		$this->load_shared_hooks();

		new OPTINMONSTER_SHOW_CAMPAIGN( $this->helpers );
	}
}
