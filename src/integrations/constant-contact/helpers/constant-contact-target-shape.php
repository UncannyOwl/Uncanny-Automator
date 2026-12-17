<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A Constant Contact trigger target: the connection's own account and the lists
 * a new contact must be in, `{schema_version: 1, account_id, list_ids}`
 * (Automator-Platform `app/Integrations/ConstantContact/Triggers/ConstantContactTargetPolicy.php`).
 * `account_id` is the account's `encoded_account_id`; `list_ids` are Constant
 * Contact's list ids (text, as its lists call gives them), each once, in byte
 * order; none is every new contact. How many one target may name is the
 * platform's `lists_per_target`, which the target builder reads from the
 * listing; the shape keeps no figure, so a target saved under a higher one
 * still reads back.
 *
 * Brevo's target has the same members with numbers for lists; the registry
 * gives each configuration to the shape that takes it, and an empty list reads
 * the same in both.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Constant_Contact_Target_Shape implements Trigger_Target_Shape {

	/** An account id as the platform takes it (`ConstantContactGrantProof::ACCOUNT_ID`): printable, no spaces, at most 128 bytes. */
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
	 * @throws InvalidArgumentException When it is not a Constant Contact target.
	 */
	public function canonical( array $values ): array {
		$lists = $values['list_ids'];

		if ( 1 !== $values['schema_version']
			|| ! is_string( $values['account_id'] ) || 1 !== preg_match( self::ACCOUNT_PATTERN, $values['account_id'] )
			|| ! is_array( $lists ) || array_values( $lists ) !== $lists ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		foreach ( $lists as $list ) {
			if ( ! is_string( $list ) || 1 !== preg_match( Constant_Contact_App_Helpers::LIST_ID_PATTERN, $list ) ) {
				throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
			}
		}

		$lists = array_values( array_unique( $lists ) );
		sort( $lists, SORT_STRING );

		return array(
			'schema_version' => 1,
			'account_id'     => $values['account_id'],
			'list_ids'       => $lists,
		);
	}
}
