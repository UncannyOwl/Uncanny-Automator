<?php
/**
 * Google Sheets Target Shape
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * A watched sheet as the platform's Sheets target policy takes it: schema 2,
 * the spreadsheet, the worksheet's tab id, the header row, a key of one to
 * three headers that together tell the rows apart, and the watched headers.
 * Header and key case and whitespace are kept; the key and watched headers
 * are sorted in byte order. Schema 1 (one `key_header`) is refused.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'spreadsheet_id', 'tab_id', 'header_row', 'key_headers', 'watched_headers' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When the platform would refuse the sheet.
	 */
	public function canonical( array $values ): array {
		if ( 2 !== $values['schema_version']
			|| ! Trigger_Intent_Snapshot::is_label( $values['spreadsheet_id'] )
			|| ! is_int( $values['tab_id'] ) || 0 > $values['tab_id'] || 2147483647 < $values['tab_id']
			|| ! is_int( $values['header_row'] ) || 1 > $values['header_row'] || 2147483647 < $values['header_row'] ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}
		$values['key_headers']     = Trigger_Intent_Snapshot::canonical_labels( $values['key_headers'], true, 3 );
		$values['watched_headers'] = Trigger_Intent_Snapshot::canonical_labels( $values['watched_headers'], true, Google_Sheet_Trigger_Targets::MAX_WATCHED_HEADERS );

		return array_replace( array_fill_keys( $this->members(), null ), $values );
	}
}
