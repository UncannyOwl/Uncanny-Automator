<?php

namespace Uncanny_Automator\Integrations\Metform;

/**
 * Class Metform_Entry_Recorder
 *
 * Records the MetForm entries saved in this request. The submission hook carries
 * no entry id, so the Entry ID token is the entry this request saved for the
 * hook's form, never the newest entry of that form, which can be another
 * visitor's.
 *
 * @package Uncanny_Automator\Integrations\Metform
 */
class Metform_Entry_Recorder {

	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Entry ids saved in this request, oldest first.
	 *
	 * @var int[]
	 */
	private static $entry_ids = array();

	/**
	 * @return void
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'save_post_metform-entry', array( __CLASS__, 'record' ), 10, 1 );
	}

	/**
	 * Test seam: detaches the listener and forgets the request's entries.
	 *
	 * @return void
	 */
	public static function reset_boot() {
		remove_action( 'save_post_metform-entry', array( __CLASS__, 'record' ), 10 );
		self::$booted    = false;
		self::$entry_ids = array();
	}

	/**
	 * @param int $post_id
	 *
	 * @return void
	 */
	public static function record( $post_id ) {

		$post_id = absint( $post_id );

		if ( 0 === $post_id ) {
			return;
		}

		self::$entry_ids   = array_values( array_diff( self::$entry_ids, array( $post_id ) ) );
		self::$entry_ids[] = $post_id;
	}

	/**
	 * The last entry this request saved for a form, or 0. An entry MetForm saved
	 * as a draft and never finished has no form meta, so it is not returned.
	 *
	 * @param int $form_id
	 *
	 * @return int
	 */
	public static function entry_for( $form_id ) {

		$form_id = absint( $form_id );

		if ( 0 === $form_id ) {
			return 0;
		}

		foreach ( array_reverse( self::$entry_ids ) as $entry_id ) {
			if ( absint( get_post_meta( $entry_id, 'metform_entries__form_id', true ) ) === $form_id ) {
				return $entry_id;
			}
		}

		return 0;
	}
}
