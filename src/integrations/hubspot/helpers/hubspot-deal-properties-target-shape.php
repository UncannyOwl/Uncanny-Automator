<?php

namespace Uncanny_Automator\Integrations\HubSpot;

/**
 * The HubSpot target of `deal.updated`: `{schema_version: 1, hubspot_id, deal_properties}`.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Deal_Properties_Target_Shape extends HubSpot_Properties_Target_Shape {

	/**
	 * @return string
	 */
	protected function member(): string {
		return 'deal_properties';
	}
}
