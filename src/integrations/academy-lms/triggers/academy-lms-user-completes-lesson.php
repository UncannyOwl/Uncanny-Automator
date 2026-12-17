<?php

namespace Uncanny_Automator\Integrations\Academy_Lms;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Academy_Lms_User_Completes_Lesson
 *
 * Academy's classic form toggle fires the "complete" hook when it un-completes a
 * lesson too, so the run happens only when the lesson is in the user's
 * completed topics by the time the queue drains.
 *
 * @package Uncanny_Automator
 * @since 8.3.0
 *
 * @property Academy_Lms_Helpers $item_helpers
 */
class Academy_Lms_User_Completes_Lesson extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'ACADEMY_LMS_USER_COMPLETES_LESSON', 'ACADEMY_LMS' )
			->trigger_meta( 'ACADEMY_LMS_LESSON' )
			->hook( 'academy/frontend/after_mark_topic_complete', 10, 4 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: 1: Lesson selector */
				esc_html_x( 'A user completes {{a lesson:%1$s}}', 'Academy LMS', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user completes {{a lesson}}', 'Academy LMS', 'uncanny-automator' ) );
	}

	/**
	 * Options: the course, then its lessons.
	 *
	 * @return array[]
	 */
	public function options() {

		return array(
			$this->item_helpers->get_course_field( 'ACADEMY_LMS_COURSE' ),
			$this->item_helpers->get_lesson_field( $this->get_trigger_meta(), 'ACADEMY_LMS_COURSE' ),
		);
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

		$token_class = new Academy_Lms_Tokens( $this->item_helpers );

		return array_merge(
			$tokens,
			$token_class->define_lesson_tokens(),
			$token_class->define_course_tokens( array( 'COURSE_ID', 'COURSE_TITLE' ) ),
			array( $token_class->token( 'COMPLETION_DATE', esc_html_x( 'Completion date', 'Academy LMS', 'uncanny-automator' ), 'datetime' ) )
		);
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

		list( $topic_type, $course_id, $topic_id, $user_id ) = array_pad( (array) $hook_args, 4, null );

		$course_id = $this->item_helpers->to_id( $course_id );
		$topic_id  = $this->item_helpers->to_id( $topic_id );
		$user_id   = $this->item_helpers->to_id( $user_id );

		if ( 'lesson' !== $topic_type || 0 === $topic_id || 0 === $user_id ) {
			return false;
		}

		if ( ! $this->item_helpers->matches_selection( $this->item_helpers->get_selected_value( $trigger, 'ACADEMY_LMS_COURSE' ), $course_id ) ) {
			return false;
		}

		if ( ! $this->item_helpers->matches_selection( $this->item_helpers->get_selected_value( $trigger, $this->get_trigger_meta() ), $topic_id ) ) {
			return false;
		}

		if ( 0 === $this->item_helpers->get_topic_completion_time( $course_id, $user_id, 'lesson', $topic_id ) ) {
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

		list( , $course_id, $topic_id, $user_id ) = array_pad( (array) $hook_args, 4, null );

		$course_id   = $this->item_helpers->to_id( $course_id );
		$topic_id    = $this->item_helpers->to_id( $topic_id );
		$completed   = $this->item_helpers->get_topic_completion_time( $course_id, $this->item_helpers->to_id( $user_id ), 'lesson', $topic_id );
		$token_class = new Academy_Lms_Tokens( $this->item_helpers );
		$lesson      = $token_class->hydrate_lesson_tokens( $topic_id );

		return array_merge(
			array(
				$this->get_trigger_meta() => $lesson['LESSON_TITLE'],
				'ACADEMY_LMS_COURSE'      => 0 === $course_id ? '' : get_the_title( $course_id ),
			),
			$lesson,
			$token_class->hydrate_course_tokens( $course_id, array( 'COURSE_ID', 'COURSE_TITLE' ) ),
			array( 'COMPLETION_DATE' => 0 === $completed ? '' : gmdate( 'Y-m-d H:i:s', $completed ) )
		);
	}
}
