<?php

namespace Uncanny_Automator\Integrations\Aweber;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * An AWeber trigger target: the AWeber account the connection signed in to,
 * watched for a subscriber joining a list, `{schema_version: 1, account_id,
 * list_ids, confirmed_only}` (Automator-Platform
 * `PlatformAWeberTargetConfiguration`, `Triggers/AWeberTargetPolicy.php`).
 * `account_id` is the account's uuid; `list_ids` are AWeber list uuids (never
 * a list's integer id), each once, in byte order, none for every list; both
 * are kept in lower case. How many lists one target may name is the
 * platform's `lists_per_target`, which the target builder reads from the
 * listing; the shape keeps no figure, so a target saved under a higher one
 * still reads back. `confirmed_only` picks the one event:
 * true `subscriber.subscribed`, false `subscriber.added`.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Aweber_Target_Shape implements Trigger_Target_Shape {

	/** An AWeber uuid, the shape of an account's and a list's. */
	const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/';

	/**
	 * An AWeber uuid in lower case; '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public static function uuid( $value ) {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';

		return 1 === preg_match( self::UUID_PATTERN, $value ) ? $value : '';
	}

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'account_id', 'list_ids', 'confirmed_only' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When it is not an AWeber target.
	 */
	public function canonical( array $values ): array {
		$account = self::uuid( $values['account_id'] );
		$lists   = $values['list_ids'];

		if ( 1 !== $values['schema_version'] || '' === $account || ! is_bool( $values['confirmed_only'] )
			|| ! is_array( $lists ) || array_values( $lists ) !== $lists ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		$canonical = array();
		foreach ( $lists as $list ) {
			$uuid = self::uuid( $list );
			if ( '' === $uuid ) {
				throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
			}
			$canonical[ $uuid ] = $uuid;
		}

		$canonical = array_values( $canonical );
		sort( $canonical, SORT_STRING );

		return array(
			'schema_version' => 1,
			'account_id'     => $account,
			'list_ids'       => $canonical,
			'confirmed_only' => $values['confirmed_only'],
		);
	}
}
