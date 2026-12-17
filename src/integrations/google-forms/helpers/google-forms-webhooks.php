<?php
/**
 * Google Forms Webhooks
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Local_Site_Status;
use Uncanny_Automator\App_Integrations\App_Webhooks;

/**
 * The response trigger's switch. The Automator platform reads each watched
 * form's responses and posts each new one to the site's platform receiver, so
 * Google Forms has no webhook route of its own; this class only names and
 * reads Enable triggers.
 *
 * @since 8.3.0
 *
 * @property Google_Forms_App_Helpers $helpers
 */
class Google_Forms_Webhooks extends App_Webhooks {

	/**
	 * The switch's option, named here so the trigger's helpers and the intent read the same literal.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->set_webhooks_enabled_option_name( 'automator_google_forms_triggers_enabled' );
	}

	/**
	 * No route: responses arrive through the platform receiver.
	 *
	 * @return bool
	 */
	public function should_register_webhooks() {
		return false;
	}

	/**
	 * The platform delivers this trigger.
	 *
	 * @return bool
	 */
	public function is_platform_delivered() {
		return true;
	}

	/**
	 * Off on a local site, whatever is stored: nothing reaches it there.
	 *
	 * @return bool
	 */
	public function get_webhooks_enabled_status() {
		if ( ( new Local_Site_Status() )->is_local() ) {
			return false;
		}

		return parent::get_webhooks_enabled_status();
	}
}
