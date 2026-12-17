<?php

namespace Uncanny_Automator\Integrations\Ninja_Tables;

use NinjaTables\App\Models\NinjaTableItem;
use NinjaTables\App\Modules\DataTables\Handlers\ItemsHandler;
use NinjaTables\App\Modules\DataTables\Models\DynamicRow;
use NinjaTables\App\Services\Table\Engine;
use Throwable;
use Uncanny_Automator\Recipe\Abstract_Helpers;
use WP_Post;

/**
 * Class Ninja_Tables_Helpers
 *
 * Rows live in one of two engines: the shared items table ("footable") or a
 * table of their own ("datatables"). Engine::of() decides; only tables whose
 * provider is "default" hold rows at all.
 *
 * @package Uncanny_Automator\Integrations\Ninja_Tables
 */
class Ninja_Tables_Helpers extends Abstract_Helpers {

	/**
	 * Tables for the row triggers: only the items-table engine fires row hooks.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_footable_tables( $request ): array {
		return $this->remote_data_success( $this->table_options( true, true ) );
	}

	/**
	 * Tables whose rows the actions and the condition can reach, on either engine.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_tables_strict( $request ): array {
		return $this->remote_data_success( $this->table_options( false, false ) );
	}

	/**
	 * One repeater row per column of the selected table.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_table_column_rows_strict( $request ): array {

		$options = $this->column_options( $this->request_table_id( $request ) );
		$rows    = array();

		foreach ( $options as $option ) {
			$rows[] = array(
				'NINJA_TABLES_COLUMN' => $option['value'],
				'NINJA_TABLES_VALUE'  => '',
			);
		}

		if ( empty( $rows ) ) {
			$rows[] = array(
				'NINJA_TABLES_COLUMN' => '',
				'NINJA_TABLES_VALUE'  => '',
			);
		}

		$response         = $this->remote_data_success( array( 'fields' => $this->row_fields( $options ) ), 'field_properties' );
		$response['rows'] = $rows;

		return $response;
	}

	/**
	 * The table a remote-data request's Table field holds, typed or picked.
	 *
	 * @param mixed $request
	 *
	 * @return int
	 */
	public function request_table_id( $request ) {

		$value = (string) $request->get_field_value( 'NINJA_TABLES_TABLE' );

		if ( 'automator_custom_value' === $value ) {
			$value = (string) $request->get_field_value( 'NINJA_TABLES_TABLE_custom' );
		}

		return $this->positive_id( $value );
	}

	/**
	 * The fields of one repeater row: a column and its value.
	 *
	 * @param array $column_options
	 *
	 * @return array
	 */
	public function row_fields( $column_options ) {
		return array(
			array(
				'option_code'           => 'NINJA_TABLES_COLUMN',
				'label'                 => esc_html_x( 'Column', 'Ninja Tables', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => true,
				'supports_custom_value' => true,
				'options'               => $column_options,
			),
			array(
				'option_code' => 'NINJA_TABLES_VALUE',
				'label'       => esc_html_x( 'Value', 'Ninja Tables', 'uncanny-automator' ),
				'input_type'  => 'text',
			),
		);
	}

	/**
	 * Does this site run Ninja Tables 5.2.17 or later? The engine and row
	 * reader classes arrived in 5.2.17.
	 *
	 * @return bool
	 */
	public function engine_ready() {
		return class_exists( '\NinjaTables\App\Services\Table\Engine' );
	}

	/**
	 * Table options for a picker.
	 *
	 * @param bool $include_any   Prepend "Any table".
	 * @param bool $footable_only Only tables on the items-table engine.
	 *
	 * @return array
	 */
	public function table_options( $include_any, $footable_only ) {

		$options = array();

		if ( $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any table', 'Ninja Tables', 'uncanny-automator' ),
				'value' => '-1',
			);
		}

		foreach ( $this->row_tables() as $table ) {

			if ( $footable_only && ! $this->is_footable( $table->ID ) ) {
				continue;
			}

			$options[] = array(
				'text'  => $this->table_title( $table->ID ),
				'value' => (string) $table->ID,
			);
		}

		return $options;
	}

	/**
	 * Published tables that hold their own rows (provider "default").
	 *
	 * @return WP_Post[]
	 */
	public function row_tables() {

		$tables = get_posts(
			array(
				'post_type'   => 'ninja-table',
				'post_status' => 'publish',
				'numberposts' => -1,
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);

		return array_values(
			array_filter(
				$tables,
				function ( $table ) {
					return $this->is_default_provider( $table->ID );
				}
			)
		);
	}

	/**
	 * A published table.
	 *
	 * @param mixed $table_id
	 *
	 * @return WP_Post|null
	 */
	public function table( $table_id ) {

		$post = get_post( $this->positive_id( $table_id ) );

		if ( ! $post instanceof WP_Post || 'ninja-table' !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		return $post;
	}

	/**
	 * @param mixed $table_id
	 *
	 * @return string
	 */
	public function table_title( $table_id ) {

		$table_id = $this->positive_id( $table_id );
		$title    = 0 < $table_id ? (string) get_post_field( 'post_title', $table_id ) : '';

		if ( '' === $title && 0 < $table_id ) {
			/* translators: %d: Table ID */
			$title = sprintf( esc_html_x( 'Table %d', 'Ninja Tables', 'uncanny-automator' ), $table_id );
		}

		return $title;
	}

	/**
	 * Does the table hold its own rows? Every other provider renders data it doesn't own.
	 *
	 * @param mixed $table_id
	 *
	 * @return bool
	 */
	public function is_default_provider( $table_id ) {
		return 'default' === ninja_table_get_data_provider( $this->positive_id( $table_id ) );
	}

	/**
	 * Does the table keep its rows in the shared items table, where the row hooks fire?
	 *
	 * @param mixed $table_id
	 *
	 * @return bool
	 */
	public function is_footable( $table_id ) {
		return $this->is_default_provider( $table_id ) && 'footable' === $this->engine( $table_id );
	}

	/**
	 * @param mixed $table_id
	 *
	 * @return string "footable" or "datatables".
	 */
	public function engine( $table_id ) {

		if ( ! $this->engine_ready() ) {
			return 'footable';
		}

		return Engine::of( $this->positive_id( $table_id ) );
	}

	/**
	 * The table's columns, key => name.
	 *
	 * @param mixed $table_id
	 *
	 * @return array<string, string>
	 */
	public function columns( $table_id ) {

		$table_id = $this->positive_id( $table_id );

		if ( 0 === $table_id ) {
			return array();
		}

		$columns = array();

		foreach ( (array) ninja_table_get_table_columns( $table_id, 'admin' ) as $column ) {

			if ( ! is_array( $column ) || ! isset( $column['key'] ) || '' === (string) $column['key'] ) {
				continue;
			}

			$key             = (string) $column['key'];
			$name            = isset( $column['name'] ) ? sanitize_text_field( (string) $column['name'] ) : '';
			$columns[ $key ] = '' === $name ? $key : $name;
		}

		return $columns;
	}

	/**
	 * @param mixed $table_id
	 *
	 * @return array
	 */
	public function column_options( $table_id ) {

		$options = array();

		foreach ( $this->columns( $table_id ) as $key => $name ) {
			$options[] = array(
				'text'  => $name,
				'value' => (string) $key,
			);
		}

		return $options;
	}

	/**
	 * Does this recipe's table selection match the table? "Any table" is '-1';
	 * an empty selection matches nothing.
	 *
	 * @param array  $trigger
	 * @param string $option_code
	 * @param mixed  $table_id
	 *
	 * @return bool
	 */
	public function matches_table( $trigger, $option_code, $table_id ) {

		$selected = (string) ( $trigger['meta'][ $option_code ] ?? '' );

		if ( '' === $selected ) {
			return false;
		}

		if ( '-1' === $selected ) {
			return true;
		}

		$table_id = $this->positive_id( $table_id );

		return 0 < $table_id && $this->positive_id( $selected ) === $table_id;
	}

	/**
	 * A positive integer ID, or 0 for anything else (WP_Error, arrays, objects, text).
	 *
	 * @param mixed $value
	 *
	 * @return int
	 */
	public function positive_id( $value ) {

		if ( is_int( $value ) ) {
			return 0 < $value ? $value : 0;
		}

		if ( is_string( $value ) && '' !== trim( $value ) && ctype_digit( trim( $value ) ) ) {
			return (int) trim( $value );
		}

		return 0;
	}

	/**
	 * The cells of the repeater, column key => value. A later row for the same column wins.
	 *
	 * @param mixed $rows The repeater's JSON or its decoded rows.
	 *
	 * @return array<string, string>
	 */
	public function row_cells( $rows ) {

		if ( ! is_array( $rows ) ) {
			$rows = json_decode( (string) $rows, true );
		}

		$cells = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {

			if ( ! is_array( $row ) ) {
				continue;
			}

			$column = trim( (string) ( $row['NINJA_TABLES_COLUMN'] ?? '' ) );

			if ( 'automator_custom_value' === $column ) {
				$column = trim( (string) ( $row['NINJA_TABLES_COLUMN_custom'] ?? '' ) );
			}

			if ( '' === $column ) {
				continue;
			}

			$cells[ $column ] = (string) ( $row['NINJA_TABLES_VALUE'] ?? '' );
		}

		return $cells;
	}

	/**
	 * A stored row, in one shape for both engines.
	 *
	 * @param mixed $table_id
	 * @param mixed $row_id
	 *
	 * @return array|null ['id' => int, 'value' => array, 'owner_id' => int, 'created_at' => string, 'settings' => array]
	 */
	public function find_row( $table_id, $row_id ) {

		$table_id = $this->positive_id( $table_id );
		$row_id   = $this->positive_id( $row_id );

		if ( 0 === $table_id || 0 === $row_id ) {
			return null;
		}

		if ( 'datatables' === $this->engine( $table_id ) ) {

			$dynamic_row = new DynamicRow( $table_id );
			$raw         = $dynamic_row->find( $row_id );

			if ( empty( $raw ) ) {
				return null;
			}

			$mapped = $dynamic_row->mapRowToUserKeys( $raw );

			return array(
				'id'         => (int) $mapped['id'],
				'value'      => is_array( $mapped['values'] ) ? $mapped['values'] : array(),
				'owner_id'   => (int) $mapped['owner_id'],
				'created_at' => (string) $mapped['created_at'],
				'settings'   => is_array( $mapped['settings'] ) ? $mapped['settings'] : array(),
			);
		}

		$item = NinjaTableItem::where( 'id', $row_id )->where( 'table_id', $table_id )->first();

		if ( empty( $item ) ) {
			return null;
		}

		$item  = $item->toArray();
		$value = json_decode( (string) ( $item['value'] ?? '' ), true );

		return array(
			'id'         => (int) $item['id'],
			'value'      => is_array( $value ) ? $value : array(),
			'owner_id'   => (int) ( $item['owner_id'] ?? 0 ),
			'created_at' => (string) ( $item['created_at'] ?? '' ),
			'settings'   => array(),
		);
	}

	/**
	 * Add a row through the table's engine, as the admin editor does.
	 *
	 * @param int   $table_id
	 * @param array $row Column key => value, every column of the table.
	 *
	 * @return array ['id' => int, 'error' => string] The new row's ID, or 0 and Ninja Tables' reason.
	 */
	public function insert_row( $table_id, $row ) {

		try {

			if ( 'datatables' === $this->engine( $table_id ) ) {

				$result = ItemsHandler::store( $table_id, array( 'row' => $row ) );

				return array(
					'id'    => empty( $result['success'] ) ? 0 : $this->positive_id( $result['item']['id'] ?? 0 ),
					'error' => (string) ( $result['message'] ?? '' ),
				);
			}

			$item = NinjaTableItem::insertTableItem( 0, $table_id, ninja_tables_sanitize_array( $row ), null, null, null );

			return array(
				'id'    => is_array( $item ) ? $this->positive_id( $item['id'] ?? 0 ) : 0,
				'error' => '',
			);

		} catch ( Throwable $e ) {
			return array(
				'id'    => 0,
				'error' => $e->getMessage(),
			);
		}
	}

	/**
	 * A cell as text: lists (image and selection columns) joined, anything else as JSON.
	 *
	 * @param mixed $cell
	 *
	 * @return string
	 */
	public function cell_text( $cell ) {

		if ( is_scalar( $cell ) || null === $cell ) {
			return (string) $cell;
		}

		$cell = (array) $cell;

		if ( array_values( $cell ) === $cell && count( array_filter( $cell, 'is_scalar' ) ) === count( $cell ) ) {
			return implode( ', ', array_map( 'strval', $cell ) );
		}

		return (string) wp_json_encode( $cell );
	}

	/**
	 * The shared token groups.
	 *
	 * @return Ninja_Tables_Tokens
	 */
	public function tokens() {
		return new Ninja_Tables_Tokens( $this );
	}
}
