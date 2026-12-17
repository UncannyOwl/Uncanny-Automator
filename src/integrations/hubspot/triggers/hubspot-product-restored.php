<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A deleted product is restored in the connected HubSpot account: the platform
 * delivers it with the product's properties read back. HubSpot's
 * `product.restore`. An anonymous run: a webhook about a record never binds a
 * WordPress user. No field: the account is the connection's own.
 *
 * Needs HubSpot's product permission, which a connection made before these
 * triggers lacks: the platform then tells the target it is stopped until
 * HubSpot is connected again (HubSpot_Watch_Status).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property HubSpot_App_Helpers $helpers
 */
class HubSpot_Product_Restored extends App_Trigger {

	use HubSpot_Record_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'HUBSPOT_PRODUCT_RESTORED', 'HUBSPOT' )
			->trigger_meta( 'HUBSPOT_PRODUCT' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_hubspot_product_restored', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence( esc_html_x( 'A product is restored in HubSpot', 'HubSpot', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A product is restored in HubSpot', 'HubSpot', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'product.restore';
	}
}
