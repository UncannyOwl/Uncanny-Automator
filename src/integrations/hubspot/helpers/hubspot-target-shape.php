<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A HubSpot trigger target: the connection's own HubSpot account (its portal),
 * `{schema_version: 1, hubspot_id, imported_contacts}`, every member required
 * (Automator-Platform `app/Integrations/HubSpot/Triggers/HubSpotTargetPolicy.php`).
 * The platform refuses a portal that is not the connection's. `imported_contacts`
 * fires the trigger for a contact an import made too.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'hubspot_id', 'imported_contacts' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When it is not a HubSpot target.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version']
			|| ! is_string( $values['hubspot_id'] ) || 1 !== preg_match( HubSpot_Adoption_Context::PORTAL_ID_PATTERN, $values['hubspot_id'] )
			|| ! is_bool( $values['imported_contacts'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version'    => 1,
			'hubspot_id'        => $values['hubspot_id'],
			'imported_contacts' => $values['imported_contacts'],
		);
	}
}
