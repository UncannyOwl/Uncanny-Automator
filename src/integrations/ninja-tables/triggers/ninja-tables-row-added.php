<?php

namespace Uncanny_Automator\Integrations\Ninja_Tables;

use Uncanny_Automator\Item_Manifest;
use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Ninja_Tables_Row_Added
 *
 * "A row is added to {{a table}}": the admin editor's Add Data, or Ninja Tables
 * Pro's front-end New Row, which a table may allow for logged-out visitors.
 *
 * @package Uncanny_Automator\Integrations\Ninja_Tables
 * @since 8.3.0
 *
 * @property Ninja_Tables_Helpers $item_helpers
 */
class Ninja_Tables_Row_Added extends Trigger {

	use Item_Manifest;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'NINJA_TABLES_ROW_ADDED', 'NINJA_TABLES' )
			->trigger_meta( 'NINJA_TABLES_TABLE' )
			->trigger_type( 'anonymous' )
			->hook( 'ninja_table_after_add_item', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The table */
				esc_html_x( 'A row is added to {{a table:%1$s}}', 'Ninja Tables', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A row is added to {{a table}}', 'Ninja Tables', 'uncanny-automator' ) );

		$this->set_readable_description( esc_html_x( 'Runs when a row is added to a Ninja Tables table from the table editor or from Ninja Tables Pro’s front-end editor. Imports, Google Sheets sync and duplicated tables add rows without running it.', 'Ninja Tables', 'uncanny-automator' ) );
		$this->set_mcp_description( esc_html_x( 'Ninja Tables row-added trigger: runs once for each row saved as new through the table’s admin editor or Ninja Tables Pro’s front-end add form, on tables that keep their own rows and use the FooTable rendering engine. DataTables-engine tables fire no row events, so the table picker leaves them out; “Any table” matches every listed table. Rows written by imports, Google Sheets or CSV sync and table duplication don’t run it. Tokens: Row ID, Table ID, Table title, Row owner ID, Created at, all row values as JSON, and one token per column of the chosen table. The “Add a row” action on a FooTable table runs it too, so a recipe that adds a row to the table it watches repeats itself.', 'Ninja Tables', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Table', 'Ninja Tables', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'description'     => esc_html_x( 'Tables that use the DataTables rendering engine are not listed: Ninja Tables fires no row events for them.', 'Ninja Tables', 'uncanny-automator' ),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'footable_tables' ),
			),
		);
	}

	/**
	 * @param array $trigger
	 * @param array $tokens
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return $this->item_helpers->tokens()->row_definitions( $trigger['meta'][ $this->get_trigger_meta() ] ?? '' );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args [ $insert_id, $table_id, $attributes ]
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		list( $row_id, $table_id, $attributes ) = array_pad( (array) $hook_args, 3, null );

		// An insert that failed without an exception still fires the hook, with no ID.
		if ( 0 === $this->item_helpers->positive_id( $row_id ) ) {
			return false;
		}

		if ( ! $this->item_helpers->matches_table( $trigger, $this->get_trigger_meta(), $table_id ) ) {
			return false;
		}

		// The owner is the session user of the request that added the row.
		$owner_id = is_array( $attributes ) ? $this->item_helpers->positive_id( $attributes['owner_id'] ?? 0 ) : 0;

		// Never an administrator other than the logged-in user (R1).
		if ( 0 < $owner_id && automator_can_bind_user( $owner_id ) ) {
			$this->set_user_id( $owner_id );
		}

		return true;
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		list( $row_id, $table_id, $attributes ) = array_pad( (array) $hook_args, 3, null );

		return $this->item_helpers->tokens()->row_values_from_hook( $trigger['meta'][ $this->get_trigger_meta() ] ?? '', $row_id, $table_id, $attributes );
	}
}
