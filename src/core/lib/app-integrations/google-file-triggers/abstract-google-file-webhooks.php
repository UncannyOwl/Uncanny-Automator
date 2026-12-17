<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Local_Site_Status;

/**
 * Class Google_File_Webhooks
 *
 * The file triggers' switch of a Google file app (Drive, Docs, Slides). The Automator platform watches the files and
 * posts each event to the site's platform receiver, so the app has no webhook route of its own; each app's subclass
 * only names the option Enable triggers is stored in.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class Google_File_Webhooks extends App_Webhooks {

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
