<?php
/**
 * A row is updated in a Google Sheets spreadsheet
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Google_Sheet_Row_Updated
 *
 * A row whose key the sheet already had, with a new value in at least one of
 * the columns this recipe watches. Recipes on one sheet share one watched list,
 * so a change to another recipe's column alone does not run this one.
 *
 * The platform delivers the row (Google_Sheet_Event_Fanout); this trigger only
 * decides which recipes it belongs to and fills their tokens.
 *
 * @since 8.3.0
 *
 * @property Google_Sheet_Helpers $helpers
 * @property Google_Sheet_Api_Caller $api
 *
 * @package Uncanny_Automator\Integrations\Google_Sheet
 */
class Google_Sheet_Row_Updated extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLESHEET_ROW_UPDATED', 'GOOGLESHEET' )
			->trigger_meta( 'GSSPREADSHEET' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_sheets_row_updated', 10, 3 );
	}

	/**
	 * Setup the trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Spreadsheet */
				esc_html_x( 'A row is updated in {{a spreadsheet:%1$s}}', 'Google Sheets', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A row is updated in {{a spreadsheet}}', 'Google Sheets', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_watchable_spreadsheet_field(),
			$this->helpers->get_worksheet_field(),
			$this->helpers->get_key_columns_field(),
			$this->helpers->get_key_check_field(),
			$this->helpers->get_watched_columns_field(
				esc_html_x( 'Runs when any of these columns change. Their values become tokens.', 'Google Sheets', 'uncanny-automator' ) . ' ' . $this->helpers->row_trigger_timing_help()
			),
		);
	}

	/**
	 * One token for each key column, the fixed row tokens, then one for each
	 * column this recipe watches.
	 *
	 * @param array $trigger Trigger data.
	 * @param array $tokens  Existing tokens.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		$meta = isset( $trigger['meta'] ) && is_array( $trigger['meta'] ) ? $trigger['meta'] : array();

		return array_merge( Google_Sheet_Row_Tokens::define_row_tokens( $this->helpers->key_headers( $meta ), $this->helpers->watched_headers( $meta ), true ), $tokens );
	}

	/**
	 * A row of the recipe's sheet, delivered on the connection the row triggers
	 * watch.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $row, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$meta = isset( $trigger['meta'] ) && is_array( $trigger['meta'] ) ? $trigger['meta'] : array();

		return ( new Google_Sheet_Row_Match( $this->helpers ) )->matches( $meta, $hook_args[0] ?? null, true )
			&& $this->helpers->delivered_on_trigger_connection( $hook_args[2] ?? null );
	}

	/**
	 * Hydrate the row's tokens and the Spreadsheet and Worksheet field tokens, and
	 * show the row's key columns and this recipe's changed columns on the run's log.
	 *
	 * @param array $completed_trigger Completed trigger data.
	 * @param array $hook_args         ( $row, $event_id, $connection_id ).
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$meta    = isset( $completed_trigger['meta'] ) && is_array( $completed_trigger['meta'] ) ? $completed_trigger['meta'] : array();
		$row     = $hook_args[0] ?? null;
		$keys    = $this->helpers->key_headers( $meta );
		$watched = $this->helpers->watched_headers( $meta );

		Google_Sheet_Row_Log::record( $this->trigger_records, $row, $keys, $watched, true );

		return $this->with_field_tokens( $completed_trigger, array_merge( Google_Sheet_Row_Tokens::hydrate_row_tokens( $row, $keys, $watched, true ), Google_Sheet_Row_Tokens::hydrate_field_tokens( $meta ) ) );
	}

	/**
	 * The platform event, this recipe and this trigger: a repeat of the same run
	 * is charged once.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger   The trigger that is completing.
	 * @param array $hook_args ( $row, $event_id, $connection_id ).
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		$event_id   = $hook_args[1] ?? null;
		$recipe_id  = is_numeric( $this->recipe_id ) ? (int) $this->recipe_id : 0;
		$trigger_id = is_numeric( $trigger['ID'] ?? null ) ? (int) $trigger['ID'] : 0;

		if ( ! is_string( $event_id ) || 1 !== preg_match( '/\A[0-9a-f]{64}\z/', $event_id ) || 1 > $recipe_id || 1 > $trigger_id ) {
			return null;
		}

		return $event_id . ':' . $recipe_id . ':' . $trigger_id;
	}
}
