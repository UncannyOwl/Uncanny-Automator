<?php
/**
 * Google Drive Webhooks
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App_Integrations\Google_File_Webhooks;

/**
 * The Google Drive file triggers' switch. The platform delivers their events, so this only names Enable triggers.
 *
 * @since 8.3.0
 *
 * @property Google_Drive_App_Helpers $helpers
 */
class Google_Drive_Webhooks extends Google_File_Webhooks {

	/**
	 * The switch's option, named here so the helpers and the intent read the same literal.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->set_webhooks_enabled_option_name( 'automator_google_drive_triggers_enabled' );
	}
}
