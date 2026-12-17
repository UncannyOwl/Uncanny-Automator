<?php
/**
 * Google Sheets Row Match
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

/**
 * Whether one delivered row event belongs to a row trigger's settings.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Row_Match {

	/** @var Google_Sheet_Helpers */
	private $helpers;

	/**
	 * @param Google_Sheet_Helpers $helpers Reads the trigger's settings.
	 */
	public function __construct( Google_Sheet_Helpers $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * The same spreadsheet, tab, header row (always 1 for now) and set of key
	 * columns, compared exactly; for an updated row, at least one of the
	 * trigger's own columns changed. A missing or malformed setting, or a row
	 * that is not an array, is no match.
	 *
	 * @param array $meta    The trigger's meta.
	 * @param mixed $row     The row event the fanout passed.
	 * @param bool  $updated Whether the trigger is "a row is updated".
	 *
	 * @return bool
	 */
	public function matches( array $meta, $row, $updated ) {
		if ( ! is_array( $row ) ) {
			return false;
		}

		$spreadsheet = isset( $meta['GSSPREADSHEET'] ) && is_string( $meta['GSSPREADSHEET'] ) ? $meta['GSSPREADSHEET'] : '';
		$keys        = $this->helpers->key_headers( $meta );
		$tab         = $this->helpers->tab_id( $meta );
		$watched     = $this->helpers->watched_headers( $meta );

		if ( '' === $spreadsheet || array() === $keys || null === $tab || array() === $watched ) {
			return false;
		}

		$row_spreadsheet = $row['spreadsheet_id'] ?? null;
		$row_tab         = $row['tab_id'] ?? null;

		if ( $row_spreadsheet !== $spreadsheet || $row_tab !== $tab || 1 !== ( $row['header_row'] ?? null ) || $this->row_key_headers( $row ) !== $keys ) {
			return false;
		}

		if ( ! $updated ) {
			return true;
		}

		$changed = $row['changed_columns'] ?? null;

		return is_array( $changed ) && array() !== array_intersect( $watched, array_filter( $changed, 'is_string' ) );
	}

	/**
	 * The headers of a row event's `keys`, sorted in byte order, or null when
	 * `keys` is not a list of cells that each name a header.
	 *
	 * @param array $row The row event.
	 *
	 * @return string[]|null
	 */
	private function row_key_headers( array $row ) {
		$keys = $row['keys'] ?? null;
		if ( ! is_array( $keys ) || array_values( $keys ) !== $keys ) {
			return null;
		}

		$headers = array();
		foreach ( $keys as $cell ) {
			if ( ! is_array( $cell ) || ! isset( $cell['header'] ) || ! is_string( $cell['header'] ) ) {
				return null;
			}
			$headers[] = $cell['header'];
		}

		sort( $headers, SORT_STRING );

		return $headers;
	}
}
