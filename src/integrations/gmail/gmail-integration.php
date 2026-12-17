<?php
/**
 * Gmail Integration
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Gmail;

use Uncanny_Automator\App_Integrations\App_Integration;
use Uncanny_Automator\Services\Recipe\Action\Token\Readable_Field_Values;

/**
 * Class Gmail_Integration
 *
 * Gmail on the Automator App Platform's `/v3/gmail` routes. The platform keeps
 * the Google account and its tokens; the site holds only the connection. Gmail
 * has a sign-in of its own, apart from the Google account Drive, Docs, Slides
 * and Forms share, and it may only send (`gmail.send`): it reads no mailbox.
 *
 * @package Uncanny_Automator\Integrations\Gmail
 *
 * @since 8.3.0
 */
class Gmail_Integration extends App_Integration {

	/**
	 * Get the integration configuration.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'  => 'GMAIL',
			'name'         => 'Gmail',
			'api_endpoint' => 'v3/gmail',
			'settings_id'  => 'gmail',
		);
	}

	/**
	 * Setup the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new Gmail_App_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/gmail-icon.svg' );
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'Google' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Hooks a run needs whichever parts load: the actions' field tokens read
	 * as the names the builder saved. A targeted run calls this and skips load().
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	protected function load_shared_hooks() {
		( new Readable_Field_Values( 'GMAIL' ) )->register_hooks();
	}

	/**
	 * Load the integration components.
	 *
	 * @return void
	 */
	public function load() {
		$this->load_shared_hooks();

		new Gmail_Settings( $this->dependencies, $this->get_settings_config() );

		new Gmail_Send_Email( $this->dependencies );
	}

	/**
	 * Whether Gmail is connected: the site holds a default `/v3` connection.
	 *
	 * @return bool
	 */
	protected function is_app_connected() {
		try {
			$credentials = $this->helpers->get_credentials();

			return ! empty( $credentials['connection_id'] );
		} catch ( \Exception $e ) {
			return false;
		}
	}
}
