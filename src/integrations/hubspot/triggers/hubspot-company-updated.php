<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A property of a company the trigger names changes in the connected HubSpot
 * account: the platform finds the change by a timed read and delivers it with
 * the company's properties read back. An anonymous run.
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
class HubSpot_Company_Updated extends App_Trigger {

	use HubSpot_Updated_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'HUBSPOT_COMPANY_UPDATED', 'HUBSPOT' )
			->trigger_meta( 'HUBSPOT_COMPANY_PROPERTIES' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_hubspot_company_updated', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		/* translators: %1$s: The HubSpot properties the trigger watches. */
		$this->set_sentence( sprintf( esc_html_x( "A company's {{property:%1\$s}} is updated in HubSpot", 'HubSpot', 'uncanny-automator' ), $this->get_trigger_meta() ) );
		$this->set_readable_sentence( esc_html_x( "A company's {{property}} is updated in HubSpot", 'HubSpot', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'company.updated';
	}
}
