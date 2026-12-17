<?php
/**
 * Constant Contact Webhooks
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Local_Site_Status;
use Uncanny_Automator\App_Integrations\App_Webhooks;

/**
 * The Constant Contact trigger's switch. Constant Contact pushes nothing: the
 * Automator platform polls each watched account and posts each new contact this
 * site watches to its platform receiver, so there is no webhook route of the
 * app's own; this class only names and reads Enable triggers.
 *
 * @since 8.3.0
 *
 * @property Constant_Contact_App_Helpers $helpers
 */
class Constant_Contact_Webhooks extends App_Webhooks {

	/**
	 * The switch's option, named here so the trigger's helpers read the same literal.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->set_webhooks_enabled_option_name( 'automator_constant_contact_triggers_enabled' );
	}

	/**
	 * No route: events arrive through the platform receiver.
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
