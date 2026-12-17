<?php
/**
 * A document is created in a folder in Google Docs
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App_Integrations\Google_File_Trigger;

/**
 * Class Google_Docs_Document_Created
 *
 * A document made in a watched folder or one of its subfolders. Automator sees only the Google Docs it
 * created or that were picked for it (the lead's decision 92). The platform delivers the event
 * (Google_Docs_Event_Fanout); Google_File_Trigger decides which recipes it belongs to and fills their tokens.
 *
 * @since 8.3.0
 *
 * @property Google_Docs_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 */
class Google_Docs_Document_Created extends Google_File_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_DOCS_DOCUMENT_CREATED', 'GOOGLE_DOCS' )
			->trigger_meta( 'FOLDER' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_docs_document_created', 10, 3 );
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
				esc_html_x( 'A document is created in {{a folder:%1$s}}', 'Google Docs', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A document is created in {{a folder}}', 'Google Docs', 'uncanny-automator' ) );
	}
}
