<?php

namespace Uncanny_Automator\Integrations\Ninja_Tables;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Item_Manifest;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Ninja_Tables_Add_Row
 *
 * "Add a row to {{a table}}" through the table's own engine: the items table
 * (which fires "A row is added to {{a table}}") or the DataTables engine.
 *
 * @package Uncanny_Automator\Integrations\Ninja_Tables
 * @since 8.3.0
 *
 * @property Ninja_Tables_Helpers $item_helpers
 */
class Ninja_Tables_Add_Row extends Action {

	use Item_Manifest;

	use Ninja_Tables_Requirements;

	/**
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'NINJA_TABLES' );
		$this->set_action_code( 'NINJA_TABLES_ADD_ROW' );
		$this->set_action_meta( 'NINJA_TABLES_TABLE' );
		$this->set_requires_user( false );
		$this->set_plugin_details( self::ninja_tables_plugin_details() );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The table */
				esc_html_x( 'Add a row to {{a table:%1$s}}', 'Ninja Tables', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Add a row to {{a table}}', 'Ninja Tables', 'uncanny-automator' ) );

		$this->set_readable_description( esc_html_x( 'Adds a row to a Ninja Tables table, with a value for each column you choose. The row’s owner is the user whose request runs the recipe.', 'Ninja Tables', 'uncanny-automator' ) );
		$this->set_mcp_description( esc_html_x( 'Ninja Tables add-row action: adds one row to a table that keeps its own rows, on either rendering engine, through Ninja Tables’ own model, and clears the table’s cache. Tables that show rows from a form, a post type or another source can’t take rows and aren’t listed. Each repeater row pairs a column with a value; a column left out is saved empty. The new row’s owner is the user whose request runs the recipe, or nobody when no one is logged in. Needs Ninja Tables 5.2.17 or newer. It fails without writing when the table is missing or doesn’t keep its own rows, or a column doesn’t exist. On a FooTable table the new row also runs “A row is added to a table”.', 'Ninja Tables', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'           => $this->get_action_meta(),
				'label'                 => esc_html_x( 'Table', 'Ninja Tables', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => true,
				'options'               => array(),
				'supports_custom_value' => true,
				'description'           => esc_html_x( 'Tables that show rows from another source, such as a form or a post type, are not listed.', 'Ninja Tables', 'uncanny-automator' ),
				'remote_data'           => $this->item_helpers->remote_data_load_config( 'tables_strict' ),
			),
			array(
				'option_code'       => 'NINJA_TABLES_ROW',
				'label'             => esc_html_x( 'Row', 'Ninja Tables', 'uncanny-automator' ),
				'input_type'        => 'repeater',
				'required'          => true,
				'relevant_tokens'   => array(),
				'description'       => esc_html_x( 'One value per column; a column left empty is saved empty. The row’s owner is the user whose request runs the recipe; a run without a logged-in user leaves the owner empty, which matters only for Ninja Tables Pro’s own-data-only front-end editing. A recipe that adds a row to the table its “A row is added to a table” trigger watches runs again for every row it adds.', 'Ninja Tables', 'uncanny-automator' ),
				'add_row_button'    => esc_html_x( 'Add a column', 'Ninja Tables', 'uncanny-automator' ),
				'remove_row_button' => esc_html_x( 'Remove a column', 'Ninja Tables', 'uncanny-automator' ),
				'fields'            => $this->item_helpers->row_fields( array() ),
				'remote_data'       => $this->item_helpers->remote_data_with_mapping_column(
					$this->item_helpers->remote_data_parent_config( 'table_column_rows_strict', array( $this->get_action_meta() ) ),
					'NINJA_TABLES_COLUMN'
				),
			),
		);
	}

	/**
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'ROW_ID'      => array(
				'name' => esc_html_x( 'Row ID', 'Ninja Tables', 'uncanny-automator' ),
				'type' => 'int',
			),
			'TABLE_ID'    => array(
				'name' => esc_html_x( 'Table ID', 'Ninja Tables', 'uncanny-automator' ),
				'type' => 'int',
			),
			'TABLE_TITLE' => array(
				'name' => esc_html_x( 'Table title', 'Ninja Tables', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * @param int   $user_id
	 * @param array $action_data
	 * @param int   $recipe_id
	 * @param array $args
	 * @param array $parsed
	 *
	 * @return bool
	 * @throws Action_Error_Exception When Ninja Tables is too old, the table or a column is invalid, or the row was not saved.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		$helpers = $this->item_helpers;

		if ( ! $helpers->engine_ready() ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'Ninja Tables 5.2.17 or newer is required.', 'Ninja Tables', 'uncanny-automator' ) );
		}

		$table_id = $this->valid_table( $parsed[ $this->get_action_meta() ] ?? '' );
		$columns  = $helpers->columns( $table_id );

		if ( empty( $columns ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %d: Table ID */
					esc_html_x( 'Table %d has no columns.', 'Ninja Tables', 'uncanny-automator' ),
					absint( $table_id )
				)
			);
		}

		$cells   = $helpers->row_cells( $parsed['NINJA_TABLES_ROW'] ?? '' );
		$unknown = array_diff_key( $cells, $columns );

		if ( ! empty( $unknown ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: 1: Column keys, 2: Table ID */
					esc_html_x( 'Table %2$d has no column “%1$s”.', 'Ninja Tables', 'uncanny-automator' ),
					esc_html( implode( '”, “', array_keys( $unknown ) ) ),
					absint( $table_id )
				)
			);
		}

		$row = array();

		foreach ( array_keys( $columns ) as $key ) {
			$row[ $key ] = $cells[ $key ] ?? '';
		}

		$result = $helpers->insert_row( $table_id, $row );

		if ( 0 === $result['id'] ) {
			throw Action_Error_Exception::execution_failed(
				'' === $result['error']
					? esc_html_x( 'Ninja Tables did not save the row.', 'Ninja Tables', 'uncanny-automator' )
					: sprintf(
						/* translators: %s: The reason Ninja Tables gave */
						esc_html_x( 'Ninja Tables did not save the row: %s', 'Ninja Tables', 'uncanny-automator' ),
						esc_html( $result['error'] )
					)
			);
		}

		if ( null === $helpers->find_row( $table_id, $result['id'] ) ) {
			throw Action_Error_Exception::execution_failed(
				sprintf(
					/* translators: 1: Row ID, 2: Table ID */
					esc_html_x( 'Row %1$d is not in table %2$d after it was added.', 'Ninja Tables', 'uncanny-automator' ),
					absint( $result['id'] ),
					absint( $table_id )
				)
			);
		}

		$this->hydrate_tokens(
			array(
				'ROW_ID'      => $result['id'],
				'TABLE_ID'    => $table_id,
				'TABLE_TITLE' => $helpers->table_title( $table_id ),
			)
		);

		return true;
	}

	/**
	 * A published table that holds its own rows.
	 *
	 * @param mixed $value The Table field.
	 *
	 * @return int
	 * @throws Action_Error_Exception When the value is not such a table.
	 */
	private function valid_table( $value ) {

		$table_id = $this->item_helpers->positive_id( $value );

		if ( 0 === $table_id ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: The Table field's value */
					esc_html_x( '“%s” is not a table ID.', 'Ninja Tables', 'uncanny-automator' ),
					esc_html( is_scalar( $value ) ? (string) $value : '' )
				)
			);
		}

		if ( null === $this->item_helpers->table( $table_id ) ) {
			throw Action_Error_Exception::not_found(
				sprintf(
					/* translators: %d: Table ID */
					esc_html_x( 'There is no published table with ID %d.', 'Ninja Tables', 'uncanny-automator' ),
					absint( $table_id )
				)
			);
		}

		if ( ! $this->item_helpers->is_default_provider( $table_id ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %d: Table ID */
					esc_html_x( 'Table %d shows rows from another source, so rows cannot be added to it.', 'Ninja Tables', 'uncanny-automator' ),
					absint( $table_id )
				)
			);
		}

		return $table_id;
	}
}
