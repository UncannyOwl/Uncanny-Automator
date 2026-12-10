<?php

namespace Uncanny_Automator\Integrations\Bit_Form;

/**
 * Class Bit_Form_Tokens
 *
 * The token groups Bit Form's triggers share, as define/hydrate pairs (R23):
 * the form, the entry, the entry's dates, and one token per field of the
 * selected form. "Any form" offers no field tokens.
 *
 * @package Uncanny_Automator\Integrations\Bit_Form
 */
class Bit_Form_Tokens {

	/**
	 * @var Bit_Form_Helpers
	 */
	private $helpers;

	/**
	 * @param Bit_Form_Helpers $helpers
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/* -------------------------------------------------------------------------
	 * The submission set: "{{A form}} is submitted" and "A user submits {{a form}}".
	 * ---------------------------------------------------------------------- */

	/**
	 * @param mixed $selected The saved Form selection.
	 *
	 * @return array
	 */
	public function submission_definitions( $selected ) {
		return array_merge(
			$this->form_definitions(),
			$this->entry_definitions(),
			$this->submitted_on_definitions(),
			$this->field_definitions( $selected )
		);
	}

	/**
	 * @param mixed $selected  The saved Form selection.
	 * @param array $hook_args $form_id, $entry_id, $data, $files.
	 *
	 * @return array
	 */
	public function submission_values( $selected, $hook_args ) {

		$form_id  = $this->helpers->positive_id( $hook_args[0] ?? 0 );
		$entry_id = $this->helpers->positive_id( $hook_args[1] ?? 0 );
		$entry    = $this->helpers->entry( $entry_id );

		return array_merge(
			$this->form_values( $form_id ),
			$this->entry_values( $entry_id, $entry ),
			$this->submitted_on_values( $entry ),
			$this->field_values( $selected, $entry_id, $hook_args[2] ?? array(), $hook_args[3] ?? array() )
		);
	}

	/* -------------------------------------------------------------------------
	 * Form: Form ID, Form name.
	 * ---------------------------------------------------------------------- */

	/**
	 * @return array
	 */
	public function form_definitions() {
		return array(
			$this->token( 'BF_FORM_ID', esc_html_x( 'Form ID', 'Bit Form', 'uncanny-automator' ), 'int' ),
			$this->token( 'BF_FORM_NAME', esc_html_x( 'Form name', 'Bit Form', 'uncanny-automator' ) ),
		);
	}

	/**
	 * @param int $form_id
	 *
	 * @return array
	 */
	public function form_values( $form_id ) {

		$form = $this->helpers->form( $form_id );

		return array(
			'BF_FORM_ID'   => null !== $form ? absint( $form->id ) : $this->helpers->positive_id( $form_id ),
			'BF_FORM_NAME' => $this->helpers->form_name( $form ),
		);
	}

	/* -------------------------------------------------------------------------
	 * Entry: Entry ID, User ID.
	 * ---------------------------------------------------------------------- */

	/**
	 * @return array
	 */
	public function entry_definitions() {
		return array(
			$this->token( 'BF_ENTRY_ID', esc_html_x( 'Entry ID', 'Bit Form', 'uncanny-automator' ), 'int' ),
			$this->token( 'BF_USER_ID', esc_html_x( 'User ID', 'Bit Form', 'uncanny-automator' ), 'int' ),
		);
	}

	/**
	 * The User ID is the account the entry records, 0 for a guest.
	 *
	 * @param int         $entry_id
	 * @param object|null $entry
	 *
	 * @return array
	 */
	public function entry_values( $entry_id, $entry ) {
		return array(
			'BF_ENTRY_ID' => absint( $entry_id ),
			'BF_USER_ID'  => absint( $entry->user_id ?? 0 ),
		);
	}

	/* -------------------------------------------------------------------------
	 * Dates.
	 * ---------------------------------------------------------------------- */

	/**
	 * @return array
	 */
	public function submitted_on_definitions() {
		return array(
			$this->token( 'BF_SUBMITTED_ON', esc_html_x( 'Submission date', 'Bit Form', 'uncanny-automator' ) ),
		);
	}

	/**
	 * Empty on a form that stores no entries.
	 *
	 * @param object|null $entry
	 *
	 * @return array
	 */
	public function submitted_on_values( $entry ) {
		return array(
			'BF_SUBMITTED_ON' => (string) ( $entry->created_at ?? '' ),
		);
	}

	/**
	 * @return array
	 */
	public function updated_on_definitions() {
		return array(
			$this->token( 'BF_UPDATED_ON', esc_html_x( 'Update date', 'Bit Form', 'uncanny-automator' ) ),
		);
	}

	/**
	 * @param object|null $entry
	 *
	 * @return array
	 */
	public function updated_on_values( $entry ) {
		return array(
			'BF_UPDATED_ON' => (string) ( $entry->updated_at ?? '' ),
		);
	}

	/* -------------------------------------------------------------------------
	 * Fields of the selected form.
	 * ---------------------------------------------------------------------- */

	/**
	 * One token per tokenised field of the selected form. A repeater is one
	 * token, one line per row, read from the stored entry: its name says it is
	 * empty when the form doesn't store entries.
	 *
	 * @param mixed $selected The saved Form selection.
	 *
	 * @return array
	 */
	public function field_definitions( $selected ) {

		$definitions = array();

		foreach ( $this->fields( $selected ) as $key => $field ) {

			$name = $field['label'];

			if ( 'repeater' === ( $field['type'] ?? '' ) ) {
				/* translators: %s: The repeater field's label */
				$name = sprintf( esc_html_x( '%s (empty when the form doesn’t store entries)', 'Bit Form', 'uncanny-automator' ), $name );
			}

			$definitions[] = $this->token( 'BF_FIELD_' . $key, $name );
		}

		return $definitions;
	}

	/**
	 * @param mixed      $selected The saved Form selection.
	 * @param int        $entry_id
	 * @param array      $data     Submitted values, by field key.
	 * @param array      $files    The hook's sanitized `$_FILES`.
	 * @param array|null $stored   The entry's stored values, when already read.
	 *
	 * @return array
	 */
	public function field_values( $selected, $entry_id, $data, $files = array(), $stored = null ) {

		$form_id = $this->helpers->selected_form_id( $selected );

		if ( 0 === $form_id ) {
			return array();
		}

		$values = $this->helpers->field_values( $form_id, $entry_id, $data, $files, $stored );
		$tokens = array();

		foreach ( $this->fields( $selected ) as $key => $field ) {
			$tokens[ 'BF_FIELD_' . $key ] = $values[ $key ] ?? '';
		}

		return $tokens;
	}

	/**
	 * The tokenised fields of the selected form; none for "Any form", or for
	 * a form that no longer exists.
	 *
	 * @param mixed $selected
	 *
	 * @return array<string,array>
	 */
	private function fields( $selected ) {
		return $this->helpers->form_fields( $this->helpers->selected_form_id( $selected ) );
	}

	/**
	 * A trigger token definition.
	 *
	 * @param string $id
	 * @param string $name
	 * @param string $type
	 *
	 * @return array
	 */
	private function token( $id, $name, $type = 'text' ) {
		return array(
			'tokenId'   => $id,
			'tokenName' => $name,
			'tokenType' => $type,
		);
	}
}
