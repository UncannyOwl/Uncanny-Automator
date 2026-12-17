<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A Mailchimp trigger target: one audience, `{schema_version: 1, list_id}`
 * (the contract's section 3). Any other member or schema is refused, as the
 * platform refuses it.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Mailchimp_Target_Shape implements Trigger_Target_Shape {

	/** An audience id as the platform takes it. */
	const LIST_ID_PATTERN = '/\A[A-Za-z0-9]{1,32}\z/';

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'list_id' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When it is not a Mailchimp target.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version'] || ! is_string( $values['list_id'] ) || 1 !== preg_match( self::LIST_ID_PATTERN, $values['list_id'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'list_id'        => $values['list_id'],
		);
	}
}
