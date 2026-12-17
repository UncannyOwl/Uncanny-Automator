<?php

namespace Uncanny_Automator\Integrations\Academy_Lms;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Academy_Lms_User_Completes_Course
 *
 * Despite its admin/ segment, Academy fires the hook from the student's own
 * Complete course request, before it checks that the completion was written; the
 * run happens only when the completion exists by the time the queue drains.
 *
 * @package Uncanny_Automator
 * @since 8.3.0
 *
 * @property Academy_Lms_Helpers $item_helpers
 */
class Academy_Lms_User_Completes_Course extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'ACADEMY_LMS_USER_COMPLETES_COURSE', 'ACADEMY_LMS' )
			->trigger_meta( 'ACADEMY_LMS_COURSE' )
			->hook( 'academy/admin/course_complete_after', 10, 2 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: 1: Course selector */
				esc_html_x( 'A user completes {{a course:%1$s}}', 'Academy LMS', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user completes {{a course}}', 'Academy LMS', 'uncanny-automator' ) );
	}

	/**
	 * Options.
	 *
	 * @return array[]
	 */
	public function options() {
		return array( $this->item_helpers->get_course_field( $this->get_trigger_meta() ) );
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
			$token_class->define_course_tokens( array( 'COURSE_ID', 'COURSE_TITLE', 'COURSE_URL' ) ),
			$token_class->define_completion_tokens(),
			$token_class->define_course_tokens( array( 'COURSE_INSTRUCTOR' ) )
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

		list( $course_id, $user_id ) = array_pad( (array) $hook_args, 2, null );

		$course_id = $this->item_helpers->to_id( $course_id );
		$user_id   = $this->item_helpers->to_id( $user_id );

		if ( 0 === $course_id || 0 === $user_id ) {
			return false;
		}

		if ( ! $this->item_helpers->matches_selection( $this->item_helpers->get_selected_value( $trigger, $this->get_trigger_meta() ), $course_id ) ) {
			return false;
		}

		if ( ! $this->item_helpers->has_completed_course( $user_id, $course_id ) ) {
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

		list( $course_id, $user_id ) = array_pad( (array) $hook_args, 2, null );

		$course_id   = $this->item_helpers->to_id( $course_id );
		$token_class = new Academy_Lms_Tokens( $this->item_helpers );

		return array_merge(
			array( $this->get_trigger_meta() => 0 === $course_id ? '' : get_the_title( $course_id ) ),
			$token_class->hydrate_course_tokens( $course_id, array( 'COURSE_ID', 'COURSE_TITLE', 'COURSE_URL', 'COURSE_INSTRUCTOR' ) ),
			$token_class->hydrate_completion_tokens( $course_id, $this->item_helpers->to_id( $user_id ) )
		);
	}
}
