<?php
/**
 * Google Sheets Key Check Refusals
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

/**
 * Refuses to save a Google Sheets row trigger whose key the set-up check
 * refuses: a key that does not tell the tab's rows apart, a key column the
 * header row no longer has, a sheet too large, or more than three key columns.
 * The builder's save, the Agent's save tools and every other trigger save ask
 * through `automator_item_save_refusals`; the refusal is the key columns'
 * message. A check that cannot run never refuses (the lead's Q3, 2026-11-18),
 * and blank key cells only warn.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Key_Check_Refusals {

	/** @var Google_Sheet_Key_Check */
	private $check;

	/**
	 * @param Google_Sheet_Key_Check|null $check Runs the check.
	 */
	public function __construct( $check = null ) {
		$this->check = $check ?? new Google_Sheet_Key_Check( new Google_Sheet_Helpers( Google_Sheet_Integration::get_config() ) );
	}

	/**
	 * Listen to the save check of every trigger and action.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'automator_item_save_refusals', array( $this, 'refuse' ), 10, 4 );
	}

	/**
	 * The refusals a save already has, plus the key columns' when the check
	 * refuses the key of a Google Sheets row trigger.
	 *
	 * @param mixed  $refusals  Option code => message.
	 * @param string $item_type 'trigger' or 'action'.
	 * @param string $item_code The item's code.
	 * @param mixed  $values    The field values the save would store.
	 *
	 * @return mixed
	 */
	public function refuse( $refusals, $item_type, $item_code, $values ) {
		if ( 'trigger' !== $item_type || ! in_array( $item_code, array( 'GOOGLESHEET_ROW_ADDED', 'GOOGLESHEET_ROW_UPDATED' ), true ) || ! is_array( $refusals ) || ! is_array( $values ) ) {
			return $refusals;
		}

		$refusal = $this->check->verdict( $values )['refusal'];
		if ( '' !== $refusal ) {
			$refusals['GSKEYCOLUMNS'] = wp_specialchars_decode( $refusal, ENT_QUOTES );
		}

		return $refusals;
	}
}
