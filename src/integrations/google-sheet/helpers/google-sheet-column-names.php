<?php
/**
 * Google Sheets Column Names
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

/**
 * Keeps each column name of a row action's saved rows exactly as the sheet's
 * header listing gave it. The builder sends the rows as one JSON string, and
 * the save sanitizes a string as one line of text: a tag such as `<net>` is
 * dropped, a run of spaces becomes one, a `%2A` is removed, and a lone `<`
 * anywhere breaks the JSON, so the save is refused. A column name is no text
 * anyone typed but the header the platform matches byte for byte, so it is
 * stored as sent, and every other cell is sanitized on its own as the text
 * field it is. Rows sent as an array (the Agent's save tools) are stored as
 * sent already.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Column_Names {

	/**
	 * Listen to the save of both row actions' rows.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'automator_field_value_sanitized_WORKSHEET_FIELDS', array( $this, 'keep_names' ), 10, 2 );
	}

	/**
	 * The rows to store: each column name as sent, each other text cell sanitized.
	 *
	 * @param mixed $sanitized The rows as the save sanitized them.
	 * @param mixed $sent      The rows the save was sent.
	 *
	 * @return mixed
	 */
	public function keep_names( $sanitized, $sent ) {
		$rows = is_string( $sent ) ? json_decode( $sent, true ) : null;

		if ( ! is_array( $rows ) || ! wp_is_numeric_array( $rows ) ) {
			return $sanitized;
		}

		foreach ( $rows as $index => $row ) {
			if ( ! is_array( $row ) ) {
				return $sanitized;
			}

			$rows[ $index ] = $this->row( $row );
		}

		return wp_json_encode( $rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * One row: its column name as sent, its other text cells sanitized.
	 *
	 * @param array $row The row as sent.
	 *
	 * @return array
	 */
	private function row( array $row ) {
		foreach ( $row as $code => $cell ) {
			if ( 'GS_COLUMN_NAME' === $code ) {
				$row[ $code ] = is_scalar( $cell ) ? (string) $cell : '';
			} elseif ( is_string( $cell ) ) {
				$row[ $code ] = sanitize_text_field( $cell );
			}
		}

		return $row;
	}
}
