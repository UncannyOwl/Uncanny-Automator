<?php
/**
 * Google Docs Integration
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App_Integrations\App_Integration;
use Uncanny_Automator\Services\Recipe\Action\Token\Readable_Field_Values;

/**
 * Class Google_Docs_Integration
 *
 * Google Docs on the Automator App Platform's `/v3/google-docs` routes. The
 * site holds no Google token: the platform keeps the Google account, which
 * Google Docs shares with Google Drive, Slides and Forms, and the account
 * reaches only the files picked on a settings page or made by a recipe
 * (`drive.file`).
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Integration extends App_Integration {

	/**
	 * Get the integration configuration.
	 *
	 * The platform's slug for the app is `google_docs`; its routes live under
	 * `v3/google-docs`.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'GOOGLE_DOCS',
			'name'          => 'Google Docs',
			'api_endpoint'  => 'v3/google-docs',
			'settings_id'   => 'google-docs',
			'platform_slug' => 'google_docs',
		);
	}

	/**
	 * Setup the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new Google_Docs_App_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/google-docs-icon.svg' );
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
		( new Readable_Field_Values( 'GOOGLE_DOCS' ) )->register_hooks();
	}

	/**
	 * Load the integration components.
	 *
	 * @return void
	 */
	public function load() {
		$this->load_shared_hooks();

		new Google_Docs_Settings( $this->dependencies, $this->get_settings_config() );

		new Google_Docs_Create_Document( $this->dependencies );
		new Google_Docs_Create_From_Template( $this->dependencies );
		new Google_Docs_Add_Text( $this->dependencies );
		new Google_Docs_Replace_Text( $this->dependencies );
		new Google_Docs_Export_Document( $this->dependencies );
		new Google_Docs_Update_Title( $this->dependencies );

		// File triggers.
		new Google_Docs_Document_Updated( $this->dependencies );
		new Google_Docs_Document_Renamed( $this->dependencies );
		new Google_Docs_Document_Moved( $this->dependencies );
		new Google_Docs_Document_Deleted( $this->dependencies );
		new Google_Docs_Document_Restored( $this->dependencies );
		new Google_Docs_Document_Unavailable( $this->dependencies );
		new Google_Docs_Document_Created( $this->dependencies );
		new Google_Docs_Document_Added( $this->dependencies );
	}

	/**
	 * Register hooks: turns each file event the platform delivers into its
	 * trigger's hook, and keeps the platform's list of watched documents and
	 * folders equal to the live file triggers.
	 *
	 * @return void
	 */
	protected function register_hooks() {
		( new Google_Docs_Event_Fanout() )->register();
		( new Google_Docs_Trigger_Intent() )->register();
	}

	/**
	 * Whether the site holds a Google Docs connection: a stored connection id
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
