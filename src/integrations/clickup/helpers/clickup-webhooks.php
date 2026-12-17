<?php
/**
 * ClickUp Webhooks
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Local_Site_Status;
use Uncanny_Automator\App_Integrations\App_Webhooks;

/**
 * The ClickUp triggers' switch. The Automator platform holds one ClickUp hook
 * per watched Workspace and posts each change this site watches to its
 * platform receiver, so ClickUp has no webhook route of its own; this class
 * only names and reads Enable triggers.
 *
 * @since 8.3.0
 *
 * @property ClickUp_App_Helpers $helpers
 */
class ClickUp_Webhooks extends App_Webhooks {

	/**
	 * The switch's option, named here so the triggers' helpers read the same literal.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->set_webhooks_enabled_option_name( ClickUp_App_Helpers::TRIGGERS_OPTION );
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
	 * The platform delivers these triggers.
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
