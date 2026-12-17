<?php

namespace Uncanny_Automator\Integrations\Ninja_Tables;

use Uncanny_Automator\Item_Manifest;
use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Ninja_Tables_Row_Updated
 *
 * "A row in {{a table}} is updated": the admin row editor's Save, or Ninja
 * Tables Pro's front-end Edit. Both pass the whole row after the update.
 *
 * @package Uncanny_Automator\Integrations\Ninja_Tables
 * @since 8.3.0
 *
 * @property Ninja_Tables_Helpers $item_helpers
 */
class Ninja_Tables_Row_Updated extends Trigger {

	use Item_Manifest;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'NINJA_TABLES_ROW_UPDATED', 'NINJA_TABLES' )
			->trigger_meta( 'NINJA_TABLES_TABLE' )
			->trigger_type( 'anonymous' )
			->hook( 'ninja_table_after_update_item', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The table */
				esc_html_x( 'A row in {{a table:%1$s}} is updated', 'Ninja Tables', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A row in {{a table}} is updated', 'Ninja Tables', 'uncanny-automator' ) );

		$this->set_readable_description( esc_html_x( 'Runs when a row of a Ninja Tables table is saved in the row editor, in the admin or in Ninja Tables Pro’s front-end editor. Inline cell edits and imports don’t run it.', 'Ninja Tables', 'uncanny-automator' ) );
		$this->set_mcp_description( esc_html_x( 'Ninja Tables row-updated trigger: runs when an existing row is saved through the admin row editor or Ninja Tables Pro’s front-end editor, on FooTable-engine tables that keep their own rows (the picker lists only those; “Any table” matches all of them). Inline cell edits, imports, sync and deletes don’t run it, and DataTables-engine tables never do. Tokens carry the row after the change: Row ID, Table ID, Table title, Row owner ID, Created at, all row values as JSON and one token per column. The “Update a row” action on a FooTable table runs it too, so a recipe that updates the row it watches repeats itself.', 'Ninja Tables', 'uncanny-automator' ) );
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
	 * @param array $hook_args [ $row_id, $table_id, $attributes ]
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		list( $row_id, $table_id, $attributes ) = array_pad( (array) $hook_args, 3, null );

		if ( 0 === $this->item_helpers->positive_id( $row_id ) ) {
			return false;
		}

		if ( ! $this->item_helpers->matches_table( $trigger, $this->get_trigger_meta(), $table_id ) ) {
			return false;
		}

		// The admin path passes the editing user as the owner; the front-end path passes none.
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
