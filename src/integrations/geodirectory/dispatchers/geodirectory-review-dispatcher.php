<?php

namespace Uncanny_Automator\Integrations\Geodirectory;

use GeoDir_Comments;
use WP_Comment;

/**
 * Class Geodirectory_Review_Dispatcher
 *
 * Fires `automator_geodirectory_review_submitted` once for a new review.
 *
 * GeoDirectory's own event, `geodir_after_save_comment`, carries `$_REQUEST`
 * and a string, never a comment id, and fires for REST updates, imports,
 * replies, spam, trash and rating 0 too. So a capture opens only for a
 * comment with no review row yet, right before GeoDirectory's listener, and
 * closes right after it:
 *
 * - `comment_post` 9 → 11 and `edit_comment` 9 → 11 around GeoDirectory's 10;
 * - `rest_insert_comment` 0 → 2 around its 1, for creates only.
 *
 * A request GeoDirectory's CSV review import marks opens nothing.
 *
 * @package Uncanny_Automator\Integrations\Geodirectory
 */
class Geodirectory_Review_Dispatcher {

	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * The comment whose save GeoDirectory is processing.
	 *
	 * @var int
	 */
	private static $open = 0;

	/**
	 * Set once GeoDirectory starts a CSV review import in this request.
	 *
	 * @var bool
	 */
	private static $importing = false;

	/**
	 * Comment ids fired in this request.
	 *
	 * @var array<int,bool>
	 */
	private static $fired = array();

	/**
	 * Idempotent: load_shared_hooks() may run more than once per request.
	 *
	 * @return void
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'comment_post', array( __CLASS__, 'open' ), 9, 1 );
		add_action( 'edit_comment', array( __CLASS__, 'open' ), 9, 1 );
		add_action( 'rest_insert_comment', array( __CLASS__, 'open_rest' ), 0, 3 );

		add_action( 'comment_post', array( __CLASS__, 'close' ), 11, 0 );
		add_action( 'edit_comment', array( __CLASS__, 'close' ), 11, 0 );
		add_action( 'rest_insert_comment', array( __CLASS__, 'close' ), 2, 0 );

		add_action( 'geodir_pre_import_review_data', array( __CLASS__, 'mark_import' ), 10, 0 );
		add_action( 'geodir_after_save_comment', array( __CLASS__, 'dispatch' ), 10, 0 );
	}

	/**
	 * Test seam.
	 *
	 * @return void
	 */
	public static function reset_boot() {

		foreach ( array( 'comment_post', 'edit_comment' ) as $hook ) {
			remove_action( $hook, array( __CLASS__, 'open' ), 9 );
			remove_action( $hook, array( __CLASS__, 'close' ), 11 );
		}

		remove_action( 'rest_insert_comment', array( __CLASS__, 'open_rest' ), 0 );
		remove_action( 'rest_insert_comment', array( __CLASS__, 'close' ), 2 );
		remove_action( 'geodir_pre_import_review_data', array( __CLASS__, 'mark_import' ), 10 );
		remove_action( 'geodir_after_save_comment', array( __CLASS__, 'dispatch' ), 10 );

		self::$booted    = false;
		self::$open      = 0;
		self::$importing = false;
		self::$fired     = array();
	}

	/**
	 * @param int $comment_id
	 *
	 * @return void
	 */
	public static function open( $comment_id ) {

		self::$open = 0;
		$comment_id = absint( $comment_id );

		if ( self::$importing || 0 === $comment_id || ! class_exists( '\GeoDir_Comments' ) ) {
			return;
		}

		if ( false === GeoDir_Comments::get_review( $comment_id ) ) {
			self::$open = $comment_id;
		}
	}

	/**
	 * @param mixed $comment
	 * @param mixed $request
	 * @param bool  $creating
	 *
	 * @return void
	 */
	public static function open_rest( $comment, $request, $creating ) {

		if ( true !== $creating || ! $comment instanceof WP_Comment ) {
			self::$open = 0;
			return;
		}

		self::open( $comment->comment_ID );
	}

	/**
	 * @return void
	 */
	public static function close() {
		self::$open = 0;
	}

	/**
	 * @return void
	 */
	public static function mark_import() {
		self::$importing = true;
		self::$open      = 0;
	}

	/**
	 * @return void
	 */
	public static function dispatch() {

		$comment_id = self::$open;
		self::$open = 0;

		if ( 0 === $comment_id || isset( self::$fired[ $comment_id ] ) || ! class_exists( '\GeoDir_Comments' ) ) {
			return;
		}

		$comment = get_comment( $comment_id );

		if ( ! $comment instanceof WP_Comment || 0 !== absint( $comment->comment_parent ) ) {
			return;
		}

		// Approved and held only: spam and trash never fire.
		if ( ! in_array( (string) $comment->comment_approved, array( '0', '1' ), true ) ) {
			return;
		}

		$post_id = absint( $comment->comment_post_ID );

		// geodir_get_post_info() returns an empty object for any other post, so
		// GeoDirectory's own guard lets those through.
		if ( ! function_exists( 'geodir_is_gd_post_type' ) || ! geodir_is_gd_post_type( (string) get_post_type( $post_id ) ) ) {
			return;
		}

		$review = GeoDir_Comments::get_review( $comment_id );
		$rating = is_object( $review ) ? (float) $review->rating : 0.0;

		if ( 0.0 >= $rating ) {
			return;
		}

		self::$fired[ $comment_id ] = true;

		do_action( 'automator_geodirectory_review_submitted', $comment_id, $post_id, $rating, absint( $comment->user_id ) );
	}
}
