<?php

namespace Uncanny_Automator\Integrations\Academy_Lms;

use Academy\Helper;
use AcademyQuizzes\Classes\Query;
use Uncanny_Automator\Recipe\Abstract_Helpers;
use WP_Comment;
use WP_Post;

/**
 * Class Academy_Lms_Helpers
 *
 * Option builders, remote-data segments, selection matching and reads for the
 * Academy LMS integration. Every enrollment and completion read is session-free:
 * Academy's is_enrolled() reports "not enrolled" whenever nobody is logged in.
 * Pro composes this class through Academy_Lms_Pro_Helpers.
 *
 * @package Uncanny_Automator
 */
class Academy_Lms_Helpers extends Abstract_Helpers {

	/**
	 * Course post type.
	 *
	 * @var string
	 */
	const COURSE_POST_TYPE = 'academy_courses';

	/**
	 * Quiz post type (Quizzes addon).
	 *
	 * @var string
	 */
	const QUIZ_POST_TYPE = 'academy_quiz';

	/**
	 * Enrollment post type: one post per enrollment, the student as author and
	 * the course as parent.
	 *
	 * @var string
	 */
	const ENROLLMENT_POST_TYPE = 'academy_enrolled';

	////////////////////////////////////////////////////////////
	// Option builders
	////////////////////////////////////////////////////////////

	/**
	 * Published courses as dropdown options.
	 *
	 * @param bool $include_any Whether to prepend "Any course".
	 *
	 * @return array
	 */
	public function get_course_options( $include_any = false ) {

		$options = array();

		if ( true === $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any course', 'Academy LMS', 'uncanny-automator' ),
				'value' => '-1',
			);
		}

		return array_merge( $options, $this->get_post_options( self::COURSE_POST_TYPE ) );
	}

	/**
	 * Published quizzes as dropdown options.
	 *
	 * @param bool $include_any Whether to prepend "Any quiz".
	 *
	 * @return array
	 */
	public function get_quiz_options( $include_any = false ) {

		$options = array();

		if ( true === $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any quiz', 'Academy LMS', 'uncanny-automator' ),
				'value' => '-1',
			);
		}

		return array_merge( $options, $this->get_post_options( self::QUIZ_POST_TYPE ) );
	}

	/**
	 * A course's lessons as dropdown options, in curriculum order.
	 *
	 * Lessons are read from the course curriculum, not a post query: Academy keeps
	 * lessons in its own table unless the site turned that storage off.
	 *
	 * @param int  $course_id   The course ID.
	 * @param bool $include_any Whether to prepend "Any lesson".
	 *
	 * @return array
	 */
	public function get_lesson_options( $course_id, $include_any = false ) {

		$options = array();

		if ( true === $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any lesson', 'Academy LMS', 'uncanny-automator' ),
				'value' => '-1',
			);
		}

		$course_id = absint( $course_id );

		if ( 0 === $course_id ) {
			return $options;
		}

		foreach ( $this->get_course_topics( $course_id ) as $topic ) {

			if ( 'lesson' !== ( $topic['type'] ?? '' ) || 0 === absint( $topic['id'] ?? 0 ) ) {
				continue;
			}

			$title = $this->get_lesson_title( $topic['id'] );

			$options[] = array(
				'text'  => '' !== $title ? $title : (string) ( $topic['name'] ?? '' ),
				'value' => (string) absint( $topic['id'] ),
			);
		}

		return $options;
	}

	/**
	 * The course's topics in curriculum order, each sub-section's topics in its
	 * place. A topic that holds topics is a sub-section, not a topic, as Academy
	 * counts them.
	 *
	 * @param int $course_id The course ID.
	 *
	 * @return array[] The topics, each with its `type` and `id`.
	 */
	public function get_course_topics( $course_id ) {

		$topics = array();

		foreach ( Helper::get_course_curriculum_array( absint( $course_id ) ) as $topic ) {

			if ( ! is_array( $topic ) ) {
				continue;
			}

			if ( isset( $topic['topics'] ) && is_array( $topic['topics'] ) ) {
				$topics = array_merge( $topics, array_filter( $topic['topics'], 'is_array' ) );
				continue;
			}

			$topics[] = $topic;
		}

		return $topics;
	}

	/**
	 * Published posts of a type as dropdown options.
	 *
	 * @param string $post_type The post type.
	 *
	 * @return array
	 */
	private function get_post_options( $post_type ) {

		$posts = get_posts(
			array(
				'post_type'        => $post_type,
				'posts_per_page'   => 999, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- the Uncanny-Automator ruleset's limit is -1, so any positive value is flagged.
				'orderby'          => 'title',
				'order'            => 'ASC',
				'post_status'      => 'publish',
				'suppress_filters' => false,
			)
		);

		$options = array();

		foreach ( $posts as $post ) {
			$options[] = array(
				'text'  => $post->post_title,
				'value' => (string) $post->ID,
			);
		}

		return $options;
	}

	////////////////////////////////////////////////////////////
	// Field builders
	////////////////////////////////////////////////////////////

	/**
	 * The course field for a trigger ("Any course" first).
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_course_field( $option_code ) {

		return array(
			'option_code' => $option_code,
			'label'       => esc_html_x( 'Course', 'Academy LMS', 'uncanny-automator' ),
			'input_type'  => 'select',
			'required'    => true,
			'options'     => array(),
			'remote_data' => $this->remote_data_load_config( 'courses' ),
		);
	}

	/**
	 * The course field for an action (no "Any"; a token is allowed).
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_course_field_strict( $option_code ) {

		return array(
			'option_code'           => $option_code,
			'label'                 => esc_html_x( 'Course', 'Academy LMS', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => true,
			'remote_data'           => $this->remote_data_load_config( 'courses_strict' ),
		);
	}

	/**
	 * The quiz field for a trigger ("Any quiz" first).
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_quiz_field( $option_code ) {

		return array(
			'option_code' => $option_code,
			'label'       => esc_html_x( 'Quiz', 'Academy LMS', 'uncanny-automator' ),
			'input_type'  => 'select',
			'required'    => true,
			'options'     => array(),
			'remote_data' => $this->remote_data_load_config( 'quizzes' ),
		);
	}

	/**
	 * The lesson field for a trigger, filtered by the course field.
	 *
	 * @param string $option_code        The lesson option code.
	 * @param string $course_option_code The parent course option code.
	 *
	 * @return array
	 */
	public function get_lesson_field( $option_code, $course_option_code ) {

		return array(
			'option_code' => $option_code,
			'label'       => esc_html_x( 'Lesson', 'Academy LMS', 'uncanny-automator' ),
			'input_type'  => 'select',
			'required'    => true,
			'options'     => array(),
			'remote_data' => $this->remote_data_parent_config( 'lessons', array( $course_option_code ) ),
		);
	}

	////////////////////////////////////////////////////////////
	// Remote data
	////////////////////////////////////////////////////////////

	/**
	 * Courses for triggers, "Any course" first.
	 *
	 * @param mixed $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_courses( $request ): array {
		return $this->remote_data_success( $this->get_course_options( true ) );
	}

	/**
	 * Courses for actions, no "Any".
	 *
	 * @param mixed $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_courses_strict( $request ): array {
		return $this->remote_data_success( $this->get_course_options( false ) );
	}

	/**
	 * Quizzes for triggers, "Any quiz" first.
	 *
	 * @param mixed $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_quizzes( $request ): array {
		return $this->remote_data_success( $this->get_quiz_options( true ) );
	}

	/**
	 * Lessons for triggers, filtered by the selected course. "Any course" offers
	 * only "Any lesson".
	 *
	 * @param mixed $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_lessons( $request ): array {

		$course_id = (string) $request->get_field_value( 'ACADEMY_LMS_COURSE' );

		if ( 'automator_custom_value' === $course_id ) {
			$course_id = (string) $request->get_field_value( 'ACADEMY_LMS_COURSE_custom' );
		}

		if ( '' === $course_id || '-1' === $course_id ) {
			return $this->remote_data_success( $this->get_lesson_options( 0, true ) );
		}

		return $this->remote_data_success( $this->get_lesson_options( $course_id, true ) );
	}

	////////////////////////////////////////////////////////////
	// Selection
	////////////////////////////////////////////////////////////

	/**
	 * A saved selection, unwrapping "Use a custom value".
	 *
	 * @param array  $trigger     The trigger.
	 * @param string $option_code The option code.
	 *
	 * @return string The saved value, '' when none.
	 */
	public function get_selected_value( $trigger, $option_code ) {

		$meta  = (array) ( $trigger['meta'] ?? array() );
		$value = $meta[ $option_code ] ?? '';

		if ( 'automator_custom_value' === $value ) {
			$value = $meta[ $option_code . '_custom' ] ?? '';
		}

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Whether a saved selection matches an entity. "Any" is the string '-1',
	 * compared before any cast; a missing selection fails closed.
	 *
	 * @param string $selected  The saved selection.
	 * @param mixed  $entity_id The entity the event is about.
	 *
	 * @return bool
	 */
	public function matches_selection( $selected, $entity_id ) {

		$selected = (string) $selected;

		if ( '-1' === $selected ) {
			return true;
		}

		if ( '' === $selected || ! is_numeric( $selected ) ) {
			return false;
		}

		$entity_id = $this->to_id( $entity_id );

		return 0 !== $entity_id && absint( $selected ) === $entity_id;
	}

	/**
	 * A positive integer id from a hook argument, or 0. Academy passes some ids
	 * as numeric strings; anything else (a WP_Error, an array, '') is 0.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int
	 */
	public function to_id( $value ) {

		if ( is_int( $value ) ) {
			return 0 < $value ? $value : 0;
		}

		if ( is_string( $value ) && ctype_digit( $value ) ) {
			return absint( $value );
		}

		return 0;
	}

	////////////////////////////////////////////////////////////
	// Gates
	////////////////////////////////////////////////////////////

	/**
	 * Whether the Quizzes addon is on. Its version constant is defined either way.
	 *
	 * @return bool
	 */
	public function is_quizzes_active() {
		return class_exists( '\Academy\Helper' ) && (bool) Helper::get_addon_active_status( 'quizzes' );
	}

	////////////////////////////////////////////////////////////
	// Reads
	////////////////////////////////////////////////////////////

	/**
	 * Whether the course is a published Academy course.
	 *
	 * @param int $course_id The course ID.
	 *
	 * @return bool
	 */
	public function is_published_course( $course_id ) {

		$course_id = absint( $course_id );

		return 0 !== $course_id && self::COURSE_POST_TYPE === get_post_type( $course_id ) && 'publish' === get_post_status( $course_id );
	}

	/**
	 * Whether the user has an active enrollment in the course.
	 *
	 * @param int $user_id   The user ID.
	 * @param int $course_id The course ID.
	 *
	 * @return bool
	 */
	public function is_enrolled( $user_id, $course_id ) {
		return in_array( absint( $course_id ), array_map( 'intval', (array) Helper::get_enrolled_courses_ids_by_user( absint( $user_id ) ) ), true );
	}

	/**
	 * Whether the user's enrollment in the course is awaiting payment.
	 *
	 * @param int $user_id   The user ID.
	 * @param int $course_id The course ID.
	 *
	 * @return bool
	 */
	public function is_enrollment_pending( $user_id, $course_id ) {
		return in_array( absint( $course_id ), array_map( 'intval', (array) Helper::get_pending_enrolled_courses_ids_by_user( absint( $user_id ) ) ), true );
	}

	/**
	 * Whether the user has completed the course.
	 *
	 * @param int $user_id   The user ID.
	 * @param int $course_id The course ID.
	 *
	 * @return bool
	 */
	public function has_completed_course( $user_id, $course_id ) {
		return in_array( absint( $course_id ), array_map( 'intval', (array) Helper::get_completed_courses_ids_by_user( absint( $user_id ) ) ), true );
	}

	/**
	 * The user's completion record for the course: the course_completed comment
	 * whose date and content Academy shows as the completion date and certificate
	 * hash. Academy's own reader, is_completed_course(), returns nothing without a
	 * session. Academy writes and deletes the record with direct queries, which
	 * leave WordPress's comment query cache as it was, so the cache is moved on first.
	 *
	 * @param int $user_id   The user ID.
	 * @param int $course_id The course ID.
	 *
	 * @return WP_Comment|null
	 */
	public function get_course_completion( $user_id, $course_id ) {

		$user_id   = absint( $user_id );
		$course_id = absint( $course_id );

		if ( 0 === $user_id || 0 === $course_id ) {
			return null;
		}

		wp_cache_set_comments_last_changed();

		$comments = get_comments(
			array(
				'post_id' => $course_id,
				'user_id' => $user_id,
				'type'    => 'course_completed',
				'status'  => 'any',
				'orderby' => 'comment_ID',
				'order'   => 'DESC',
			)
		);

		foreach ( $comments as $comment ) {
			if ( $comment instanceof WP_Comment && 'academy' === $comment->comment_agent ) {
				return $comment;
			}
		}

		return null;
	}

	/**
	 * The user's enrollment post for the course, in any status. Academy has no
	 * session-free function for a row that isn't active or processing.
	 *
	 * @param int $user_id   The user ID.
	 * @param int $course_id The course ID.
	 *
	 * @return WP_Post|null
	 */
	public function get_enrollment( $user_id, $course_id ) {

		$rows = get_posts(
			array(
				'post_type'      => self::ENROLLMENT_POST_TYPE,
				'author'         => absint( $user_id ),
				'post_parent'    => absint( $course_id ),
				'post_status'    => 'any',
				'posts_per_page' => 1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- the Uncanny-Automator ruleset's limit is -1, so any positive value is flagged.
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);

		return ! empty( $rows ) && $rows[0] instanceof WP_Post ? $rows[0] : null;
	}

	/**
	 * When the user completed a topic, as Academy stored it, or 0.
	 *
	 * @param int    $course_id  The course ID.
	 * @param int    $user_id    The user ID.
	 * @param string $topic_type The topic type.
	 * @param int    $topic_id   The topic ID.
	 *
	 * @return int A timestamp in the site's time, 0 when not completed.
	 */
	public function get_topic_completion_time( $course_id, $user_id, $topic_type, $topic_id ) {

		$topics = Helper::get_completed_course_topics_by_course_and_student_id( absint( $course_id ), absint( $user_id ) );

		if ( ! is_array( $topics ) || ! isset( $topics[ $topic_type ] ) || ! is_array( $topics[ $topic_type ] ) ) {
			return 0;
		}

		$time = $topics[ $topic_type ][ absint( $topic_id ) ] ?? null;

		return null === $time ? 0 : max( 1, absint( $time ) );
	}

	/**
	 * A lesson's title, from whichever storage the site uses.
	 *
	 * @param int $lesson_id The lesson ID.
	 *
	 * @return string
	 */
	public function get_lesson_title( $lesson_id ) {

		$lesson_id = absint( $lesson_id );

		if ( 0 === $lesson_id ) {
			return '';
		}

		try {
			return (string) Helper::get_lesson_title( $lesson_id );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * The course's instructors' display names.
	 *
	 * @param int $course_id The course ID.
	 *
	 * @return string
	 */
	public function get_instructor_names( $course_id ) {

		$names = array();

		foreach ( (array) Helper::get_instructors_by_course_id( absint( $course_id ) ) as $instructor ) {
			$name = is_object( $instructor ) ? (string) ( $instructor->display_name ?? '' ) : '';

			if ( '' !== $name ) {
				$names[] = $name;
			}
		}

		return implode( ', ', $names );
	}

	/**
	 * The user's latest attempt at a quiz in a course, with its score: the
	 * percentage is worked out from the attempt's stored answers, as Academy
	 * itself does, because the submit request doesn't write it to the attempt.
	 *
	 * @param int $user_id   The user ID.
	 * @param int $course_id The course ID.
	 * @param int $quiz_id   The quiz ID.
	 *
	 * @return array{attempt_id:int,percentage:float|string,date:string}
	 */
	public function get_latest_quiz_attempt( $user_id, $course_id, $quiz_id ) {

		$result = array(
			'attempt_id' => 0,
			'percentage' => '',
			'date'       => '',
		);

		if ( ! class_exists( '\AcademyQuizzes\Classes\Query' ) ) {
			return $result;
		}

		$latest = null;

		foreach ( (array) Query::get_attempt_id_by_user_and_course_id( absint( $course_id ), absint( $user_id ) ) as $item ) {

			$attempt = Query::get_quiz_attempt( absint( $item->attempt_id ?? 0 ) );

			if ( ! is_object( $attempt ) || absint( $attempt->quiz_id ) !== absint( $quiz_id ) ) {
				continue;
			}

			if ( null === $latest || absint( $attempt->attempt_id ) > absint( $latest->attempt_id ) ) {
				$latest = $attempt;
			}
		}

		if ( null === $latest ) {
			return $result;
		}

		$attempt_id = absint( $latest->attempt_id );
		$total      = Query::get_total_questions_marks_by_attempt_id( $attempt_id );
		$earned     = (float) Query::get_quiz_attempt_answers_earned_marks( absint( $user_id ), $attempt_id );

		$result['attempt_id'] = $attempt_id;
		$result['percentage'] = (float) Helper::calculate_percentage( $total, $earned );
		$result['date']       = (string) ( $latest->attempt_started_at ?? '' );

		return $result;
	}
}
