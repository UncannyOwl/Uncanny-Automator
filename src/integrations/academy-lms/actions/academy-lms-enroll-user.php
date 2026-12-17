<?php

namespace Uncanny_Automator\Integrations\Academy_Lms;

use Academy\Helper;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Academy_Lms_Enroll_User
 *
 * Enrolls through Academy's do_enroll(), so its listeners and "A user enrolls in
 * a course" run. do_enroll()'s own duplicate check reads "not enrolled" without
 * a session, so the user's existing row is read first, and a cancelled row is
 * re-activated in the user's session (enroll()).
 *
 * @package Uncanny_Automator
 * @since 8.3.0
 *
 * @property Academy_Lms_Helpers $item_helpers
 */
class Academy_Lms_Enroll_User extends Action {

	/**
	 * Setup action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'ACADEMY_LMS' );
		$this->set_action_code( 'ACADEMY_LMS_ENROLL_USER' );
		$this->set_action_meta( 'ACADEMY_LMS_COURSE' );
		$this->set_is_pro( false );
		$this->set_requires_user( true );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Course selector */
				esc_html_x( 'Enroll the user in {{a course:%1$s}}', 'Academy LMS', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Enroll the user in {{a course}}', 'Academy LMS', 'uncanny-automator' ) );
	}

	/**
	 * Options.
	 *
	 * @return array[]
	 */
	public function options() {
		return array( $this->item_helpers->get_course_field_strict( $this->get_action_meta() ) );
	}

	/**
	 * Output tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {

		return array(
			'ENROLLMENT_ID' => array(
				'name' => esc_html_x( 'Enrollment ID', 'Academy LMS', 'uncanny-automator' ),
				'type' => 'int',
			),
			'COURSE_ID'     => array(
				'name' => esc_html_x( 'Course ID', 'Academy LMS', 'uncanny-automator' ),
				'type' => 'int',
			),
			'COURSE_TITLE'  => array(
				'name' => esc_html_x( 'Course title', 'Academy LMS', 'uncanny-automator' ),
				'type' => 'text',
			),
			'COURSE_URL'    => array(
				'name' => esc_html_x( 'Course URL', 'Academy LMS', 'uncanny-automator' ),
				'type' => 'url',
			),
		);
	}

	/**
	 * Process the action.
	 *
	 * @param int   $user_id     The user ID.
	 * @param array $action_data The action data.
	 * @param int   $recipe_id   The recipe ID.
	 * @param array $args        The arguments.
	 * @param array $parsed      The parsed values.
	 *
	 * @return bool
	 * @throws Action_Error_Exception When Academy LMS is off, the course or user is invalid, the enrollment is blocked, or Academy does not enroll the user.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( ! class_exists( '\Academy\Helper' ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'Academy LMS is not active.', 'Academy LMS', 'uncanny-automator' ) );
		}

		$course    = trim( (string) ( $parsed[ $this->get_action_meta() ] ?? '' ) );
		$course_id = $this->item_helpers->to_id( $course );

		if ( 0 === $course_id ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: The course value the action received */
					esc_html_x( 'The course “%s” is not a course ID.', 'Academy LMS', 'uncanny-automator' ),
					esc_html( $course )
				)
			);
		}

		if ( ! $this->item_helpers->is_published_course( $course_id ) ) {
			throw Action_Error_Exception::not_found(
				sprintf(
					/* translators: %d: Course ID */
					esc_html_x( 'Course %d is not a published Academy LMS course.', 'Academy LMS', 'uncanny-automator' ),
					absint( $course_id )
				)
			);
		}

		if ( false === get_userdata( $user_id ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'The user does not exist.', 'Academy LMS', 'uncanny-automator' ) );
		}

		if ( ! $this->item_helpers->is_enrolled( $user_id, $course_id ) ) {

			$status = $this->blocking_status( $user_id, $course_id );

			if ( '' !== $status ) {
				throw Action_Error_Exception::execution_failed(
					sprintf(
						in_array( $status, array( 'processing', 'on-hold' ), true )
							/* translators: 1: Course ID, 2: Enrollment status */
							? esc_html_x( 'The user’s enrollment in course %1$d is pending (status: %2$s), so it wasn’t changed.', 'Academy LMS', 'uncanny-automator' )
							/* translators: 1: Course ID, 2: Enrollment status */
							: esc_html_x( 'The user’s enrollment in course %1$d has the status %2$s, so it wasn’t changed.', 'Academy LMS', 'uncanny-automator' ),
						absint( $course_id ),
						esc_html( $status )
					)
				);
			}

			$this->enroll( $course_id, $user_id );

			if ( ! $this->item_helpers->is_enrolled( $user_id, $course_id ) ) {
				throw Action_Error_Exception::execution_failed(
					sprintf(
						/* translators: %d: Course ID */
						esc_html_x( 'The user could not be enrolled in course %d.', 'Academy LMS', 'uncanny-automator' ),
						absint( $course_id )
					)
				);
			}
		}

		$enrollment = $this->item_helpers->get_enrollment( $user_id, $course_id );

		$this->hydrate_tokens(
			array(
				'ENROLLMENT_ID' => null === $enrollment ? 0 : $enrollment->ID,
				'COURSE_ID'     => $course_id,
				'COURSE_TITLE'  => get_the_title( $course_id ),
				'COURSE_URL'    => (string) get_permalink( $course_id ),
			)
		);

		return true;
	}

	/**
	 * Enroll through Academy's do_enroll(). It updates a cancelled row in place
	 * only when its own is_enrolled() check finds the row, and that check reads
	 * nothing without a session. So with nobody logged in, do_enroll() runs as
	 * the user being enrolled, and the previous user is restored right after.
	 *
	 * @param int $course_id The course ID.
	 * @param int $user_id   The user ID.
	 *
	 * @return void
	 */
	private function enroll( $course_id, $user_id ) {

		$enrollment = $this->item_helpers->get_enrollment( $user_id, $course_id );

		if ( is_user_logged_in() || null === $enrollment || 'cancel' !== $enrollment->post_status ) {
			Helper::do_enroll( $course_id, $user_id );
			return;
		}

		$previous_user_id = get_current_user_id();

		wp_set_current_user( $user_id );

		try {
			Helper::do_enroll( $course_id, $user_id );
		} finally {
			wp_set_current_user( $previous_user_id );
		}
	}

	/**
	 * The status of a row that isn't active and mustn't be overwritten: Academy
	 * re-enrolls only over a cancelled row or none. Anything else (processing,
	 * on-hold, an order status a store wrote) waits on its order, and do_enroll()
	 * without a session would insert a second row beside it.
	 *
	 * @param int $user_id   The user ID.
	 * @param int $course_id The course ID.
	 *
	 * @return string The blocking status, '' when the user can be enrolled.
	 */
	private function blocking_status( $user_id, $course_id ) {

		if ( $this->item_helpers->is_enrollment_pending( $user_id, $course_id ) ) {
			return 'processing';
		}

		$enrollment = $this->item_helpers->get_enrollment( $user_id, $course_id );

		if ( null === $enrollment || 'cancel' === $enrollment->post_status ) {
			return '';
		}

		return (string) $enrollment->post_status;
	}
}
