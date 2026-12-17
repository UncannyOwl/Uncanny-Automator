<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A deleted contact is restored in the connected HubSpot account: the platform
 * delivers it with the contact's properties read back. HubSpot's
 * `contact.restore`. An anonymous run: a webhook about a record never binds a
 * WordPress user. No field: the account is the connection's own.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property HubSpot_App_Helpers $helpers
 */
class HubSpot_Contact_Restored extends App_Trigger {

	use HubSpot_Record_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'HUBSPOT_CONTACT_RESTORED', 'HUBSPOT' )
			->trigger_meta( 'HUBSPOT_CONTACT' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_hubspot_contact_restored', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence( esc_html_x( 'A contact is restored in HubSpot', 'HubSpot', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A contact is restored in HubSpot', 'HubSpot', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'contact.restore';
	}
}
