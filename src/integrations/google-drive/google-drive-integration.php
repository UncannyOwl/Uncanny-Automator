<?php
/**
 * Google Drive Integration
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App_Integrations\App_Integration;
use Uncanny_Automator\Services\Recipe\Action\Token\Readable_Field_Values;

/**
 * Class Google_Drive_Integration
 *
 * Google Drive on the Automator App Platform's `/v3/google-drive` routes. The
 * site holds no Google token: the platform keeps the Google account, which
 * Google Drive shares with Google Docs, Slides and Forms, and the account
 * reaches only the files picked on a settings page or made by a recipe
 * (`drive.file`).
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Integration extends App_Integration {

	/**
	 * Get the integration configuration.
	 *
	 * The platform's slug for the app is `google_drive`; its routes live under
	 * `v3/google-drive`.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'GOOGLE_DRIVE',
			'name'          => 'Google Drive',
			'api_endpoint'  => 'v3/google-drive',
			'settings_id'   => 'google-drive',
			'platform_slug' => 'google_drive',
		);
	}

	/**
	 * Setup the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new Google_Drive_App_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/google-drive-icon.svg' );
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
		( new Readable_Field_Values( 'GOOGLE_DRIVE' ) )->register_hooks();
	}

	/**
	 * Load the integration components.
	 *
	 * @return void
	 */
	public function load() {
		$this->load_shared_hooks();

		new Google_Drive_Settings( $this->dependencies, $this->get_settings_config() );

		new Google_Drive_Upload_File( $this->dependencies );
		new Google_Drive_Create_Folder( $this->dependencies );
		new Google_Drive_Create_File( $this->dependencies );
		new Google_Drive_Copy_File( $this->dependencies );
		new Google_Drive_Move_Item( $this->dependencies );
		new Google_Drive_Get_Share_Link( $this->dependencies );
		new Google_Drive_Share_Item( $this->dependencies );
		new Google_Drive_Trash_Item( $this->dependencies );
		new Google_Drive_Export_File( $this->dependencies );
		new Google_Drive_Delete_Item( $this->dependencies );
		new Google_Drive_Update_Access( $this->dependencies );
		new Google_Drive_Remove_Access( $this->dependencies );
		new Google_Drive_Restore_Item( $this->dependencies );
		new Google_Drive_Get_Item_Details( $this->dependencies );

		// File triggers.
		new Google_Drive_File_Updated( $this->dependencies );
		new Google_Drive_File_Renamed( $this->dependencies );
		new Google_Drive_File_Moved( $this->dependencies );
		new Google_Drive_File_Deleted( $this->dependencies );
		new Google_Drive_File_Restored( $this->dependencies );
		new Google_Drive_File_Unavailable( $this->dependencies );
		new Google_Drive_File_Created( $this->dependencies );
		new Google_Drive_File_Added( $this->dependencies );
	}

	/**
	 * Register hooks: turns each file event the platform delivers into its
	 * trigger's hook, and keeps the platform's list of watched files and
	 * folders equal to the live file triggers.
	 *
	 * @return void
	 */
	protected function register_hooks() {
		( new Google_Drive_Event_Fanout() )->register();
		( new Google_Drive_Trigger_Intent() )->register();
	}

	/**
	 * Whether the site holds a Google Drive connection: a stored connection id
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
