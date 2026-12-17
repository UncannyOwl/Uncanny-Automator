<?php
/**
 * End a meeting with Google Meet
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App\Recipe_Runner\Services\Error_Code;
use Uncanny_Automator\App\Recipe_Runner\Value_Objects\Action_Error;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Meet_End_Meeting
 *
 * Ends the call running in a meeting, for everyone in it. The meeting and its
 * link stay: anyone who opens the link later starts a new call. Google ends a
 * call only by the meeting's ID, and only in a meeting this app created, so a
 * link or a code is refused here before the platform is asked, and spends no
 * credit.
 *
 * @property Google_Meet_App_Helpers $helpers
 * @property Google_Meet_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 *
 * @since 8.3.0
 */
class Google_Meet_End_Meeting extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_MEET' );
		$this->set_action_code( 'GOOGLE_MEET_END_MEETING' );
		$this->set_action_meta( 'MEETING_ID' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Meeting ID field */
				esc_html_x( 'End {{a meeting:%1$s}}', 'Google Meet', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'End {{a meeting}}', 'Google Meet', 'uncanny-automator' ) );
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
				'label'       => esc_html_x( 'Meeting ID', 'Google Meet', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => true,
				'description' => esc_html_x( 'The Meeting ID from a Create a meeting step, such as spaces/jQCFfuBOdN5z. Ends the call for everyone in it; the meeting link keeps working.', 'Google Meet', 'uncanny-automator' ),
			),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'MEETING_ID' => array(
				'name' => esc_html_x( 'Meeting ID', 'Google Meet', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * End the meeting's call.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $action_data Action data.
	 * @param int   $recipe_id   Recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed values.
	 *
	 * @return bool|null True; null when the meeting had no call in progress (done, with a notice).
	 * @throws Action_Error_Exception When the Meeting ID is missing or is a link or code, or the platform refuses.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		// The instance is shared by every run in the request: a previous run's notice is not this run's.
		$this->set_complete_with_notice( false );

		$ended = $this->api->end_meeting( $this->meeting_id( $parsed ), $action_data );

		$this->hydrate_tokens(
			array(
				'MEETING_ID' => (string) ( $ended['space_name'] ?? '' ),
			)
		);

		// No call in progress is done, not failed: the platform answers it as a
		// success with `ended` false and charges nothing.
		if ( false === ( $ended['ended'] ?? null ) ) {
			$this->add_error( Action_Error::without_escalation( Error_Code::NOT_FOUND, esc_html_x( 'There was no call to end: nobody is in this meeting right now.', 'Google Meet', 'uncanny-automator' ) ) );
			$this->set_complete_with_notice( true );

			return null;
		}

		return true;
	}

	/**
	 * The Meeting ID the field holds, trimmed, or a refusal when it is empty or
	 * names the meeting by its link or code. The platform checks the ID's form
	 * again.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return string
	 *
	 * @throws Action_Error_Exception When the field is empty or holds a link or a code.
	 */
	private function meeting_id( array $parsed ) {
		$value = $parsed[ $this->get_action_meta() ] ?? '';
		$value = trim( is_scalar( $value ) ? (string) $value : '' );

		if ( '' === $value ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Enter a Meeting ID.', 'Google Meet', 'uncanny-automator' ) );
		}

		if ( $this->helpers->is_link( $value ) || $this->helpers->is_meeting_code( $value ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( "Use the Meeting ID from a Create a meeting step. Links and codes don't work, and only meetings Automator created can be ended.", 'Google Meet', 'uncanny-automator' ) );
		}

		return $value;
	}
}
