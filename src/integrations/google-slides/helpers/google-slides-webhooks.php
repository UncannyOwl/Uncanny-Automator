<?php
/**
 * Google Slides Webhooks
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App_Integrations\Google_File_Webhooks;

/**
 * The Google Slides file triggers' switch. The platform delivers their events, so this only names Enable triggers.
 *
 * @since 8.3.0
 *
 * @property Google_Slides_App_Helpers $helpers
 */
class Google_Slides_Webhooks extends Google_File_Webhooks {

	/**
	 * The switch's option, named here so the helpers and the intent read the same literal.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->set_webhooks_enabled_option_name( 'automator_google_slides_triggers_enabled' );
	}
}
