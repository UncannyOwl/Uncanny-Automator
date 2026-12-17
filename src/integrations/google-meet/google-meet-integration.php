<?php
/**
 * Google Meet Integration
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\App_Integrations\App_Integration;
use Uncanny_Automator\Services\Recipe\Action\Token\Readable_Field_Values;

/**
 * Class Google_Meet_Integration
 *
 * Google Meet on the Automator App Platform's `/v3/google-meet` routes. The
 * platform keeps the Google account and its tokens; the site holds only the
 * connection. Google Meet has a sign-in of its own, apart from the Google
 * account Drive, Docs, Slides and Forms share, and its scopes reach only
 * meetings (`meetings.space.created`, `meetings.space.readonly`): no Drive, so
 * no recording or transcript.
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 *
 * @since 8.3.0
 */
class Google_Meet_Integration extends App_Integration {

	/**
	 * Get the integration configuration.
	 *
	 * The platform's slug for the app is `google_meet`; its routes live under
	 * `v3/google-meet`.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'GOOGLE_MEET',
			'name'          => 'Google Meet',
			'api_endpoint'  => 'v3/google-meet',
			'settings_id'   => 'google-meet',
			'platform_slug' => 'google_meet',
		);
	}

	/**
	 * Setup the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new Google_Meet_App_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/google-meet-icon.svg' );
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
		( new Readable_Field_Values( 'GOOGLE_MEET' ) )->register_hooks();
	}

	/**
	 * Load the integration components.
	 *
	 * @return void
	 */
	public function load() {
		$this->load_shared_hooks();

		new Google_Meet_Settings( $this->dependencies, $this->get_settings_config() );

		new Google_Meet_Create_Meeting( $this->dependencies );
		new Google_Meet_End_Meeting( $this->dependencies );
		new Google_Meet_Get_Attendees( $this->dependencies );

		// Triggers.
		new Google_Meet_Meeting_Started( $this->dependencies );
		new Google_Meet_Meeting_Ended( $this->dependencies );
		new Google_Meet_Participant_Joined( $this->dependencies );
		new Google_Meet_Participant_Left( $this->dependencies );
	}

	/**
	 * Register hooks: turns each Meet event the platform delivers into its
	 * trigger's hook, and keeps the platform's Meet subscriptions equal to the
	 * events the live Meet triggers wait for.
	 *
	 * @return void
	 */
	protected function register_hooks() {
		( new Google_Meet_Event_Fanout() )->register();
		( new Google_Meet_Trigger_Intent() )->register();
	}

	/**
	 * Whether Google Meet is connected: the site holds a default `/v3` connection.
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
