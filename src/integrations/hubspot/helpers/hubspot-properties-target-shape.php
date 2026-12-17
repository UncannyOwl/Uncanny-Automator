<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A HubSpot target of one object's updated event: the connection's own HubSpot
 * account (its portal) and the properties whose changes fire it,
 * `{schema_version: 1, hubspot_id, {object}_properties}` (Automator-Platform
 * `PlatformHubSpotTargetConfiguration`). At least one property, each HubSpot's
 * internal name, kept sorted without repeats, as the platform reads it back. The
 * most one target lists is the listing's `properties_per_target`, which the
 * builder keeps to, never the shape: a shape also reads stored targets back.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
abstract class HubSpot_Properties_Target_Shape implements Trigger_Target_Shape {

	/**
	 * The configuration member that lists the properties, such as `deal_properties`.
	 *
	 * @return string
	 */
	abstract protected function member(): string;

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'hubspot_id', $this->member() );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When it is not a HubSpot target of this object's properties.
	 */
	public function canonical( array $values ): array {
		$properties = $values[ $this->member() ];
		if ( 1 !== $values['schema_version']
			|| ! is_string( $values['hubspot_id'] ) || 1 !== preg_match( HubSpot_Adoption_Context::PORTAL_ID_PATTERN, $values['hubspot_id'] )
			|| ! is_array( $properties ) || array() === $properties || array_values( $properties ) !== $properties ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		$read = HubSpot_Timed_Watch::properties( $properties );
		if ( $read['invalid'] ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'hubspot_id'     => $values['hubspot_id'],
			$this->member()  => $read['names'],
		);
	}
}
