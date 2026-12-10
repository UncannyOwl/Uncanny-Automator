<?php

namespace Uncanny_Automator\Integrations\Bit_Form;

use BitApps\BitForm\Model\FormEntry;
use BitApps\BitForm\Services\Admin\Helpers as Bit_Form_Admin_Helpers;
use BitApps\BitForm\Services\Form\PaidEntryWindow;

/**
 * Class Bit_Form_Entry_Dispatcher (R17)
 *
 * Tells a new submission apart from an edit of an existing entry.
 *
 * Bit Form fires `bitform_submit_success` on the edit path as well as the
 * submit path, right before `bitform_update_success`, and a saved draft is
 * finished through the edit path. So:
 *
 * 1. `bitform_update_entry` fires before every entry update: the entry's status
 *    is recorded, `''` when it can't be read, and the first status recorded in
 *    the request is kept. So is whether this request is the visitor's final
 *    submit after a payment webhook finished the draft (Bit Form 3.5.0): the
 *    entry's paid-entry window is open and the request carries the entry's own
 *    token, Bit Form's own test for that submit.
 * 2. `bitform_after_update_entry_success` fires only after the write: the entry
 *    is marked written, and the paid-final-submit test is made again. A webhook
 *    writes the entry's status a moment before it opens the window, so a submit
 *    that read the status in between sees the window open by now.
 * 3. `bitform_submit_success` fires `automator_bit_form_entry_created` for a
 *    submission: an entry step 1 found a draft (`'9'`), or the paid final
 *    submit, unless an earlier request already counted the entry. Counting it
 *    leaves a claim for an hour, longer than Bit Form's paid-entry window, so a
 *    second post of the entry while the window is still open is an edit.
 * 4. `bitform_update_success` fires `automator_bit_form_entry_updated` only for
 *    an entry step 2 marked written that is not a submission.
 *
 * Each request decides once per entry whether it is a submission.
 *
 * @package Uncanny_Automator\Integrations\Bit_Form
 */
class Bit_Form_Entry_Dispatcher {

	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Entry status before this request's first update, by entry id.
	 *
	 * @var array<int,string>
	 */
	private static $status = array();

	/**
	 * Entries this request updated, by entry id.
	 *
	 * @var array<int,bool>
	 */
	private static $written = array();

	/**
	 * Entries this request posts as the visitor's final submit after a payment
	 * webhook finished the draft, by entry id.
	 *
	 * @var array<int,bool>
	 */
	private static $paid_finish = array();

	/**
	 * Whether this request's update of the entry is a submission, decided once,
	 * by entry id.
	 *
	 * @var array<int,bool>
	 */
	private static $submission = array();

	/**
	 * The entry token tests post; null reads the request.
	 *
	 * @var string|null
	 */
	private static $posted_token = null;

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

		add_action( 'bitform_update_entry', array( __CLASS__, 'record_status' ), 10, 4 );
		add_action( 'bitform_after_update_entry_success', array( __CLASS__, 'mark_written' ), 10, 4 );
		add_action( 'bitform_submit_success', array( __CLASS__, 'submitted' ), 10, 4 );
		add_action( 'bitform_update_success', array( __CLASS__, 'updated' ), 10, 4 );
	}

	/**
	 * Test seam.
	 *
	 * @return void
	 */
	public static function reset_boot() {

		remove_action( 'bitform_update_entry', array( __CLASS__, 'record_status' ), 10 );
		remove_action( 'bitform_after_update_entry_success', array( __CLASS__, 'mark_written' ), 10 );
		remove_action( 'bitform_submit_success', array( __CLASS__, 'submitted' ), 10 );
		remove_action( 'bitform_update_success', array( __CLASS__, 'updated' ), 10 );

		self::$booted       = false;
		self::$status       = array();
		self::$written      = array();
		self::$paid_finish  = array();
		self::$submission   = array();
		self::$posted_token = null;
	}

	/**
	 * Test seam: the entry token the request posts. filter_input() reads the
	 * real request, which a test can't set.
	 *
	 * @param string $token
	 *
	 * @return void
	 */
	public static function set_posted_entry_token( $token ) {
		self::$posted_token = (string) $token;
	}

	/**
	 * Step 1.
	 *
	 * @param mixed $form_manager
	 * @param mixed $values
	 * @param mixed $form_id
	 * @param mixed $entry_id
	 *
	 * @return void
	 */
	public static function record_status( $form_manager = null, $values = null, $form_id = null, $entry_id = null ) {

		$entry_id = self::id( $entry_id );

		if ( 0 === $entry_id || isset( self::$status[ $entry_id ] ) ) {
			return;
		}

		self::$status[ $entry_id ] = self::read_status( $entry_id );

		if ( self::finishes_paid_entry( $entry_id ) ) {
			self::$paid_finish[ $entry_id ] = true;
		}
	}

	/**
	 * Step 2.
	 *
	 * @param mixed $form_manager
	 * @param mixed $values
	 * @param mixed $form_id
	 * @param mixed $entry_id
	 *
	 * @return void
	 */
	public static function mark_written( $form_manager = null, $values = null, $form_id = null, $entry_id = null ) {

		$entry_id = self::id( $entry_id );

		if ( 0 === $entry_id ) {
			return;
		}

		self::$written[ $entry_id ] = true;

		if ( ! isset( self::$paid_finish[ $entry_id ] ) && self::finishes_paid_entry( $entry_id ) ) {
			self::$paid_finish[ $entry_id ] = true;
		}
	}

	/**
	 * Step 3.
	 *
	 * @param mixed $form_id
	 * @param mixed $entry_id
	 * @param mixed $data
	 * @param mixed $files
	 *
	 * @return void
	 */
	public static function submitted( $form_id = null, $entry_id = null, $data = null, $files = null ) {

		$form_id  = self::id( $form_id );
		$entry_id = self::id( $entry_id );

		if ( 0 === $form_id || 0 === $entry_id || self::is_edit( $entry_id ) ) {
			return;
		}

		// A submission finished through the update path is claimed, so it is counted once.
		if ( isset( self::$status[ $entry_id ] ) ) {
			set_transient( self::claim_key( $entry_id ), 1, HOUR_IN_SECONDS );
		}

		do_action( 'automator_bit_form_entry_created', $form_id, $entry_id, self::arr( $data ), self::arr( $files ) );
	}

	/**
	 * Step 4.
	 *
	 * @param mixed $form_id
	 * @param mixed $entry_id
	 * @param mixed $data
	 * @param mixed $files
	 *
	 * @return void
	 */
	public static function updated( $form_id = null, $entry_id = null, $data = null, $files = null ) {

		$form_id  = self::id( $form_id );
		$entry_id = self::id( $entry_id );

		if ( 0 === $form_id || 0 === $entry_id || ! isset( self::$written[ $entry_id ] ) || ! self::is_edit( $entry_id ) ) {
			return;
		}

		do_action( 'automator_bit_form_entry_updated', $form_id, $entry_id, self::arr( $data ), self::arr( $files ) );
	}

	/**
	 * Did this request update an entry it doesn't count as a submission?
	 *
	 * @param int $entry_id
	 *
	 * @return bool
	 */
	private static function is_edit( $entry_id ) {
		return isset( self::$status[ $entry_id ] ) && ! self::is_submission( $entry_id );
	}

	/**
	 * Is this request's update of the entry a submission? A draft's final submit,
	 * or the visitor's final submit of a paid entry, unless an earlier request
	 * already counted the entry. Decided once per request.
	 *
	 * @param int $entry_id
	 *
	 * @return bool
	 */
	private static function is_submission( $entry_id ) {

		if ( ! isset( self::$submission[ $entry_id ] ) ) {
			$finishes = '9' === ( self::$status[ $entry_id ] ?? null ) || isset( self::$paid_finish[ $entry_id ] );

			self::$submission[ $entry_id ] = $finishes && false === get_transient( self::claim_key( $entry_id ) );
		}

		return self::$submission[ $entry_id ];
	}

	/**
	 * The claim a counted submission leaves.
	 *
	 * @param int $entry_id
	 *
	 * @return string
	 */
	private static function claim_key( $entry_id ) {
		return 'automator_bit_form_entry_counted_' . $entry_id;
	}

	/**
	 * Is this request the visitor's final submit of a paid entry? Bit Form 3.5.0
	 * opens the entry's paid-entry window when a payment webhook finishes a
	 * draft, and only the entry's own token may then post it once more.
	 *
	 * @param int $entry_id
	 *
	 * @return bool
	 */
	private static function finishes_paid_entry( $entry_id ) {

		if ( ! class_exists( PaidEntryWindow::class ) || ! is_callable( array( Bit_Form_Admin_Helpers::class, 'isTokenOfEntry' ) ) ) {
			return false;
		}

		return PaidEntryWindow::isOpen( $entry_id ) && Bit_Form_Admin_Helpers::isTokenOfEntry( self::posted_entry_token(), $entry_id );
	}

	/**
	 * The entry token the request posted. Bit Form's form sends it in the query
	 * string; Bit Form reads it from either.
	 *
	 * @return string
	 */
	private static function posted_entry_token() {

		if ( null !== self::$posted_token ) {
			return self::$posted_token;
		}

		$token = automator_filter_input( 'entryToken' );

		return '' !== $token ? $token : automator_filter_input( 'entryToken', INPUT_POST );
	}

	/**
	 * The entry's status as Bit Form returns it (a string), or `''`.
	 *
	 * @param int $entry_id
	 *
	 * @return string
	 */
	private static function read_status( $entry_id ) {

		if ( ! class_exists( FormEntry::class ) ) {
			return '';
		}

		$rows = FormEntry::rowsWhere( array( 'id' => $entry_id ), array( 'status' ) );
		$row  = is_array( $rows ) ? reset( $rows ) : null;

		return is_object( $row ) && isset( $row->status ) ? (string) $row->status : '';
	}

	/**
	 * An int, or a string of digits, above 0; anything else is 0.
	 *
	 * @param mixed $value
	 *
	 * @return int
	 */
	private static function id( $value ) {

		if ( is_string( $value ) && '' !== $value && ctype_digit( $value ) ) {
			$value = (int) $value;
		}

		return is_int( $value ) && 0 < $value ? $value : 0;
	}

	/**
	 * @param mixed $value
	 *
	 * @return array
	 */
	private static function arr( $value ) {
		return is_array( $value ) ? $value : array();
	}
}
