<?php
/**
 * A file is added to a folder in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App_Integrations\Google_File_Trigger;

/**
 * Class Google_Drive_File_Added
 *
 * A file that was not in a watched folder or its subfolders before: moved in, or picked for Automator. It is never told as made. The platform delivers the event
 * (Google_Drive_Event_Fanout); Google_File_Trigger decides which recipes it
 * belongs to and fills their tokens.
 *
 * @since 8.3.0
 *
 * @property Google_Drive_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 */
class Google_Drive_File_Added extends Google_File_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_DRIVE_FILE_ADDED', 'GOOGLE_DRIVE' )
			->trigger_meta( 'FOLDER' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_drive_file_added', 10, 3 );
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
				/* translators: %1$s: the Folder field */
				esc_html_x( 'A file is added to {{a folder:%1$s}}', 'Google Drive', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A file is added to {{a folder}}', 'Google Drive', 'uncanny-automator' ) );
	}
}
