<?php
/**
 * A file shared by someone else is no longer available in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App_Integrations\Google_File_Trigger;

/**
 * Class Google_Drive_File_Unavailable
 *
 * The connected account can no longer see a file it does not own: its access was removed, or the file was deleted. Google does not say which. The platform delivers the event
 * (Google_Drive_Event_Fanout); Google_File_Trigger decides which recipes it
 * belongs to and fills their tokens.
 *
 * @since 8.3.0
 *
 * @property Google_Drive_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 */
class Google_Drive_File_Unavailable extends Google_File_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_DRIVE_FILE_UNAVAILABLE', 'GOOGLE_DRIVE' )
			->trigger_meta( 'FILE' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_drive_file_unavailable', 10, 3 );
	}

	/**
	 * Setup the trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the File field */
				esc_html_x( '{{A file:%1$s}} shared by someone else is no longer available', 'Google Drive', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( '{{A file}} shared by someone else is no longer available', 'Google Drive', 'uncanny-automator' ) );
	}
}
