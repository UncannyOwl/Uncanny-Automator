<?php
/**
 * Google Meet attendees, a loopable action token
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet\Tokens\Loopable\Action;

use Uncanny_Automator\Integrations\Google_Meet\Google_Meet_App_Helpers;
use Uncanny_Automator\Services\Loopable\Action_Loopable_Token;
use Uncanny_Automator\Services\Loopable\Loopable_Token_Collection;

/**
 * Class Google_Meet_Attendees
 *
 * The attendees a Get the attendees of a meeting step read, one item each, for
 * a loop (Pro) to run over. The list is the one the step's own answer gave;
 * nothing is asked of the platform again. Google gives no attendee's email.
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 *
 * @since 8.3.0
 */
class Google_Meet_Attendees extends Action_Loopable_Token {

	/**
	 * Build the token for an action.
	 *
	 * @param int $action_id The action post the token belongs to; 0 when the action registers it.
	 */
	public function __construct( $action_id = 0 ) {
		$this->action_id = absint( $action_id );
		parent::__construct();
	}

	/**
	 * Register the loopable token and its child tokens.
	 *
	 * @return void
	 */
	public function register_loopable_token() {
		$this->set_id( 'ATTENDEES' );
		$this->set_name( esc_html_x( 'Attendees', 'Google Meet', 'uncanny-automator' ) );
		$this->set_log_identifier( '{{NAME}}' );
		$this->set_child_tokens(
			array(
				'NAME'           => array(
					'name'       => esc_html_x( 'Attendee name', 'Google Meet', 'uncanny-automator' ),
					'token_type' => 'text',
				),
				'TYPE'           => array(
					'name'       => esc_html_x( 'Attendee type', 'Google Meet', 'uncanny-automator' ),
					'token_type' => 'text',
				),
				'GOOGLE_USER_ID' => array(
					'name'       => esc_html_x( 'Google user ID', 'Google Meet', 'uncanny-automator' ),
					'token_type' => 'text',
				),
				'FIRST_JOINED'   => array(
					'name'       => esc_html_x( 'First joined', 'Google Meet', 'uncanny-automator' ),
					'token_type' => 'text',
				),
				'LAST_LEFT'      => array(
					'name'       => esc_html_x( 'Last left', 'Google Meet', 'uncanny-automator' ),
					'token_type' => 'text',
				),
			)
		);
	}

	/**
	 * One item per attendee of the platform's answer, keyed by the child
	 * tokens: the name Google shows, how they joined (`signed_in`,
	 * `anonymous`, `phone`, `unknown`), a signed-in user's `users/{id}`, and
	 * when they first joined and last left ('' while still in the call).
	 *
	 * @param array                   $attendees The answer's `attendees`.
	 * @param Google_Meet_App_Helpers $helpers   The integration's helpers, for the times.
	 *
	 * @return Loopable_Token_Collection
	 */
	public static function collection( array $attendees, Google_Meet_App_Helpers $helpers ) {
		$loopable = new Loopable_Token_Collection();

		foreach ( $attendees as $attendee ) {
			if ( ! is_array( $attendee ) ) {
				continue;
			}

			$loopable->create_item(
				array(
					'NAME'           => self::text( $attendee, 'display_name' ),
					'TYPE'           => self::text( $attendee, 'kind' ),
					'GOOGLE_USER_ID' => self::text( $attendee, 'user' ),
					'FIRST_JOINED'   => $helpers->date_time_text( $attendee['joined_at'] ?? null ),
					'LAST_LEFT'      => $helpers->date_time_text( $attendee['left_at'] ?? null ),
				)
			);
		}

		return $loopable;
	}

	/**
	 * The text under `$key` of an attendee, '' when there is none.
	 *
	 * @param array  $attendee One attendee.
	 * @param string $key      The field.
	 *
	 * @return string
	 */
	private static function text( array $attendee, $key ) {
		return is_string( $attendee[ $key ] ?? null ) ? $attendee[ $key ] : '';
	}
}
