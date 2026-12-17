<?php
/**
 * A presentation is renamed in Google Slides
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App_Integrations\Google_File_Trigger;

/**
 * Class Google_Slides_Presentation_Renamed
 *
 * A new name for a picked presentation, or for any presentation of a watched folder; its Previous name token
 * keeps the earlier one. The platform delivers the event (Google_Slides_Event_Fanout); Google_File_Trigger
 * decides which recipes it belongs to and fills their tokens.
 *
 * @since 8.3.0
 *
 * @property Google_Slides_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 */
class Google_Slides_Presentation_Renamed extends Google_File_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_SLIDES_PRESENTATION_RENAMED', 'GOOGLE_SLIDES' )
			->trigger_meta( 'FILE' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_slides_presentation_renamed', 10, 3 );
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
				/* translators: %1$s: the Presentation field */
				esc_html_x( '{{A presentation:%1$s}} is renamed', 'Google Slides', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( '{{A presentation}} is renamed', 'Google Slides', 'uncanny-automator' ) );
	}
}
