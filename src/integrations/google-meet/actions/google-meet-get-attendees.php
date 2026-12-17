<?php
/**
 * Get the attendees of a meeting with Google Meet
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App\Recipe_Runner\Services\Error_Code;
use Uncanny_Automator\App\Recipe_Runner\Value_Objects\Action_Error;
use Uncanny_Automator\Integrations\Google_Meet\Tokens\Loopable\Action\Google_Meet_Attendees;
use Uncanny_Automator\Recipe\App_Action;
use Uncanny_Automator\Services\Loopable\Action_Loopable_Token\Store;

/**
 * Class Google_Meet_Get_Attendees
 *
 * Reads who attended a meeting's latest call: the call's times, a count and
 * the names of its attendees, and the attendees as a list a loop (Pro) runs
 * over, all from the one answer. A read: it spends a credit, writes nothing
 * and never goes to the background. Google keeps a call's attendees for 30
 * days, only for a meeting this app created or the connected account
 * organized, and gives no attendee's email.
 *
 * When no call is on record the step completes with a notice and a count of
 * 0, so a recipe can branch on the count; when the call had more attendees
 * than one answer holds, with a notice that only the first ones are in the
 * tokens.
 *
 * @property Google_Meet_App_Helpers $helpers
 * @property Google_Meet_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 *
 * @since 8.3.0
 */
class Google_Meet_Get_Attendees extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_MEET' );
		$this->set_action_code( 'GOOGLE_MEET_GET_ATTENDEES' );
		$this->set_action_meta( 'MEETING' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Meeting field */
				esc_html_x( 'Get the attendees of {{a meeting:%1$s}}', 'Google Meet', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Get the attendees of {{a meeting}}', 'Google Meet', 'uncanny-automator' ) );

		$this->set_loopable_tokens( array( 'ATTENDEES' => Google_Meet_Attendees::class ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code' => $this->get_action_meta(),
				'label'       => esc_html_x( 'Meeting', 'Google Meet', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => true,
				'description' => esc_html_x( 'The Meeting ID from a Create a meeting step (such as spaces/jQCFfuBOdN5z), a meeting code (abc-mnop-xyz) or a meeting link. Works for meetings Automator created or your account organized.', 'Google Meet', 'uncanny-automator' ),
			),
		);
	}

	/**
	 * Define tokens. The attendees' list is the loopable ATTENDEES token.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'MEETING_ID'      => array(
				'name' => esc_html_x( 'Meeting ID', 'Google Meet', 'uncanny-automator' ),
				'type' => 'text',
			),
			'CALL_ID'         => array(
				'name' => esc_html_x( 'Call ID', 'Google Meet', 'uncanny-automator' ),
				'type' => 'text',
			),
			'CALL_STARTED_AT' => array(
				'name' => esc_html_x( 'Call started at', 'Google Meet', 'uncanny-automator' ),
				'type' => 'text',
			),
			'CALL_ENDED_AT'   => array(
				'name' => esc_html_x( 'Call ended at', 'Google Meet', 'uncanny-automator' ),
				'type' => 'text',
			),
			'ATTENDEE_COUNT'  => array(
				'name' => esc_html_x( 'Attendee count', 'Google Meet', 'uncanny-automator' ),
				'type' => 'int',
			),
			'ATTENDEE_NAMES'  => array(
				'name' => esc_html_x( 'Attendee names', 'Google Meet', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * Read the meeting's attendees.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $action_data Action data.
	 * @param int   $recipe_id   Recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed values.
	 *
	 * @return bool|null True; null when the step completes with a notice.
	 * @throws Action_Error_Exception When the Meeting field is empty or the platform refuses the read.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		// The instance is shared by every run in the request: a previous run's notice is not this run's.
		$this->set_complete_with_notice( false );

		$answer    = $this->api->get_attendees( $this->meeting( $parsed ) );
		$attendees = array_values( array_filter( is_array( $answer['attendees'] ?? null ) ? $answer['attendees'] : array(), 'is_array' ) );

		$this->hydrate_tokens( $this->token_values( $answer, $attendees ) );

		( new Store() )->hydrate_loopable_tokens(
			array( 'ATTENDEES' => Google_Meet_Attendees::collection( $attendees, $this->helpers ) ),
			absint( $action_data['ID'] ?? 0 )
		);

		if ( array() === $attendees ) {
			return $this->finish_with_notice( Action_Error::without_escalation( Error_Code::NOT_FOUND, $this->no_attendees_text( $answer ) ) );
		}

		if ( ! empty( $answer['truncated'] ) ) {
			return $this->finish_with_notice(
				new Action_Error(
					Error_Code::ACTION_PARTIAL,
					sprintf(
						/* translators: %1$s: the most attendees one answer holds (four pages of 250), e.g. 1,000 */
						esc_html_x( 'This call had more than %1$s attendees: only the first %1$s are in the tokens.', 'Google Meet', 'uncanny-automator' ),
						esc_html( number_format_i18n( 1000 ) )
					)
				)
			);
		}

		return true;
	}

	/**
	 * The meeting the field names, cleaned the way the platform takes it
	 * (D-M4), or a refusal when the field is empty. The platform refuses a
	 * value that names no meeting.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return string
	 *
	 * @throws Action_Error_Exception When the field is empty.
	 */
	private function meeting( array $parsed ) {
		$value = $parsed[ $this->get_action_meta() ] ?? '';
		$value = $this->helpers->meeting_value( is_scalar( $value ) ? (string) $value : '' );

		if ( '' === $value ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Enter a Meeting ID, meeting code or meeting link.', 'Google Meet', 'uncanny-automator' ) );
		}

		return $value;
	}

	/**
	 * The token values; '' and 0 when no call is on record.
	 *
	 * @param array $answer    The answer's `data`.
	 * @param array $attendees The answer's attendees.
	 *
	 * @return array
	 */
	private function token_values( array $answer, array $attendees ) {
		$names = array();

		foreach ( $attendees as $attendee ) {
			$name = is_string( $attendee['display_name'] ?? null ) ? trim( $attendee['display_name'] ) : '';

			if ( '' !== $name ) {
				$names[] = $name;
			}
		}

		return array(
			'MEETING_ID'      => is_string( $answer['space_name'] ?? null ) ? $answer['space_name'] : '',
			'CALL_ID'         => is_string( $answer['conference_record'] ?? null ) ? $answer['conference_record'] : '',
			'CALL_STARTED_AT' => $this->helpers->date_time_text( $answer['started_at'] ?? null ),
			'CALL_ENDED_AT'   => $this->helpers->date_time_text( $answer['ended_at'] ?? null ),
			'ATTENDEE_COUNT'  => count( $attendees ),
			'ATTENDEE_NAMES'  => implode( ', ', $names ),
		);
	}

	/**
	 * What the notice says when no attendee is on record.
	 *
	 * @param array $answer The answer's `data`.
	 *
	 * @return string
	 */
	private function no_attendees_text( array $answer ) {
		if ( ! is_string( $answer['conference_record'] ?? null ) || '' === $answer['conference_record'] ) {
			return esc_html_x( "No call found. Nobody has joined this meeting, its last call ended too long ago, or your account didn't organize it.", 'Google Meet', 'uncanny-automator' );
		}

		return esc_html_x( "Google Meet lists no attendees for this meeting's latest call.", 'Google Meet', 'uncanny-automator' );
	}

	/**
	 * Complete the step with a notice: the tokens it filled stay, and the
	 * notice is recorded with its code.
	 *
	 * @param Action_Error $notice What the notice says.
	 *
	 * @return null
	 */
	private function finish_with_notice( Action_Error $notice ) {
		$this->add_error( $notice );
		$this->set_complete_with_notice( true );

		return null;
	}
}
