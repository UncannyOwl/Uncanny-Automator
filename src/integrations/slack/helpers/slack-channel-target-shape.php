<?php
/**
 * Slack Channel Target Shape
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A watched channel as the platform's `PlatformSlackTargetConfiguration`
 * takes it (kind `channel`), every member required, in its order:
 * schema 1, the kind, the channel (`C…` or `G…`), whether other apps' and
 * bots' messages fire, the keywords and the people (Slack user ids) a message
 * must hold or mention, whether a message that shares a file fires (the
 * lists empty and this false: every message), and whether the site receives
 * who posted, reacted or joined. The lists are kept as the platform keeps
 * them: deduplicated, in byte order; a keyword is text with no control
 * character. How many keywords and people one target may name, and how long a
 * keyword may be, are the platform's `keywords_per_target`,
 * `mentions_per_target` and `keyword_characters`, which the target builder
 * reads from the listing; the shape keeps no figure, so a target saved under a
 * higher one still reads back.
 *
 * @since 8.3.0
 */
final class Slack_Channel_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'kind', 'slack_id', 'bot_messages', 'keywords', 'mentions', 'file_shares', 'author_details' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When the platform would refuse the channel.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version'] || 'channel' !== $values['kind'] || ! is_string( $values['slack_id'] ) || 1 !== preg_match( '/\A[CG][A-Z0-9]{2,31}\z/', $values['slack_id'] )
			|| ! is_bool( $values['bot_messages'] ) || ! is_bool( $values['file_shares'] ) || ! is_bool( $values['author_details'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'kind'           => 'channel',
			'slack_id'       => $values['slack_id'],
			'bot_messages'   => $values['bot_messages'],
			'keywords'       => self::list_of( $values['keywords'], array( self::class, 'is_keyword' ) ),
			'mentions'       => self::list_of( $values['mentions'], array( self::class, 'is_person' ) ),
			'file_shares'    => $values['file_shares'],
			'author_details' => $values['author_details'],
		);
	}

	/**
	 * Whether the platform takes a keyword's text: more than spaces, UTF-8,
	 * with no control character. Its length is the target builder's to check
	 * against the listed `keyword_characters`.
	 *
	 * @param mixed $keyword The keyword.
	 *
	 * @return bool
	 */
	public static function is_keyword( $keyword ) {
		return is_string( $keyword ) && '' !== trim( $keyword ) && 1 === preg_match( '//u', $keyword ) && 0 === preg_match( '/[\x00-\x1f\x7f]/', $keyword );
	}

	/**
	 * Whether the platform takes a person: a Slack user id (`U…` or `W…`).
	 *
	 * @param mixed $person The id.
	 *
	 * @return bool
	 */
	public static function is_person( $person ) {
		return is_string( $person ) && 1 === preg_match( '/\A[UW][A-Z0-9]{2,31}\z/', $person );
	}

	/**
	 * A filter's list: each entry one `$valid` takes, deduplicated and in byte order.
	 *
	 * @param mixed    $values The list.
	 * @param callable $valid  Whether one entry is taken.
	 *
	 * @return string[]
	 * @throws InvalidArgumentException When the platform would refuse the list.
	 */
	private static function list_of( $values, callable $valid ) {
		if ( ! is_array( $values ) || array_values( $values ) !== $values || count( $values ) !== count( array_filter( $values, $valid ) ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		$values = array_values( array_unique( $values ) );
		sort( $values, SORT_STRING );

		return $values;
	}
}
