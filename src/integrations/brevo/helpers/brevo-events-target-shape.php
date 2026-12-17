<?php

namespace Uncanny_Automator\Integrations\Brevo;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A Brevo trigger target for the events that name no list (`contact_updated`,
 * `contact_deleted`, `hard_bounce`, `soft_bounce`, `spam`): one Brevo account,
 * `{schema_version: 1, account_id}` (Automator-Platform
 * `app/Integrations/Brevo/README.md`, "What a site saves").
 *
 * Drip's target has the same members; the registry canonicalizes through every
 * shape that takes a configuration, and both write a 24-hex account in the same
 * bytes. This shape takes the accounts Brevo's platform policy takes, which
 * Drip's narrower pattern refuses. A Drip target and a Brevo events target with
 * the same bytes are one configuration to the journal (the lead, 2026-12-07).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Brevo_Events_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'account_id' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When it is not a Brevo events target.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version'] || ! is_string( $values['account_id'] ) || 1 !== preg_match( Brevo_Target_Shape::ACCOUNT_PATTERN, $values['account_id'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'account_id'     => $values['account_id'],
		);
	}
}
