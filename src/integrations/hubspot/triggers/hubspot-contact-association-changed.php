<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact is associated with another record, or unassociated from one, in the
 * connected HubSpot account: the event names the other record and the
 * association type, with the contact's properties while HubSpot still shows it.
 * HubSpot's `contact.association_change`. An anonymous run: a webhook about a
 * record never binds a WordPress user. No field: the account is the connection's
 * own.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property HubSpot_App_Helpers $helpers
 */
class HubSpot_Contact_Association_Changed extends App_Trigger {

	use HubSpot_Record_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'HUBSPOT_CONTACT_ASSOCIATION_CHANGED', 'HUBSPOT' )
			->trigger_meta( 'HUBSPOT_CONTACT' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_hubspot_contact_association_changed', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence( esc_html_x( "A contact's association is changed in HubSpot", 'HubSpot', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( "A contact's association is changed in HubSpot", 'HubSpot', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'contact.association_change';
	}
}
