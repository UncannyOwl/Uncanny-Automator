<?php

namespace Uncanny_Automator\Integrations\Academy_Lms;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Academy_Lms_User_Passes_Quiz
 *
 * Academy's own pass test on a submitted attempt. A quiz graded later by an
 * instructor is reported here by its score at submission.
 *
 * @package Uncanny_Automator
 * @since 8.3.0
 *
 * @property Academy_Lms_Helpers $item_helpers
 */
class Academy_Lms_User_Passes_Quiz extends Trigger {

	use Academy_Lms_Requirements;

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'ACADEMY_LMS_USER_PASSES_QUIZ', 'ACADEMY_LMS' )
			->trigger_meta( 'ACADEMY_LMS_QUIZ' )
			->hook( 'academy_quizzes/after_insert_quiz_status_pass', 10, 3 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: 1: Quiz selector */
				esc_html_x( 'A user passes {{a quiz:%1$s}}', 'Academy LMS', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user passes {{a quiz}}', 'Academy LMS', 'uncanny-automator' ) );
	}

	/**
	 * Options.
	 *
	 * @return array[]
	 */
	public function options() {
		return array( $this->item_helpers->get_quiz_field( $this->get_trigger_meta() ) );
	}

	/**
	 * Define tokens.
	 *
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( $tokens, ( new Academy_Lms_Tokens( $this->item_helpers ) )->define_quiz_tokens() );
	}

	/**
	 * Validate.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The hook arguments.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		list( $quiz_id, $user_id ) = array_pad( (array) $hook_args, 3, null );

		$quiz_id = $this->item_helpers->to_id( $quiz_id );
		$user_id = $this->item_helpers->to_id( $user_id );

		if ( 0 === $quiz_id || 0 === $user_id ) {
			return false;
		}

		if ( ! $this->item_helpers->matches_selection( $this->item_helpers->get_selected_value( $trigger, $this->get_trigger_meta() ), $quiz_id ) ) {
			return false;
		}

		$user = get_userdata( $user_id );

		if ( false === $user || ! automator_can_bind_user( $user ) ) {
			return false;
		}

		$this->set_user_id( $user_id );

		return true;
	}

	/**
	 * Hydrate tokens.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The hook arguments.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		list( $quiz_id, $user_id, $course_id ) = array_pad( (array) $hook_args, 3, null );

		$tokens = ( new Academy_Lms_Tokens( $this->item_helpers ) )->hydrate_quiz_tokens(
			$this->item_helpers->to_id( $quiz_id ),
			$this->item_helpers->to_id( $user_id ),
			$this->item_helpers->to_id( $course_id )
		);

		return array_merge( array( $this->get_trigger_meta() => $tokens['QUIZ_TITLE'] ), $tokens );
	}
}
