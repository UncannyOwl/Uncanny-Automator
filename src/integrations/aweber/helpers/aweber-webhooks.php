<?php

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Local_Site_Status;
use Uncanny_Automator\App_Integrations\App_Webhooks;

/**
 * AWeber's Enable triggers switch, `automator_aweber_triggers_enabled`. AWeber
 * posts to the platform, which delivers to the site, so there is no route
 * here, and the switch reads off on a local site, which the platform can't
 * reach.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class Aweber_Webhooks extends App_Webhooks {

	/**
	 * @return void
	 */
	public function set_properties() {
		$this->set_webhooks_enabled_option_name( Aweber_App_Helpers::TRIGGERS_OPTION );
	}

	/**
	 * @return bool
	 */
	public function should_register_webhooks() {
		return false;
	}

	/**
	 * @return bool
	 */
	public function is_platform_delivered() {
		return true;
	}

	/**
	 * @return bool
	 */
	public function get_webhooks_enabled_status() {
		if ( ( new Local_Site_Status() )->is_local() ) {
			return false;
		}

		return parent::get_webhooks_enabled_status();
	}
}
