<?php

namespace Uncanny_Automator\Integrations\Academy_Lms;

use WP_Post;

/**
 * Class Academy_Lms_Tokens
 *
 * The token groups the Academy LMS triggers share, as define/hydrate pairs. A
 * trigger asks for the course tokens its item lists; every hydrate returns the
 * full keyset of what it defines, '' or 0 when the entity is missing.
 *
 * @package Uncanny_Automator
 */
class Academy_Lms_Tokens {

	/**
	 * The helper (Free's, or Pro's wrapper of it).
	 *
	 * @var Academy_Lms_Helpers
	 */
	private $helpers;

	/**
	 * @param Academy_Lms_Helpers $helpers The integration helper.
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	////////////////////////////////////////////////////////////
	// Course
	////////////////////////////////////////////////////////////

	/**
	 * Course token definitions, limited to the ids asked for.
	 *
	 * @param string[] $ids COURSE_ID, COURSE_TITLE, COURSE_URL, COURSE_THUMBNAIL, COURSE_INSTRUCTOR.
	 *
	 * @return array
	 */
	public function define_course_tokens( $ids ) {

		$all = array(
			'COURSE_ID'         => array( esc_html_x( 'Course ID', 'Academy LMS', 'uncanny-automator' ), 'int' ),
			'COURSE_TITLE'      => array( esc_html_x( 'Course title', 'Academy LMS', 'uncanny-automator' ), 'text' ),
			'COURSE_URL'        => array( esc_html_x( 'Course URL', 'Academy LMS', 'uncanny-automator' ), 'url' ),
			'COURSE_THUMBNAIL'  => array( esc_html_x( 'Course thumbnail URL', 'Academy LMS', 'uncanny-automator' ), 'url' ),
			'COURSE_INSTRUCTOR' => array( esc_html_x( 'Course instructor', 'Academy LMS', 'uncanny-automator' ), 'text' ),
		);

		return $this->definitions( $all, $ids );
	}

	/**
	 * Course token values.
	 *
	 * @param int      $course_id The course ID.
	 * @param string[] $ids       The ids defined.
	 *
	 * @return array
	 */
	public function hydrate_course_tokens( $course_id, $ids ) {

		$course_id = absint( $course_id );
		$exists    = 0 !== $course_id && null !== get_post( $course_id );

		$values = array(
			'COURSE_ID'         => $exists ? $course_id : 0,
			'COURSE_TITLE'      => $exists ? get_the_title( $course_id ) : '',
			'COURSE_URL'        => $exists ? (string) get_permalink( $course_id ) : '',
			'COURSE_THUMBNAIL'  => $exists ? (string) get_the_post_thumbnail_url( $course_id, 'full' ) : '',
			'COURSE_INSTRUCTOR' => $exists ? $this->helpers->get_instructor_names( $course_id ) : '',
		);

		return array_intersect_key( $values, array_flip( $ids ) );
	}

	////////////////////////////////////////////////////////////
	// Enrollment
	////////////////////////////////////////////////////////////

	/**
	 * Enrollment ID and date.
	 *
	 * @return array
	 */
	public function define_enrollment_tokens() {

		return array(
			$this->token( 'ENROLLMENT_ID', esc_html_x( 'Enrollment ID', 'Academy LMS', 'uncanny-automator' ), 'int' ),
			$this->token( 'ENROLLMENT_DATE', esc_html_x( 'Enrollment date', 'Academy LMS', 'uncanny-automator' ), 'datetime' ),
		);
	}

	/**
	 * Enrollment values, read fresh: some of Academy's writers update the row
	 * without clearing its cache.
	 *
	 * @param int $enrollment_id The enrollment post ID.
	 *
	 * @return array
	 */
	public function hydrate_enrollment_tokens( $enrollment_id ) {

		$enrollment_id = absint( $enrollment_id );

		if ( 0 !== $enrollment_id ) {
			clean_post_cache( $enrollment_id );
		}

		$enrollment = 0 !== $enrollment_id ? get_post( $enrollment_id ) : null;
		$is_row     = $enrollment instanceof WP_Post && Academy_Lms_Helpers::ENROLLMENT_POST_TYPE === $enrollment->post_type;

		return array(
			'ENROLLMENT_ID'   => $is_row ? $enrollment_id : 0,
			'ENROLLMENT_DATE' => $is_row ? (string) $enrollment->post_date : '',
		);
	}

	////////////////////////////////////////////////////////////
	// Course completion
	////////////////////////////////////////////////////////////

	/**
	 * Completion date and certificate hash.
	 *
	 * @return array
	 */
	public function define_completion_tokens() {

		return array(
			$this->token( 'COMPLETION_DATE', esc_html_x( 'Completion date', 'Academy LMS', 'uncanny-automator' ), 'datetime' ),
			$this->token( 'CERTIFICATE_HASH', esc_html_x( 'Certificate hash', 'Academy LMS', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * Completion values from Academy's completion record, with or without the
	 * student's session.
	 *
	 * @param int $course_id The course ID.
	 * @param int $user_id   The user ID.
	 *
	 * @return array
	 */
	public function hydrate_completion_tokens( $course_id, $user_id ) {

		$completion = $this->helpers->get_course_completion( $user_id, $course_id );

		return array(
			'COMPLETION_DATE'  => null === $completion ? '' : (string) $completion->comment_date,
			'CERTIFICATE_HASH' => null === $completion ? '' : (string) $completion->comment_content,
		);
	}

	////////////////////////////////////////////////////////////
	// Lesson
	////////////////////////////////////////////////////////////

	/**
	 * Lesson ID and title.
	 *
	 * @return array
	 */
	public function define_lesson_tokens() {

		return array(
			$this->token( 'LESSON_ID', esc_html_x( 'Lesson ID', 'Academy LMS', 'uncanny-automator' ), 'int' ),
			$this->token( 'LESSON_TITLE', esc_html_x( 'Lesson title', 'Academy LMS', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * Lesson values.
	 *
	 * @param int $lesson_id The lesson ID.
	 *
	 * @return array
	 */
	public function hydrate_lesson_tokens( $lesson_id ) {

		$lesson_id = absint( $lesson_id );

		return array(
			'LESSON_ID'    => $lesson_id,
			'LESSON_TITLE' => $this->helpers->get_lesson_title( $lesson_id ),
		);
	}

	////////////////////////////////////////////////////////////
	// Quiz
	////////////////////////////////////////////////////////////

	/**
	 * Quiz, course and result tokens for the quiz triggers.
	 *
	 * @return array
	 */
	public function define_quiz_tokens() {

		return array_merge(
			array(
				$this->token( 'QUIZ_ID', esc_html_x( 'Quiz ID', 'Academy LMS', 'uncanny-automator' ), 'int' ),
				$this->token( 'QUIZ_TITLE', esc_html_x( 'Quiz title', 'Academy LMS', 'uncanny-automator' ), 'text' ),
			),
			$this->define_course_tokens( array( 'COURSE_ID', 'COURSE_TITLE' ) ),
			array(
				$this->token( 'QUIZ_PERCENTAGE', esc_html_x( 'Earned percentage', 'Academy LMS', 'uncanny-automator' ), 'float' ),
				$this->token( 'QUIZ_ATTEMPT_DATE', esc_html_x( 'Attempt date', 'Academy LMS', 'uncanny-automator' ), 'datetime' ),
				$this->token( 'QUIZ_PASSING_GRADE', esc_html_x( 'Passing grade', 'Academy LMS', 'uncanny-automator' ), 'float' ),
			)
		);
	}

	/**
	 * Quiz values from the user's latest attempt.
	 *
	 * @param int $quiz_id   The quiz ID.
	 * @param int $user_id   The user ID.
	 * @param int $course_id The course ID.
	 *
	 * @return array
	 */
	public function hydrate_quiz_tokens( $quiz_id, $user_id, $course_id ) {

		$quiz_id = absint( $quiz_id );
		$exists  = 0 !== $quiz_id && null !== get_post( $quiz_id );
		$attempt = $this->helpers->get_latest_quiz_attempt( $user_id, $course_id, $quiz_id );
		$grade   = $exists ? get_post_meta( $quiz_id, 'academy_quiz_passing_grade', true ) : '';

		return array_merge(
			array(
				'QUIZ_ID'    => $exists ? $quiz_id : 0,
				'QUIZ_TITLE' => $exists ? get_the_title( $quiz_id ) : '',
			),
			$this->hydrate_course_tokens( $course_id, array( 'COURSE_ID', 'COURSE_TITLE' ) ),
			array(
				'QUIZ_PERCENTAGE'    => $attempt['percentage'],
				'QUIZ_ATTEMPT_DATE'  => $attempt['date'],
				'QUIZ_PASSING_GRADE' => is_numeric( $grade ) ? (float) $grade : '',
			)
		);
	}

	////////////////////////////////////////////////////////////
	// Shared
	////////////////////////////////////////////////////////////

	/**
	 * One trigger token definition.
	 *
	 * @param string $id   The token ID.
	 * @param string $name The token name.
	 * @param string $type The token type.
	 *
	 * @return array
	 */
	public function token( $id, $name, $type ) {

		return array(
			'tokenId'   => $id,
			'tokenName' => $name,
			'tokenType' => $type,
		);
	}

	/**
	 * Definitions for the asked ids, in the asked order.
	 *
	 * @param array    $all The definitions as `id => [ name, type ]`.
	 * @param string[] $ids The ids asked for.
	 *
	 * @return array
	 */
	private function definitions( $all, $ids ) {

		$tokens = array();

		foreach ( $ids as $id ) {
			if ( isset( $all[ $id ] ) ) {
				$tokens[] = $this->token( $id, $all[ $id ][0], $all[ $id ][1] );
			}
		}

		return $tokens;
	}
}
