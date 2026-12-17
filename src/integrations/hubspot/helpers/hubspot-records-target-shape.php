<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * The HubSpot target of every event but `contact.creation`: the connection's own
 * HubSpot account (its portal), `{schema_version: 1, hubspot_id}`
 * (Automator-Platform `app/Integrations/HubSpot/Triggers/HubSpotTargetPolicy.php`).
 * The import choice belongs to `contact.creation` alone, so a target without it
 * names none of that event; the platform refuses a portal that is not the
 * connection's.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Records_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'hubspot_id' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When it is not a HubSpot target.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version']
			|| ! is_string( $values['hubspot_id'] ) || 1 !== preg_match( HubSpot_Adoption_Context::PORTAL_ID_PATTERN, $values['hubspot_id'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'hubspot_id'     => $values['hubspot_id'],
		);
	}
}
