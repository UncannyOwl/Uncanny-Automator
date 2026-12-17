<?php

namespace Uncanny_Automator\Integrations\Academy_Lms;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Academy_Lms_User_Enrolls_Course
 *
 * Academy fires the hook twice for one WooCommerce enrollment, the second time
 * with the user as a string, so the queue keeps both calls: each enrollment runs
 * once per recipe in a request. It also fires for a row the order then sets back
 * to processing, so the run happens only when the enrollment is active by the
 * time the queue drains. The student is the enrollment's author, bound as its
 * record owner (scope Q4 a).
 *
 * @package Uncanny_Automator
 * @since 8.3.0
 *
 * @property Academy_Lms_Helpers $item_helpers
 */
class Academy_Lms_User_Enrolls_Course extends Trigger {

	/**
	 * The course tokens this item lists.
	 *
	 * @var string[]
	 */
	const COURSE_TOKENS = array( 'COURSE_ID', 'COURSE_TITLE', 'COURSE_URL', 'COURSE_THUMBNAIL' );

	/**
	 * Request-scoped de-dupe, keyed "{enroll_id}:{trigger ID}".
	 *
	 * @var array<string,bool>
	 */
	private static $fired = array();

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'ACADEMY_LMS_USER_ENROLLS_COURSE', 'ACADEMY_LMS' )
			->trigger_meta( 'ACADEMY_LMS_COURSE' )
			->hook( 'academy/course/after_enroll', 10, 3 );
	}

	/**
	 * Setup trigger. Admin enrollments and order webhooks run without the
	 * student's session.
	 *
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_is_login_required( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Course selector */
				esc_html_x( 'A user enrolls in {{a course:%1$s}}', 'Academy LMS', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user enrolls in {{a course}}', 'Academy LMS', 'uncanny-automator' ) );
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
			$token_class->define_course_tokens( self::COURSE_TOKENS ),
			$token_class->define_enrollment_tokens(),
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

		list( $course_id, $enroll_id, $user_id ) = array_pad( (array) $hook_args, 3, null );

		$course_id = $this->item_helpers->to_id( $course_id );
		$enroll_id = $this->item_helpers->to_id( $enroll_id );
		$user_id   = $this->item_helpers->to_id( $user_id );

		if ( 0 === $course_id || 0 === $user_id ) {
			return false;
		}

		if ( ! $this->item_helpers->matches_selection( $this->item_helpers->get_selected_value( $trigger, $this->get_trigger_meta() ), $course_id ) ) {
			return false;
		}

		if ( ! $this->item_helpers->is_enrolled( $user_id, $course_id ) ) {
			return false;
		}

		$user = get_user_by( 'id', $user_id );

		if ( false === $user || ! automator_can_bind_user( $user ) ) {
			return false;
		}

		if ( 0 !== $enroll_id ) {

			$key = $enroll_id . ':' . absint( $trigger['ID'] ?? 0 );

			if ( isset( self::$fired[ $key ] ) ) {
				return false;
			}

			self::$fired[ $key ] = true;
		}

		$this->set_user_id( $user_id );

		return true;
	}

	/**
	 * Test seam for the de-dupe state.
	 *
	 * @return void
	 */
	public static function reset_fired() {
		self::$fired = array();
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

		list( $course_id, $enroll_id ) = array_pad( (array) $hook_args, 3, null );

		$course_id   = $this->item_helpers->to_id( $course_id );
		$token_class = new Academy_Lms_Tokens( $this->item_helpers );

		return array_merge(
			array( $this->get_trigger_meta() => 0 === $course_id ? '' : get_the_title( $course_id ) ),
			$token_class->hydrate_course_tokens( $course_id, array_merge( self::COURSE_TOKENS, array( 'COURSE_INSTRUCTOR' ) ) ),
			$token_class->hydrate_enrollment_tokens( $this->item_helpers->to_id( $enroll_id ) )
		);
	}
}
