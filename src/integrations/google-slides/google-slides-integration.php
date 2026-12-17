<?php
/**
 * Google Slides Integration
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App_Integrations\App_Integration;
use Uncanny_Automator\Services\Recipe\Action\Token\Readable_Field_Values;

/**
 * Class Google_Slides_Integration
 *
 * Google Slides on the Automator App Platform's `/v3/google-slides` routes. The
 * site holds no Google token: the platform keeps the Google account, which
 * Google Slides shares with Google Drive, Docs and Forms, and the account
 * reaches only the presentations picked on a settings page or made by a recipe
 * (`drive.file`).
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Integration extends App_Integration {

	/**
	 * Get the integration configuration.
	 *
	 * The platform's slug for the app is `google_slides`; its routes live under
	 * `v3/google-slides`.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'GOOGLE_SLIDES',
			'name'          => 'Google Slides',
			'api_endpoint'  => 'v3/google-slides',
			'settings_id'   => 'google-slides',
			'platform_slug' => 'google_slides',
		);
	}

	/**
	 * Setup the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new Google_Slides_App_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/google-slides-icon.svg' );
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
		( new Readable_Field_Values( 'GOOGLE_SLIDES' ) )->register_hooks();
	}

	/**
	 * Load the integration components.
	 *
	 * @return void
	 */
	public function load() {
		$this->load_shared_hooks();

		new Google_Slides_Settings( $this->dependencies, $this->get_settings_config() );

		new Google_Slides_Create_From_Template( $this->dependencies );
		new Google_Slides_Replace_Text( $this->dependencies );
		new Google_Slides_Export_Presentation( $this->dependencies );
		new Google_Slides_Create_Presentation( $this->dependencies );
		new Google_Slides_Add_Slide( $this->dependencies );
		new Google_Slides_Insert_Image( $this->dependencies );
		new Google_Slides_Rename_Presentation( $this->dependencies );
		new Google_Slides_Delete_Slide( $this->dependencies );

		// File triggers.
		new Google_Slides_Presentation_Updated( $this->dependencies );
		new Google_Slides_Presentation_Renamed( $this->dependencies );
		new Google_Slides_Presentation_Moved( $this->dependencies );
		new Google_Slides_Presentation_Deleted( $this->dependencies );
		new Google_Slides_Presentation_Restored( $this->dependencies );
		new Google_Slides_Presentation_Unavailable( $this->dependencies );
		new Google_Slides_Presentation_Created( $this->dependencies );
		new Google_Slides_Presentation_Added( $this->dependencies );
	}

	/**
	 * Register hooks: turns each file event the platform delivers into its
	 * trigger's hook, and keeps the platform's list of watched presentations and
	 * folders equal to the live file triggers.
	 *
	 * @return void
	 */
	protected function register_hooks() {
		( new Google_Slides_Event_Fanout() )->register();
		( new Google_Slides_Trigger_Intent() )->register();
	}

	/**
	 * Whether the site holds a Google Slides connection: a stored connection id
	 * is a row the platform knows.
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
