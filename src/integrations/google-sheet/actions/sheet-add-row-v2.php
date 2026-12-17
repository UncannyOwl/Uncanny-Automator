<?php
namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\Recipe\App_Action;
use Uncanny_Automator\App_Integrations\App_V3_Route_Writes;
use Exception;

/**
 * Google Sheets - Create a row in a Google Sheet (V2)
 *
 * @package Uncanny_Automator\Integrations\Google_Sheet
 * @since 5.0
 *
 * @property Google_Sheet_Helpers $helpers
 * @property Google_Sheet_Api_Caller $api
 */
class GOOGLESHEET_ADD_ROW_V2 extends App_Action {

	// A /v3 write the platform takes as a job yields no tokens: its completion only finishes the step.
	use \Uncanny_Automator\Recipe\Background_Job_Without_Tokens;

	use App_V3_Route_Writes;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLESHEET' );
		$this->set_action_code( 'SHEET_ADD_ROW_V2' );
		$this->set_action_meta( 'SHEET_ADD_ROW_V2_META' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		// The pill names the spreadsheet field, whose readable value fills it; the
		// action meta is the options group, which no field carries.
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Google Sheet
				esc_html_x( 'Create a row in {{a Google Sheet:%1$s}}', 'Google Sheet', 'uncanny-automator' ),
				'GSSPREADSHEET'
			)
		);
		$this->set_readable_sentence( esc_html_x( 'Create a row in {{a Google Sheet}}', 'Google Sheet', 'uncanny-automator' ) );
		$this->set_background_processing( true );
	}

	/**
	 * Get options for the action.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_spreadsheet_field(),
			$this->helpers->get_worksheet_field(),
			array(
				'option_code'       => 'WORKSHEET_FIELDS',
				'input_type'        => 'repeater',
				'relevant_tokens'   => array(),
				'label'             => esc_html_x( 'Row', 'Google Sheets', 'uncanny-automator' ),
				'description'       => '',
				'required'          => true,
				'add_row_button'    => esc_html_x( 'Add pair', 'Google Sheets', 'uncanny-automator' ),
				'remove_row_button' => esc_html_x( 'Remove pair', 'Google Sheets', 'uncanny-automator' ),
				'hide_actions'      => true,
				'default_value'     => array(
					array(
						'GS_COLUMN_NAME'  => '',
						'GS_COLUMN_VALUE' => '',
					),
				),
				'fields'            => array(
					array(
						'option_code' => 'GS_COLUMN_NAME',
						'label'       => esc_html_x( 'Column', 'Google Sheets', 'uncanny-automator' ),
						'input_type'  => 'text',
						'required'    => true,
						'read_only'   => true,
						'options'     => array(),
					),
					array(
						'option_code' => 'GS_COLUMN_VALUE',
						'label'       => esc_html_x( 'Value', 'Google Sheets', 'uncanny-automator' ),
						'input_type'  => 'text',
						'options'     => array(),
					),
				),
				'remote_data'       => $this->helpers->remote_data_with_mapping_column(
					$this->helpers->remote_data_parent_config( 'worksheets_columns', array( 'GSWORKSHEET' ) ),
					'GS_COLUMN_NAME'
				),
			),
		);
	}

	/**
	 * Process the action.
	 *
	 * @param int   $user_id
	 * @param array $action_data
	 * @param int   $recipe_id
	 * @param array $args
	 * @param       $parsed
	 *
	 * @return boolean
	 * @throws Exception If failed to create row in Google Sheets.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		$spreadsheet     = $this->get_parsed_meta_value( 'GSSPREADSHEET', $action_data );
		$worksheet       = $this->get_parsed_meta_value( 'GSWORKSHEET', $action_data );
		$worksheet_field = $this->get_parsed_meta_value( 'WORKSHEET_FIELDS', $action_data );
		$fields          = json_decode( $worksheet_field, true );
		$row_data        = array();
		$check_all_empty = true;

		// Backwards compatibility.
		$worksheet = $this->helpers->calculate_hash( $worksheet );

		/**
		 * Filter to disable tokens HTML.
		 *
		 * @param boolean true to disable tokens HTML.
		 * @return boolean
		 *
		 * @example
		 * add_filter( 'automator_google_sheets_disable_tokens_html', '__return_false' );
		 */
		$strip_html = apply_filters( 'automator_google_sheets_disable_tokens_html', true );
		$names      = $this->saved_column_names( $action_data );

		foreach ( $fields as $index => $field ) {
			$key   = $names[ $index ] ?? $field['GS_COLUMN_NAME'];
			$value = $field['GS_COLUMN_VALUE'];
			$value = $strip_html ? wp_strip_all_tags( $value ) : $value;

			$row_data[ $key ] = $value;

			if ( ! empty( $value ) ) {
				$check_all_empty = false;
			}
		}

		if ( $check_all_empty ) {
			throw new Exception( esc_html_x( 'Trying to add an empty row.', 'Google Sheets', 'uncanny-automator' ) );
		}

		// Make the API request
		$response = $this->api->append_row( $spreadsheet, $worksheet, $row_data, $action_data );

		// The platform took the row as a background job: the step waits for it.
		if ( $this->deferred( $response ) ) {
			return true;
		}

		if ( empty( $response['data'] ) ) {
			throw new Exception( esc_html_x( 'Failed to create row in Google Sheet', 'Google Sheet', 'uncanny-automator' ) );
		}

		return true;
	}

	/**
	 * Each row's column name as the recipe saved it, by the row's position.
	 * A name is the sheet's header text, which the platform matches byte for
	 * byte, so it is read from the saved meta: the token parser, which runs
	 * every cell of the parsed meta through stripcslashes() and shortcodes,
	 * would change a header such as `Path\Name` or `[video]`.
	 *
	 * @since 8.3.0
	 *
	 * @param array $action_data The action data.
	 *
	 * @return array<int|string, string> Row position => name; empty when the saved rows cannot be read.
	 */
	private function saved_column_names( $action_data ) {
		$saved = $action_data['meta']['WORKSHEET_FIELDS'] ?? '';
		$rows  = is_string( $saved ) ? json_decode( $saved, true ) : $saved;
		$names = array();

		foreach ( is_array( $rows ) ? $rows : array() as $index => $row ) {
			if ( is_array( $row ) && isset( $row['GS_COLUMN_NAME'] ) && is_scalar( $row['GS_COLUMN_NAME'] ) ) {
				$names[ $index ] = (string) $row['GS_COLUMN_NAME'];
			}
		}

		return $names;
	}
}
