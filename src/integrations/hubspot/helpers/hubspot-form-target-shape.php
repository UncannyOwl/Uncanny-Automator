<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * The HubSpot target of `form.submitted`: the connection's own HubSpot account
 * (its portal) and the form whose submissions fire it,
 * `{schema_version: 1, hubspot_id, form_id}` (Automator-Platform
 * `PlatformHubSpotTargetConfiguration`). The form is its GUID, kept in lower
 * case, as the platform reads it back.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Form_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'hubspot_id', 'form_id' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When it is not a HubSpot form target.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version']
			|| ! is_string( $values['hubspot_id'] ) || 1 !== preg_match( HubSpot_Adoption_Context::PORTAL_ID_PATTERN, $values['hubspot_id'] )
			|| ! is_string( $values['form_id'] ) || 1 !== preg_match( HubSpot_Timed_Watch::FORM_ID_PATTERN, $values['form_id'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'hubspot_id'     => $values['hubspot_id'],
			'form_id'        => strtolower( $values['form_id'] ),
		);
	}
}
