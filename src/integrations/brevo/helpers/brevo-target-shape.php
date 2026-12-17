<?php

namespace Uncanny_Automator\Integrations\Brevo;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A Brevo trigger target: one Brevo account and the lists it watches,
 * `{schema_version: 1, account_id, list_ids}` (Automator-Platform
 * `app/Integrations/Brevo/Triggers/BrevoTargetPolicy.php`). `list_ids` are
 * positive whole numbers, each once, ascending; none is every add. How many
 * one target may name is the platform's `lists_per_target`, which the target
 * builder reads from the listing; the shape keeps no figure, so a target saved
 * under a higher one still reads back.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Brevo_Target_Shape implements Trigger_Target_Shape {

	/** An account id as the platform takes it: printable, no spaces, at most 128 bytes. */
	const ACCOUNT_PATTERN = '/\A[\x21-\x7E]{1,128}\z/';

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'account_id', 'list_ids' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When it is not a Brevo target.
	 */
	public function canonical( array $values ): array {
		$lists = $values['list_ids'];

		if ( 1 !== $values['schema_version']
			|| ! is_string( $values['account_id'] ) || 1 !== preg_match( self::ACCOUNT_PATTERN, $values['account_id'] )
			|| ! is_array( $lists ) || array_values( $lists ) !== $lists ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		foreach ( $lists as $list ) {
			if ( ! is_int( $list ) || 1 > $list ) {
				throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
			}
		}

		$lists = array_values( array_unique( $lists ) );
		sort( $lists, SORT_NUMERIC );

		return array(
			'schema_version' => 1,
			'account_id'     => $values['account_id'],
			'list_ids'       => $lists,
		);
	}
}
