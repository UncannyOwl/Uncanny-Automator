<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Company records are merged in the connected HubSpot account: the event names
 * the primary record, the merged ones and the new one, with the properties of
 * the record that remains. HubSpot's `company.merge`. An anonymous run: a
 * webhook about a record never binds a WordPress user. No field: the account is
 * the connection's own.
 *
 * Needs HubSpot's company permission, which a connection made before these
 * triggers lacks: the platform then tells the target it is stopped until
 * HubSpot is connected again (HubSpot_Watch_Status).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property HubSpot_App_Helpers $helpers
 */
class HubSpot_Company_Merged extends App_Trigger {

	use HubSpot_Record_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'HUBSPOT_COMPANY_MERGED', 'HUBSPOT' )
			->trigger_meta( 'HUBSPOT_COMPANY' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_hubspot_company_merged', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence( esc_html_x( 'A company is merged in HubSpot', 'HubSpot', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A company is merged in HubSpot', 'HubSpot', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'company.merge';
	}
}
