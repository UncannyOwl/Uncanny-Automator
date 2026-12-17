<?php
/**
 * A presentation is created in a folder in Google Slides
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App_Integrations\Google_File_Trigger;

/**
 * Class Google_Slides_Presentation_Created
 *
 * A presentation made in a watched folder or one of its subfolders. Automator sees only the Slides
 * presentations it created or that were picked for it (the lead's decision 92). The platform delivers the
 * event (Google_Slides_Event_Fanout); Google_File_Trigger decides which recipes it belongs to and fills their
 * tokens.
 *
 * @since 8.3.0
 *
 * @property Google_Slides_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 */
class Google_Slides_Presentation_Created extends Google_File_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_SLIDES_PRESENTATION_CREATED', 'GOOGLE_SLIDES' )
			->trigger_meta( 'FOLDER' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_slides_presentation_created', 10, 3 );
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
				esc_html_x( 'A presentation is created in {{a folder:%1$s}}', 'Google Slides', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A presentation is created in {{a folder}}', 'Google Slides', 'uncanny-automator' ) );
	}
}
