<?php

namespace Uncanny_Automator\Integrations\Bit_Form;

use BitApps\BitForm\Integrations\IntegrationHandler;
use BitApps\BitForm\Model\Form;
use BitApps\BitForm\Model\FormEntry;
use BitApps\BitForm\Model\FormEntryMeta;
use BitApps\BitForm\Services\Form\FormManager;
use BitCode\BitFormPro\Core\Database\EntryRelatedInfoModel;
use Uncanny_Automator\Recipe\Abstract_Helpers;

/**
 * Class Bit_Form_Helpers
 *
 * Reads Bit Form's forms, fields and entries through its own models, and builds
 * the integration's tokens from them.
 *
 * @package Uncanny_Automator\Integrations\Bit_Form
 */
class Bit_Form_Helpers extends Abstract_Helpers {

	/**
	 * The "Any form" value.
	 */
	const ANY = '-1';

	/**
	 * Never tokenise the value of these field types.
	 */
	const SECRET_FIELD_TYPES = array( 'password' );

	/**
	 * Field types whose stored value is one or more uploaded file names.
	 */
	const FILE_FIELD_TYPES = array( 'file-up', 'advanced-file-up', 'signature' );

	/**
	 * Field types Bit Form never stores a value for, as its own value handler
	 * lists them.
	 */
	const NO_VALUE_FIELD_TYPES = array( 'button', 'recaptcha', 'html', 'divider', 'spacer', 'section', 'turnstile', 'hcaptcha', 'image' );

	/**
	 * Field definitions read in this request, by form id.
	 *
	 * @var array<int,array>
	 */
	private $field_cache = array();

	/* -------------------------------------------------------------------------
	 * Availability.
	 * ---------------------------------------------------------------------- */

	/**
	 * Is Bit Form loaded?
	 *
	 * @return bool
	 */
	public function plugin_ready() {
		return defined( 'BITFORMS_VERSION' );
	}

	/**
	 * Is Bit Form Pro loaded? Entry notes are a Bit Form Pro panel.
	 *
	 * @return bool
	 */
	public function pro_ready() {
		return defined( 'BITFORMPRO_VERSION' );
	}

	/**
	 * The shared token groups.
	 *
	 * @return Bit_Form_Tokens
	 */
	public function tokens() {
		return new Bit_Form_Tokens( $this );
	}

	/* -------------------------------------------------------------------------
	 * Remote data.
	 * ---------------------------------------------------------------------- */

	/**
	 * Forms, "Any form" first. For triggers.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_forms( $request ): array {
		return $this->remote_data_success( $this->form_options( true ) );
	}

	/**
	 * Forms without "Any form". For actions and conditions.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_forms_strict( $request ): array {
		return $this->remote_data_success( $this->form_options( false ) );
	}

	/* -------------------------------------------------------------------------
	 * Forms.
	 * ---------------------------------------------------------------------- */

	/**
	 * Dropdown options for the form picker.
	 *
	 * @param bool $include_any
	 *
	 * @return array
	 */
	public function form_options( $include_any = false ) {

		$options = array();

		if ( $include_any ) {
			$options[] = array(
				'value' => self::ANY,
				'text'  => esc_html_x( 'Any form', 'Bit Form', 'uncanny-automator' ),
			);
		}

		foreach ( $this->forms() as $form ) {
			$options[] = array(
				'value' => (string) $form->id,
				'text'  => $this->form_name( $form ),
			);
		}

		return $options;
	}

	/**
	 * Every published form, newest first.
	 *
	 * @return object[]
	 */
	public function forms() {

		if ( ! $this->plugin_ready() || ! class_exists( Form::class ) ) {
			return array();
		}

		$forms = Form::rowsWhere( array( 'status' => Form::STATUS_PUBLISHED ), array( 'id', 'form_name' ), 'created_at', 'desc' );

		return is_array( $forms ) ? array_values( array_filter( $forms, 'is_object' ) ) : array();
	}

	/**
	 * One form row (`id`, `form_name`), or null.
	 *
	 * @param int $form_id
	 *
	 * @return object|null
	 */
	public function form( $form_id ) {

		$form_id = $this->positive_id( $form_id );

		if ( 0 === $form_id || ! $this->plugin_ready() || ! class_exists( Form::class ) ) {
			return null;
		}

		return $this->first_row( Form::rowsWhere( array( 'id' => $form_id ), array( 'id', 'form_name' ) ) );
	}

	/**
	 * A form's name, or `#id` when it has none.
	 *
	 * @param object|null $form
	 *
	 * @return string
	 */
	public function form_name( $form ) {

		if ( ! is_object( $form ) ) {
			return '';
		}

		$name = trim( (string) ( $form->form_name ?? '' ) );

		return '' !== $name ? $name : sprintf( '#%d', absint( $form->id ?? 0 ) );
	}

	/**
	 * Does a form id match the recipe's Form selection? Only `'-1'` means any
	 * form; an empty selection matches nothing (R15).
	 *
	 * @param array  $trigger
	 * @param mixed  $form_id
	 * @param string $option_code
	 *
	 * @return bool
	 */
	public function matches_form( $trigger, $form_id, $option_code = 'BIT_FORM_FORM' ) {

		$selected = $trigger['meta'][ $option_code ] ?? '';
		$selected = is_scalar( $selected ) ? trim( (string) $selected ) : '';
		$form_id  = $this->positive_id( $form_id );

		if ( '' === $selected || 0 === $form_id ) {
			return false;
		}

		if ( self::ANY === $selected ) {
			return true;
		}

		return ctype_digit( $selected ) && (int) $selected === $form_id;
	}

	/**
	 * The form a saved selection names, or 0 for "Any form" and anything that
	 * is not a form id.
	 *
	 * @param mixed $selected
	 *
	 * @return int
	 */
	public function selected_form_id( $selected ) {

		$selected = is_scalar( $selected ) ? trim( (string) $selected ) : '';

		if ( self::ANY === $selected || '' === $selected || ! ctype_digit( $selected ) ) {
			return 0;
		}

		return (int) $selected;
	}

	/**
	 * An int, or a string of digits, above 0; anything else is 0.
	 *
	 * @param mixed $value
	 *
	 * @return int
	 */
	public function positive_id( $value ) {

		if ( is_string( $value ) && '' !== $value && ctype_digit( $value ) ) {
			$value = (int) $value;
		}

		return is_int( $value ) && 0 < $value ? $value : 0;
	}

	/* -------------------------------------------------------------------------
	 * Form fields.
	 * ---------------------------------------------------------------------- */

	/**
	 * Does the form exist? Bit Form's field reader fatals on a deleted form, so
	 * nothing reads a form's fields before this says yes.
	 *
	 * @param int $form_id
	 *
	 * @return bool
	 */
	public function form_exists( $form_id ) {

		$form_id = $this->positive_id( $form_id );

		if ( 0 === $form_id || ! $this->plugin_ready() || ! class_exists( FormManager::class ) ) {
			return false;
		}

		return (bool) FormManager::getInstance( $form_id )->isExist();
	}

	/**
	 * A form's tokenised fields as `key => array( 'label', 'type' )`, in the
	 * form's order. A deleted form has none.
	 *
	 * Submitted data is keyed by Bit Form's field keys, not by label. Left out:
	 * password fields, the types Bit Form never stores a value for, the fields
	 * inside a repeater (the repeater carries their values), and a confirm
	 * field that is switched off.
	 *
	 * @param int $form_id
	 *
	 * @return array<string,array>
	 */
	public function form_fields( $form_id ) {

		$fields = array();

		foreach ( $this->all_fields( $form_id ) as $key => $field ) {

			if ( ! empty( $field['repeated'] ) || ! empty( $field['isDeactive'] ) || ! $this->has_value( $field ) ) {
				continue;
			}

			$label = trim( (string) ( $field['label'] ?? '' ) );

			$fields[ (string) $key ] = array(
				'label' => '' !== $label ? $label : (string) $key,
				'type'  => (string) ( $field['type'] ?? '' ),
			);
		}

		return $fields;
	}

	/**
	 * Every field definition Bit Form reports for a form, or none when the
	 * form doesn't exist.
	 *
	 * @param int $form_id
	 *
	 * @return array<string,array>
	 */
	private function all_fields( $form_id ) {

		$form_id = $this->positive_id( $form_id );

		if ( isset( $this->field_cache[ $form_id ] ) ) {
			return $this->field_cache[ $form_id ];
		}

		$fields = $this->form_exists( $form_id ) ? FormManager::getInstance( $form_id )->getFields() : array();

		$this->field_cache[ $form_id ] = is_array( $fields ) ? array_filter( $fields, 'is_array' ) : array();

		return $this->field_cache[ $form_id ];
	}

	/**
	 * Can this field's value be a token? Not a password, and not a type Bit
	 * Form never stores a value for.
	 *
	 * @param array $field
	 *
	 * @return bool
	 */
	private function has_value( $field ) {
		return ! $this->is_secret_field( $field ) && ! in_array( (string) ( $field['type'] ?? '' ), self::NO_VALUE_FIELD_TYPES, true );
	}

	/**
	 * Is this a field whose value must never be tokenised?
	 *
	 * @param array $field
	 *
	 * @return bool
	 */
	public function is_secret_field( $field ) {
		return in_array( (string) ( $field['type'] ?? '' ), self::SECRET_FIELD_TYPES, true );
	}

	/**
	 * Does this field store uploaded file names?
	 *
	 * @param array $field
	 *
	 * @return bool
	 */
	public function is_file_field( $field ) {
		return in_array( (string) ( $field['type'] ?? '' ), self::FILE_FIELD_TYPES, true );
	}

	/**
	 * The values of a form's tokenised fields as `key => text`.
	 *
	 * Upload and repeater fields come from the entry's stored values, read
	 * once: only `file-up` names reach the hook's file list, and only when the
	 * form stores no entry is that list the source.
	 *
	 * @param int        $form_id
	 * @param int        $entry_id
	 * @param array      $data   Submitted values, by field key.
	 * @param array      $files  The hook's sanitized `$_FILES`.
	 * @param array|null $stored The entry's stored values, when already read.
	 *
	 * @return array<string,string>
	 */
	public function field_values( $form_id, $entry_id, $data, $files = array(), $stored = null ) {

		$data   = is_array( $data ) ? $data : array();
		$files  = is_array( $files ) ? $files : array();
		$values = array();

		foreach ( $this->form_fields( $form_id ) as $key => $field ) {

			if ( ! $this->is_file_field( $field ) && 'repeater' !== $field['type'] ) {
				$values[ $key ] = $this->scalarise( $data[ $key ] ?? '' );
				continue;
			}

			if ( null === $stored ) {
				$stored = $this->entry_values( $entry_id );
			}

			if ( 'repeater' === $field['type'] ) {
				$values[ $key ] = $this->repeater_text( $form_id, $entry_id, $key, $stored[ $key ] ?? null );
				continue;
			}

			$names = $this->file_names( $stored[ $key ] ?? null );

			if ( empty( $names ) && 'file-up' === $field['type'] ) {
				$names = $this->file_names( $files[ $key ]['new_name'] ?? null );
			}

			$values[ $key ] = implode( ', ', $this->file_urls( $form_id, $entry_id, $key, $names ) );
		}

		return $values;
	}

	/**
	 * Stored file names as a list.
	 *
	 * @param mixed $value A name, or a list of names.
	 *
	 * @return string[]
	 */
	public function file_names( $value ) {

		$names = array();

		foreach ( is_array( $value ) ? $value : array( $value ) as $name ) {

			$name = is_scalar( $name ) ? trim( (string) $name ) : '';

			if ( '' !== $name ) {
				$names[] = $name;
			}
		}

		return $names;
	}

	/**
	 * The web addresses of an entry's stored files, built as Bit Form builds
	 * them for its own integrations.
	 *
	 * @param int      $form_id
	 * @param int      $entry_id
	 * @param string   $key   The field key.
	 * @param string[] $names Stored file names.
	 *
	 * @return string[]
	 */
	public function file_urls( $form_id, $entry_id, $key, $names ) {

		if ( empty( $names ) ) {
			return $names;
		}

		$urls = $this->with_file_urls( array( $key => $names ), $form_id, $entry_id );

		return $this->file_names( $urls[ $key ] ?? $names );
	}

	/**
	 * A repeater's stored rows as text: one line per row, each row's values
	 * joined with ", ", files as web addresses. Password values and the types
	 * Bit Form never stores a value for are left out.
	 *
	 * @param int    $form_id
	 * @param int    $entry_id
	 * @param string $key  The repeater's field key.
	 * @param mixed  $rows The stored rows, each `sub-field key => value`.
	 *
	 * @return string
	 */
	private function repeater_text( $form_id, $entry_id, $key, $rows ) {

		$fields = $this->all_fields( $form_id );
		$known  = array();

		// Bit Form's URL swap reads every sub-field's type and loops each row,
		// so it only gets rows of the form's own fields.
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) ) {
				$known[] = array_intersect_key( $row, $fields );
			}
		}

		$expanded = $this->with_file_urls( array( $key => $known ), $form_id, $entry_id );
		$lines    = array();

		foreach ( is_array( $expanded[ $key ] ?? null ) ? $expanded[ $key ] : $known as $row ) {

			$values = array();

			foreach ( is_array( $row ) ? $row : array() as $sub_key => $value ) {

				if ( ! isset( $fields[ $sub_key ] ) || ! $this->has_value( $fields[ $sub_key ] ) ) {
					continue;
				}

				$text = $this->scalarise( $value );

				if ( '' !== $text ) {
					$values[] = $text;
				}
			}

			if ( ! empty( $values ) ) {
				$lines[] = implode( ', ', $values );
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Swap stored file names for web addresses, as Bit Form does for its own
	 * integrations; it expands a repeater's rows itself. Only for a form that
	 * exists: the swap reads the form's fields.
	 *
	 * @param array $values `field key => stored value`.
	 * @param int   $form_id
	 * @param int   $entry_id
	 *
	 * @return array
	 */
	private function with_file_urls( array $values, $form_id, $entry_id ) {

		if ( ! $this->form_exists( $form_id ) || ! is_callable( array( IntegrationHandler::class, 'handleFileUrl' ) ) ) {
			return $values;
		}

		$urls = IntegrationHandler::handleFileUrl( $values, absint( $form_id ), absint( $entry_id ) );

		return is_array( $urls ) ? $urls : $values;
	}

	/**
	 * A value that has to print as a single line of text.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function scalarise( $value ) {

		if ( is_scalar( $value ) || null === $value ) {
			return (string) $value;
		}

		if ( is_array( $value ) ) {

			$flat = array();

			array_walk_recursive(
				$value,
				function ( $item ) use ( &$flat ) {
					if ( is_scalar( $item ) ) {
						$flat[] = (string) $item;
					}
				}
			);

			return implode( ', ', $flat );
		}

		return '';
	}

	/* -------------------------------------------------------------------------
	 * Entries.
	 * ---------------------------------------------------------------------- */

	/**
	 * One entry row (`id`, `form_id`, `user_id`, `status`, `created_at`,
	 * `updated_at`), or null.
	 *
	 * @param int $entry_id
	 *
	 * @return object|null
	 */
	public function entry( $entry_id ) {

		$entry_id = $this->positive_id( $entry_id );

		if ( 0 === $entry_id || ! $this->plugin_ready() || ! class_exists( FormEntry::class ) ) {
			return null;
		}

		return $this->first_row(
			FormEntry::rowsWhere(
				array( 'id' => $entry_id ),
				array( 'id', 'form_id', 'user_id', 'status', 'created_at', 'updated_at' )
			)
		);
	}

	/**
	 * An entry's stored values as `key => value`.
	 *
	 * Bit Form stores a string as typed and a list as JSON, never serialized.
	 * Only a value that starts with `[` or `{` is decoded, and kept decoded
	 * only when it is an array.
	 *
	 * @param int $entry_id
	 *
	 * @return array<string,mixed>
	 */
	public function entry_values( $entry_id ) {

		$entry_id = $this->positive_id( $entry_id );

		if ( 0 === $entry_id || ! $this->plugin_ready() || ! class_exists( FormEntryMeta::class ) ) {
			return array();
		}

		$values = array();

		foreach ( (array) FormEntryMeta::valuesOfEntry( $entry_id ) as $key => $value ) {

			$key = trim( (string) $key );

			if ( '' === $key ) {
				continue;
			}

			$values[ $key ] = $this->decode_value( $value ?? '' );
		}

		return $values;
	}

	/**
	 * A stored value: a JSON list or map as an array, anything else as text.
	 *
	 * @param mixed $value
	 *
	 * @return array|string
	 */
	public function decode_value( $value ) {

		$value = is_scalar( $value ) ? (string) $value : '';
		$first = substr( ltrim( $value ), 0, 1 );

		if ( '[' !== $first && '{' !== $first ) {
			return $value;
		}

		$decoded = json_decode( $value, true );

		return is_array( $decoded ) ? $decoded : $value;
	}

	/**
	 * Add a note to an entry as Bit Form Pro's notes panel saves it: the note
	 * row, then its entry-history row.
	 *
	 * @param int    $form_id
	 * @param int    $entry_id
	 * @param string $title
	 * @param string $note
	 *
	 * @return int The new note's id, or 0.
	 */
	public function add_note( $form_id, $entry_id, $title, $note ) {

		if ( ! $this->pro_ready() || ! class_exists( EntryRelatedInfoModel::class ) ) {
			return 0;
		}

		$result = ( new EntryRelatedInfoModel() )->insertNote( absint( $form_id ), absint( $entry_id ), $this->note_details( $title, $note ) );

		if ( is_wp_error( $result ) || empty( $result ) ) {
			return 0;
		}

		return $this->positive_id( is_numeric( $result ) ? (int) $result : 0 );
	}

	/**
	 * A note as the notes panel stores it.
	 *
	 * @param string $title
	 * @param string $note
	 *
	 * @return string
	 */
	public function note_details( $title, $note ) {
		return (string) wp_json_encode(
			array(
				'title'   => sanitize_text_field( (string) $title ),
				'content' => sanitize_text_field( (string) $note ),
			)
		);
	}

	/**
	 * A stored note row (`id`, `entry_id`, `info_details`), or null.
	 *
	 * @param int $note_id
	 *
	 * @return object|null
	 */
	public function note( $note_id ) {

		$note_id = $this->positive_id( $note_id );

		if ( 0 === $note_id || ! class_exists( EntryRelatedInfoModel::class ) ) {
			return null;
		}

		return $this->first_row(
			( new EntryRelatedInfoModel() )->get(
				array( 'id', 'entry_id', 'info_details' ),
				array(
					'id'        => $note_id,
					'info_type' => 'note',
				),
				1
			)
		);
	}

	/**
	 * The first row of a Bit Form model read: an empty list from the ORM
	 * models' `rowsWhere()`, a `WP_Error` from Bit Form Pro's notes model,
	 * when there is none.
	 *
	 * @param mixed $rows
	 *
	 * @return object|null
	 */
	public function first_row( $rows ) {

		if ( is_wp_error( $rows ) || ! is_array( $rows ) || empty( $rows ) ) {
			return null;
		}

		$row = reset( $rows );

		return is_object( $row ) ? $row : null;
	}
}
