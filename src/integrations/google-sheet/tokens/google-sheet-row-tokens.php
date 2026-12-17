<?php
/**
 * Google Sheets row tokens
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

/**
 * Token groups shared by the Google Sheets row triggers.
 *
 * Each trigger defines one token for each key column, the fixed tokens, then
 * one token for each column the recipe watches. A key or column token's id is
 * built from its header, so it is stable, unique inside the trigger and safe in
 * a token whatever the header holds; adding or removing another key column
 * leaves it as it is. Renaming a header in the sheet breaks its token, as it
 * breaks the match.
 *
 * Values arrive raw from the platform, typed `string`, `number`, `bool` or
 * `empty`; a date is its serial number for now.
 *
 * @since 8.3.0
 *
 * @package Uncanny_Automator\Integrations\Google_Sheet
 */
class Google_Sheet_Row_Tokens {

	/**
	 * The tokens of a row trigger whose recipe's key is `$keys` and which watches `$watched`.
	 *
	 * @param string[] $keys    The recipe's key headers, sorted.
	 * @param string[] $watched The recipe's watched headers.
	 * @param bool     $updated Whether the trigger is "a row is updated".
	 *
	 * @return array
	 */
	public static function define_row_tokens( array $keys, array $watched, $updated ) {
		$tokens = array();
		foreach ( $keys as $header ) {
			$tokens[] = array(
				'tokenId'   => self::key_token_id( $header ),
				/* translators: %s: A key column's header */
				'tokenName' => sprintf( esc_html_x( '%s (key)', 'Google Sheets', 'uncanny-automator' ), $header ),
				'tokenType' => 'text',
			);
		}

		$tokens[] = array(
			'tokenId'   => 'GSROW_NUMBER',
			'tokenName' => esc_html_x( 'Row number', 'Google Sheets', 'uncanny-automator' ),
			'tokenType' => 'int',
		);

		if ( $updated ) {
			$tokens[] = array(
				'tokenId'   => 'GSROW_CHANGED_COLUMNS',
				'tokenName' => esc_html_x( 'Changed columns', 'Google Sheets', 'uncanny-automator' ),
				'tokenType' => 'text',
			);
		}

		$tokens[] = array(
			'tokenId'   => 'GSROW_OBSERVED_AT',
			'tokenName' => esc_html_x( 'Time the change was seen', 'Google Sheets', 'uncanny-automator' ),
			'tokenType' => 'text',
		);

		foreach ( $watched as $header ) {
			$tokens[] = array(
				'tokenId'   => self::column_token_id( $header ),
				'tokenName' => $header,
				'tokenType' => 'text',
			);
		}

		return $tokens;
	}

	/**
	 * Every token of define_row_tokens(), with its value from `$row`: '' or 0 when
	 * the row does not carry it. Key values are read from `keys` by header.
	 *
	 * @param mixed    $row     The row event the fanout passed.
	 * @param string[] $keys    The recipe's key headers, sorted.
	 * @param string[] $watched The recipe's watched headers.
	 * @param bool     $updated Whether the trigger is "a row is updated".
	 *
	 * @return array
	 */
	public static function hydrate_row_tokens( $row, array $keys, array $watched, $updated ) {
		$row    = is_array( $row ) ? $row : array();
		$cells  = self::cells_by_header( $row['keys'] ?? array() );
		$tokens = array();
		foreach ( $keys as $header ) {
			$tokens[ self::key_token_id( $header ) ] = $cells[ $header ] ?? '';
		}

		$tokens['GSROW_NUMBER'] = isset( $row['row_number'] ) && is_int( $row['row_number'] ) ? $row['row_number'] : 0;

		if ( $updated ) {
			$changed                         = isset( $row['changed_columns'] ) && is_array( $row['changed_columns'] ) ? $row['changed_columns'] : array();
			$tokens['GSROW_CHANGED_COLUMNS'] = implode( ', ', array_values( array_intersect( array_filter( $changed, 'is_string' ), $watched ) ) );
		}

		$tokens['GSROW_OBSERVED_AT'] = isset( $row['observed_at'] ) && is_string( $row['observed_at'] ) ? $row['observed_at'] : '';

		$values = self::cells_by_header( $row['values'] ?? array() );
		foreach ( $watched as $header ) {
			$tokens[ self::column_token_id( $header ) ] = $values[ $header ] ?? '';
		}

		return $tokens;
	}

	/**
	 * The Spreadsheet and Worksheet field tokens. The token picker offers them
	 * from the fields themselves (`{trigger_id}:{CODE}:GSSPREADSHEET`), so they
	 * are hydrated here and never defined: each holds the name the builder saved
	 * with its field, or the field's value when the recipe holds no name.
	 *
	 * @since 8.3.0
	 *
	 * @param array $meta The trigger's meta.
	 *
	 * @return array{GSSPREADSHEET: string, GSWORKSHEET: string}
	 */
	public static function hydrate_field_tokens( array $meta ) {
		$tokens = array();
		foreach ( array( 'GSSPREADSHEET', 'GSWORKSHEET' ) as $option_code ) {
			$name  = $meta[ $option_code . '_readable' ] ?? '';
			$value = $meta[ $option_code ] ?? '';

			$tokens[ $option_code ] = is_string( $name ) && '' !== $name ? $name : ( is_scalar( $value ) ? (string) $value : '' );
		}

		return $tokens;
	}

	/**
	 * A key token's id: stable for its header and unique inside the trigger.
	 *
	 * @param string $header The key column's header.
	 *
	 * @return string
	 */
	public static function key_token_id( $header ) {
		return 'GSROW_KEY_' . substr( md5( $header ), 0, 12 );
	}

	/**
	 * A column token's id: stable for its header and unique inside the trigger.
	 *
	 * @param string $header The column's header.
	 *
	 * @return string
	 */
	public static function column_token_id( $header ) {
		return 'GSROW_COL_' . substr( md5( $header ), 0, 12 );
	}

	/**
	 * Typed cells (`header`, `type`, `value`) as text, by header: as the
	 * tokens hold them, and as the run's log shows them (Google_Sheet_Row_Log).
	 *
	 * @param mixed $cells The row event's `keys` or `values`.
	 *
	 * @return array<string, string>
	 */
	public static function cells_by_header( $cells ) {
		$text = array();
		foreach ( (array) $cells as $cell ) {
			if ( is_array( $cell ) && isset( $cell['header'] ) && is_string( $cell['header'] ) ) {
				$text[ $cell['header'] ] = self::text( $cell['type'] ?? '', $cell['value'] ?? null );
			}
		}

		return $text;
	}

	/**
	 * A raw typed value as text: a string as it is, a number as its digits with no
	 * exponent and no trailing zeros, a boolean as TRUE or FALSE as Sheets shows
	 * it, an empty cell as ''. Anything else is ''.
	 *
	 * @param mixed $type  The platform's type.
	 * @param mixed $value The raw value.
	 *
	 * @return string
	 */
	private static function text( $type, $value ) {
		if ( 'string' === $type ) {
			return is_string( $value ) ? $value : '';
		}
		if ( 'bool' === $type ) {
			return is_bool( $value ) ? ( $value ? 'TRUE' : 'FALSE' ) : '';
		}
		if ( 'number' === $type ) {
			return self::number( $value );
		}

		return '';
	}

	/**
	 * A JSON number as its plain digits, to 15 significant digits.
	 *
	 * @param mixed $value The raw number.
	 *
	 * @return string
	 */
	private static function number( $value ) {
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		if ( ! is_float( $value ) || ! is_finite( $value ) ) {
			return '';
		}
		if ( 0.0 === $value ) {
			return '0';
		}

		$decimals = max( 0, 14 - (int) floor( log10( abs( $value ) ) ) );
		$text     = sprintf( '%.' . $decimals . 'F', $value );

		return false === strpos( $text, '.' ) ? $text : rtrim( rtrim( $text, '0' ), '.' );
	}
}
