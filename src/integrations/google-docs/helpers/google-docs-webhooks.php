<?php
/**
 * Google Docs Webhooks
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App_Integrations\Google_File_Webhooks;

/**
 * The Google Docs file triggers' switch. The platform delivers their events, so this only names Enable triggers.
 *
 * @since 8.3.0
 *
 * @property Google_Docs_App_Helpers $helpers
 */
class Google_Docs_Webhooks extends Google_File_Webhooks {

	/**
	 * The switch's option, named here so the helpers and the intent read the same literal.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->set_webhooks_enabled_option_name( 'automator_google_docs_triggers_enabled' );
	}
}
