<?php
/**
 * Google Sheets Row Log
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\Services\Properties;

/**
 * What a row trigger's run shows of its row in the recipe log: each key
 * column, then, for an update, each of the recipe's columns that changed,
 * labelled by its header, with its value as the tokens hold it. The log shows
 * a token's value only where a later step used it, so without these a run
 * can't be matched to its row.
 *
 * They are the run's log properties, the ones Bitly and Redirect record
 * (Services\Properties, the trigger log's `properties` meta), written on this
 * run's trigger log as its tokens are hydrated. Properties dispatched for
 * `automator_trigger_completed` would land on whichever trigger completes
 * next, and a run the credit charge stops never completes.
 *
 * At most 20 properties, each label and value at most 200 characters. Only
 * headers and cell values are logged: no spreadsheet, tab, event or
 * connection id, and no credential.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Row_Log {

	/** The most properties one run shows. */
	private const MAX_PROPERTIES = 20;

	/** The most characters of a label or value; a longer one is cut to end in an ellipsis. */
	private const MAX_LENGTH = 200;

	/**
	 * Record the row's properties on the run's trigger log. Nothing outside a
	 * run (no trigger log yet) or for a row with nothing to show.
	 *
	 * @param mixed    $run     The run's trigger records, as Trigger::process() sets them.
	 * @param mixed    $row     The row event the fanout passed.
	 * @param string[] $keys    The recipe's key headers, sorted.
	 * @param string[] $watched The recipe's watched headers.
	 * @param bool     $updated Whether the trigger is "a row is updated".
	 *
	 * @return void
	 */
	public static function record( $run, $row, array $keys, array $watched, $updated ) {
		if ( ! is_array( $run ) || ! is_numeric( $run['trigger_log_id'] ?? null ) || 1 > (int) $run['trigger_log_id'] ) {
			return;
		}

		$properties = new Properties();
		foreach ( self::properties( $row, $keys, $watched, $updated ) as $property ) {
			$properties->add_item( $property );
		}

		if ( array() !== $properties->get_items() ) {
			$properties->record_trigger_properties( array( 'args' => $run ) );
		}
	}

	/**
	 * The row's properties: its key columns in the key's sorted order, then,
	 * for an update, the recipe's columns among `changed_columns` in the order
	 * the platform sent them.
	 *
	 * @param mixed    $row     The row event the fanout passed.
	 * @param string[] $keys    The recipe's key headers, sorted.
	 * @param string[] $watched The recipe's watched headers.
	 * @param bool     $updated Whether the trigger is "a row is updated".
	 *
	 * @return array<int, array{type: string, label: string, value: string|string[]}>
	 */
	public static function properties( $row, array $keys, array $watched, $updated ) {
		if ( ! is_array( $row ) ) {
			return array();
		}

		$cells     = array();
		$key_cells = Google_Sheet_Row_Tokens::cells_by_header( $row['keys'] ?? array() );
		foreach ( $keys as $header ) {
			if ( isset( $key_cells[ $header ] ) ) {
				$cells[] = array( $header, $key_cells[ $header ] );
			}
		}

		if ( $updated ) {
			$values  = Google_Sheet_Row_Tokens::cells_by_header( $row['values'] ?? array() );
			$changed = isset( $row['changed_columns'] ) && is_array( $row['changed_columns'] ) ? array_filter( $row['changed_columns'], 'is_string' ) : array();
			foreach ( array_unique( array_intersect( $changed, $watched ) ) as $header ) {
				$cells[] = array( $header, $values[ $header ] ?? '' );
			}
		}

		return array_map( array( self::class, 'property' ), array_slice( $cells, 0, self::MAX_PROPERTIES ) );
	}

	/**
	 * One cell as a property for the log's renderer, which shows the text as it
	 * is (it escapes it itself) and draws `{{…}}` in a `text` value as a token:
	 * a value holding `{{` is `textarea`, which shows plain text. The log's
	 * Properties drop an empty() value, so '' and '0' go in as a one-item
	 * list, which the log shows as its item.
	 *
	 * @param array{0: string, 1: string} $cell The header and its value as text.
	 *
	 * @return array{type: string, label: string, value: string|string[]}
	 */
	private static function property( array $cell ) {
		$value = self::bounded( $cell[1] );

		return array(
			'type'  => false === strpos( $value, '{{' ) ? 'text' : 'textarea',
			'label' => self::bounded( $cell[0] ),
			'value' => '' === $value || '0' === $value ? array( $value ) : $value,
		);
	}

	/**
	 * Text of at most MAX_LENGTH characters: a longer one keeps its first
	 * MAX_LENGTH - 1 and ends in an ellipsis.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private static function bounded( $text ) {
		if ( self::MAX_LENGTH >= mb_strlen( $text, 'UTF-8' ) ) {
			return $text;
		}

		return mb_substr( $text, 0, self::MAX_LENGTH - 1, 'UTF-8' ) . '…';
	}
}
