<?php

namespace Uncanny_Automator\Integrations\Drip;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A Drip trigger target: one Drip account, `{schema_version: 1, account_id}`
 * (Automator-Platform `b4bd63d38`, `app/Integrations/Drip/Triggers/DripTargetPolicy.php`).
 * The account always names itself: nothing stands for the connection's default.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Drip_Target_Shape implements Trigger_Target_Shape {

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
	 * @throws InvalidArgumentException When it is not a Drip target.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version'] || ! is_string( $values['account_id'] ) || 1 !== preg_match( Drip_Adoption_Context::ACCOUNT_ID_PATTERN, $values['account_id'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'account_id'     => $values['account_id'],
		);
	}
}
