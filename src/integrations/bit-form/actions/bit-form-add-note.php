<?php

namespace Uncanny_Automator\Integrations\Bit_Form;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Bit_Form_Add_Note
 *
 * Adds a note to an entry through Bit Form Pro's notes panel model: the note
 * and its entry-history row. Bit Form Pro shows the notes, so the action needs
 * it.
 *
 * @package Uncanny_Automator\Integrations\Bit_Form
 * @since 8.2.0
 *
 * @property Bit_Form_Helpers $item_helpers
 */
class Bit_Form_Add_Note extends Action {

	/**
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'BIT_FORM' );
		$this->set_action_code( 'BIT_FORM_ADD_NOTE' );
		$this->set_action_meta( 'BIT_FORM_ENTRY' );
		$this->set_is_pro( false );
		$this->set_requires_user( false );

		$this->set_plugin_details(
			array(
				'plugin_file'       => 'bitformpro/bitformpro.php',
				'plugin_name'       => 'Bit Form Pro',
				'distribution_type' => 'commercial',
			)
		);

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The entry */
				esc_html_x( 'Add a note to {{a form entry:%1$s}}', 'Bit Form', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Add a note to {{a form entry}}', 'Bit Form', 'uncanny-automator' ) );
	}

	/**
	 * Whether Bit Form Pro is loaded, from its own folder or a renamed one.
	 *
	 * @return bool|null
	 */
	protected function is_plugin_compatible(): ?bool {
		return $this->item_helpers->pro_ready();
	}

	/**
	 * @return array
	 */
	public function options() {

		return array(
			array(
				'option_code'           => 'BIT_FORM_NOTE_FORM',
				'label'                 => esc_html_x( 'Form', 'Bit Form', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => true,
				'options'               => array(),
				'supports_custom_value' => true,
				'remote_data'           => $this->item_helpers->remote_data_load_config( 'forms_strict' ),
			),
			array(
				'option_code'     => $this->get_action_meta(),
				'label'           => esc_html_x( 'Entry ID', 'Bit Form', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Usually the Entry ID token from a Bit Form trigger.', 'Bit Form', 'uncanny-automator' ),
			),
			array(
				'option_code'     => 'BIT_FORM_NOTE_TITLE',
				'label'           => esc_html_x( 'Title', 'Bit Form', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
			),
			array(
				'option_code'     => 'BIT_FORM_NOTE',
				'label'           => esc_html_x( 'Note', 'Bit Form', 'uncanny-automator' ),
				'input_type'      => 'textarea',
				'required'        => true,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Saved as plain text, as Bit Form Pro saves a note: line breaks and HTML are removed.', 'Bit Form', 'uncanny-automator' ),
			),
		);
	}

	/**
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'BF_NOTE_ENTRY_ID' => array(
				'name' => esc_html_x( 'Entry ID', 'Bit Form', 'uncanny-automator' ),
				'type' => 'int',
			),
			'BF_NOTE_TITLE'    => array(
				'name' => esc_html_x( 'Note title', 'Bit Form', 'uncanny-automator' ),
				'type' => 'text',
			),
			'BF_NOTE'          => array(
				'name' => esc_html_x( 'Note', 'Bit Form', 'uncanny-automator' ),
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
	 * @throws Action_Error_Exception When a value is missing, the entry is not the form's, or Bit Form Pro does not save the note.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( ! $this->item_helpers->plugin_ready() || ! $this->item_helpers->pro_ready() ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'Bit Form and Bit Form Pro must both be active to add a note.', 'Bit Form', 'uncanny-automator' ) );
		}

		$form_id  = $this->item_helpers->positive_id( trim( (string) ( $parsed['BIT_FORM_NOTE_FORM'] ?? '' ) ) );
		$entry_id = $this->item_helpers->positive_id( trim( (string) ( $parsed[ $this->get_action_meta() ] ?? '' ) ) );
		$title    = sanitize_text_field( (string) ( $parsed['BIT_FORM_NOTE_TITLE'] ?? '' ) );
		$note     = sanitize_text_field( (string) ( $parsed['BIT_FORM_NOTE'] ?? '' ) );

		if ( 0 === $form_id ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'A form ID is required.', 'Bit Form', 'uncanny-automator' ) );
		}

		if ( 0 === $entry_id ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'An entry ID is required.', 'Bit Form', 'uncanny-automator' ) );
		}

		if ( '' === $note ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'A note is required.', 'Bit Form', 'uncanny-automator' ) );
		}

		$entry = $this->item_helpers->entry( $entry_id );

		if ( null === $entry ) {
			throw Action_Error_Exception::not_found(
				sprintf(
					/* translators: %d: The entry ID */
					esc_html_x( 'Entry %d was not found.', 'Bit Form', 'uncanny-automator' ),
					absint( $entry_id )
				)
			);
		}

		if ( absint( $entry->form_id ) !== $form_id ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: 1: The entry ID, 2: The entry's form ID, 3: The selected form ID */
					esc_html_x( 'Entry %1$d belongs to form %2$d, not to form %3$d.', 'Bit Form', 'uncanny-automator' ),
					absint( $entry_id ),
					absint( $entry->form_id ),
					absint( $form_id )
				)
			);
		}

		$note_id = $this->item_helpers->add_note( $form_id, $entry_id, $title, $note );
		$stored  = $this->item_helpers->note( $note_id );

		if ( null === $stored || absint( $stored->entry_id ) !== $entry_id || $this->item_helpers->note_details( $title, $note ) !== (string) $stored->info_details ) {
			throw Action_Error_Exception::execution_failed(
				sprintf(
					/* translators: %d: The entry ID */
					esc_html_x( 'Bit Form Pro did not save the note on entry %d.', 'Bit Form', 'uncanny-automator' ),
					absint( $entry_id )
				)
			);
		}

		$this->hydrate_tokens(
			array(
				'BF_NOTE_ENTRY_ID' => $entry_id,
				'BF_NOTE_TITLE'    => $title,
				'BF_NOTE'          => $note,
			)
		);

		return true;
	}
}
