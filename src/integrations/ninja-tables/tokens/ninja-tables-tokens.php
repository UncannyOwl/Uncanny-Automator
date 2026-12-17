<?php

namespace Uncanny_Automator\Integrations\Ninja_Tables;

/**
 * Class Ninja_Tables_Tokens
 *
 * The row tokens the row triggers share: the row, its table, and one token per
 * column of the picked table ("Any table" has no column tokens).
 *
 * @package Uncanny_Automator\Integrations\Ninja_Tables
 */
class Ninja_Tables_Tokens {

	/**
	 * @var Ninja_Tables_Helpers
	 */
	private $helpers;

	/**
	 * @param Ninja_Tables_Helpers $helpers
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * @param mixed $selected The trigger's Table selection.
	 *
	 * @return array
	 */
	public function row_definitions( $selected ) {

		$tokens = array(
			array(
				'tokenId'   => 'ROW_ID',
				'tokenName' => esc_html_x( 'Row ID', 'Ninja Tables', 'uncanny-automator' ),
				'tokenType' => 'int',
			),
			array(
				'tokenId'   => 'TABLE_ID',
				'tokenName' => esc_html_x( 'Table ID', 'Ninja Tables', 'uncanny-automator' ),
				'tokenType' => 'int',
			),
			array(
				'tokenId'   => 'TABLE_TITLE',
				'tokenName' => esc_html_x( 'Table title', 'Ninja Tables', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'ROW_OWNER_ID',
				'tokenName' => esc_html_x( 'Row owner ID', 'Ninja Tables', 'uncanny-automator' ),
				'tokenType' => 'int',
			),
			array(
				'tokenId'   => 'ROW_CREATED_AT',
				'tokenName' => esc_html_x( 'Created at', 'Ninja Tables', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'ROW_VALUES',
				'tokenName' => esc_html_x( 'All row values (JSON)', 'Ninja Tables', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
		);

		foreach ( $this->helpers->columns( $this->selected_table_id( $selected ) ) as $key => $name ) {
			$tokens[] = array(
				'tokenId'   => $this->column_token_id( $key ),
				'tokenName' => $name,
				'tokenType' => 'text',
			);
		}

		return $tokens;
	}

	/**
	 * The full keyset of row_definitions().
	 *
	 * @param mixed $selected   The trigger's Table selection.
	 * @param mixed $row_id
	 * @param mixed $table_id
	 * @param mixed $values     Column key => cell.
	 * @param mixed $owner_id
	 * @param mixed $created_at
	 *
	 * @return array
	 */
	public function row_values( $selected, $row_id, $table_id, $values, $owner_id, $created_at ) {

		$table_id = $this->helpers->positive_id( $table_id );
		$values   = is_array( $values ) ? $values : array();

		$tokens = array(
			'ROW_ID'         => $this->helpers->positive_id( $row_id ),
			'TABLE_ID'       => $table_id,
			'TABLE_TITLE'    => $this->helpers->table_title( $table_id ),
			'ROW_OWNER_ID'   => $this->helpers->positive_id( $owner_id ),
			'ROW_CREATED_AT' => is_scalar( $created_at ) ? (string) $created_at : '',
			'ROW_VALUES'     => empty( $values ) ? '' : (string) wp_json_encode( $values ),
		);

		foreach ( array_keys( $this->helpers->columns( $this->selected_table_id( $selected ) ) ) as $key ) {
			$tokens[ $this->column_token_id( $key ) ] = $this->helpers->cell_text( $values[ $key ] ?? '' );
		}

		return $tokens;
	}

	/**
	 * Row tokens for a row hook's arguments. Fields the call site left out
	 * (the owner on an update from the front end, the creation time on any
	 * update) come from the stored row.
	 *
	 * @param mixed $selected   The trigger's Table selection.
	 * @param mixed $row_id
	 * @param mixed $table_id
	 * @param mixed $attributes The hook's row attributes.
	 *
	 * @return array
	 */
	public function row_values_from_hook( $selected, $row_id, $table_id, $attributes ) {

		$attributes = is_array( $attributes ) ? $attributes : array();
		$values     = json_decode( (string) ( $attributes['value'] ?? '' ), true );
		$owner_id   = $attributes['owner_id'] ?? null;
		$created_at = $attributes['created_at'] ?? null;

		if ( null === $owner_id || null === $created_at ) {
			$stored     = $this->helpers->find_row( $table_id, $row_id );
			$owner_id   = $owner_id ?? ( $stored['owner_id'] ?? 0 );
			$created_at = $created_at ?? ( $stored['created_at'] ?? '' );
		}

		return $this->row_values( $selected, $row_id, $table_id, $values, $owner_id, $created_at );
	}

	/**
	 * @param mixed $selected
	 *
	 * @return int The picked table, or 0 for "Any table" and no selection.
	 */
	private function selected_table_id( $selected ) {

		if ( '-1' === (string) $selected ) {
			return 0;
		}

		return $this->helpers->positive_id( $selected );
	}

	/**
	 * A column's token ID. A slug key is used as it is. Any other key loses the
	 * other characters, so the ID stays one token segment, and gains a short
	 * hash of itself, so two keys that differ only there keep two IDs.
	 *
	 * @param string $key
	 *
	 * @return string
	 */
	public function column_token_id( $key ) {

		$key  = (string) $key;
		$slug = preg_replace( '/[^A-Za-z0-9_\-]/', '', $key );

		return $key === $slug ? 'COLUMN_' . $slug : 'COLUMN_' . $slug . '_' . substr( md5( $key ), 0, 8 );
	}
}
