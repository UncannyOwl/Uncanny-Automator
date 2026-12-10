<?php

namespace Uncanny_Automator\Integrations\Metform;

/**
 * Class Metform_Tokens
 *
 * The submission tokens "{{A form}} is submitted" and "A user submits {{a form}}"
 * share, as a define/hydrate pair (R23): the form, the entry, the submission
 * date, the submitter email, and one token per input field of the selected form.
 *
 * The hook's form data is the raw request, so a card number is masked here and
 * uploaded files come from the hook's upload list, not the request.
 *
 * @package Uncanny_Automator\Integrations\Metform
 */
class Metform_Tokens {

	/**
	 * Field types that never become a token: passwords, and captcha answers.
	 */
	const EXCLUDED_TYPES = array( 'mf-password', 'mf-recaptcha', 'mf-simple-captcha' );

	/**
	 * @var Metform_Helpers
	 */
	private $helpers;

	/**
	 * @param Metform_Helpers $helpers
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * The submission tokens. Field tokens only for a selected form, none for
	 * "Any form".
	 *
	 * @param mixed $selected The saved Form selection.
	 *
	 * @return array
	 */
	public function definitions( $selected ) {

		$definitions = array(
			$this->token( 'MF_FORM_ID', esc_html_x( 'Form ID', 'MetForm', 'uncanny-automator' ), 'int' ),
			$this->token( 'MF_FORM_NAME', esc_html_x( 'Form name', 'MetForm', 'uncanny-automator' ) ),
			$this->token( 'MF_ENTRY_ID', esc_html_x( 'Entry ID', 'MetForm', 'uncanny-automator' ), 'int' ),
			$this->token( 'MF_SUBMITTED_ON', esc_html_x( 'Submission date', 'MetForm', 'uncanny-automator' ), 'datetime' ),
			$this->token( 'MF_SUBMITTER_EMAIL', esc_html_x( 'Submitter email', 'MetForm', 'uncanny-automator' ), 'email' ),
		);

		foreach ( $this->fields( $this->selected_form( $selected ) ) as $token_id => $field ) {
			$definitions[] = $this->token( $token_id, $field['label'] );
		}

		return $definitions;
	}

	/**
	 * Values for every token definitions() declares for the same selection.
	 *
	 * @param mixed $selected  The saved Form selection.
	 * @param array $hook_args $form_id, $form_data, $form_settings, $attributes.
	 *
	 * @return array
	 */
	public function values( $selected, $hook_args ) {

		$form_id    = $this->positive_int( $hook_args[0] ?? 0 );
		$data       = is_array( $hook_args[1] ?? null ) ? $hook_args[1] : array();
		$attributes = is_array( $hook_args[3] ?? null ) ? $hook_args[3] : array();

		$values = array(
			'MF_FORM_ID'         => $form_id,
			'MF_FORM_NAME'       => 0 < $form_id ? $this->helpers->form_name( $form_id ) : '',
			'MF_ENTRY_ID'        => Metform_Entry_Recorder::entry_for( $form_id ),
			'MF_SUBMITTED_ON'    => current_time( 'mysql' ),
			'MF_SUBMITTER_EMAIL' => $this->submitter_email( $data, $attributes ),
		);

		foreach ( $this->fields( $this->selected_form( $selected ) ) as $token_id => $field ) {
			$values[ $token_id ] = $this->field_value( $field, $data, $attributes );
		}

		return $values;
	}

	/**
	 * A field's token id: its input name with the characters MetForm 4.3.2 drops
	 * from input names removed, so the id stays the same after an upgrade and
	 * never holds the `:` the token parser splits on. '' when nothing is left.
	 *
	 * @param string $key The field's input name.
	 *
	 * @return string
	 */
	public function field_token_id( $key ) {

		$clean = preg_replace( '/[^A-Za-z0-9_\-\[\]]/', '', (string) $key );

		return '' !== $clean ? 'MF_FIELD_' . $clean : '';
	}

	/**
	 * The id to read a recipe's field token from in a run's saved values. When
	 * the token's own id was not saved, the id of the input name MetForm's
	 * builder conversion gives the field (it runs input names through
	 * sanitize_key()), if that one was: a token saved as `MF_FIELD_First_Name`
	 * reads `MF_FIELD_first_name`.
	 *
	 * @param string $token_id The token id in the recipe.
	 * @param array  $saved    The run's saved token values.
	 *
	 * @return string
	 */
	public function saved_field_token_id( $token_id, $saved ) {

		$token_id = (string) $token_id;

		if ( 0 !== strpos( $token_id, 'MF_FIELD_' ) || array_key_exists( $token_id, $saved ) ) {
			return $token_id;
		}

		$converted = $this->field_token_id( sanitize_key( substr( $token_id, strlen( 'MF_FIELD_' ) ) ) );

		return '' !== $converted && array_key_exists( $converted, $saved ) ? $converted : $token_id;
	}

	/**
	 * A card number as MetForm stores it: the last four digits, the rest starred.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function mask_card( $value ) {

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$digits = str_replace( ' ', '', trim( (string) $value ) );

		if ( '' === $digits ) {
			return '';
		}

		return str_repeat( '*', max( 0, strlen( $digits ) - 4 ) ) . substr( $digits, -4 );
	}

	/**
	 * The URLs of the files an upload field received in this submission,
	 * comma-separated.
	 *
	 * @param array  $attributes The hook's fourth argument.
	 * @param string $key        The field's input name.
	 *
	 * @return string
	 */
	public function upload_urls( $attributes, $key ) {

		$urls = array();

		foreach ( (array) ( $attributes['file_upload_info'][ $key ] ?? array() ) as $file ) {

			$url = is_array( $file ) && is_string( $file['url'] ?? null ) ? trim( $file['url'] ) : '';

			if ( '' !== $url ) {
				$urls[] = $url;
			}
		}

		return implode( ', ', $urls );
	}

	/**
	 * The address typed into the form's first email field, when it is one.
	 *
	 * @param array $data       The hook's form data.
	 * @param array $attributes The hook's fourth argument.
	 *
	 * @return string
	 */
	public function submitter_email( $data, $attributes ) {

		$field = is_string( $attributes['email_field_name'] ?? null ) ? $attributes['email_field_name'] : '';
		$email = '' !== $field && is_scalar( $data[ $field ] ?? null ) ? trim( (string) $data[ $field ] ) : '';

		return is_email( $email ) ? $email : '';
	}

	/**
	 * A value printed as one line of text; lists are comma-separated.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function scalarise( $value ) {

		if ( is_scalar( $value ) || null === $value ) {
			return (string) $value;
		}

		$flat = array();

		array_walk_recursive(
			$value,
			function ( $item ) use ( &$flat ) {
				if ( is_scalar( $item ) && '' !== (string) $item ) {
					$flat[] = (string) $item;
				}
			}
		);

		return implode( ', ', $flat );
	}

	/**
	 * The fields that get a token, by token id.
	 *
	 * @param int $form_id
	 *
	 * @return array<string,array> token id => array( 'key', 'label', 'type' )
	 */
	private function fields( $form_id ) {

		$fields = array();

		foreach ( $this->helpers->form_fields( $form_id ) as $key => $field ) {

			$token_id = $this->field_token_id( $key );

			if ( '' === $token_id || isset( $fields[ $token_id ] ) || in_array( $field['type'], self::EXCLUDED_TYPES, true ) ) {
				continue;
			}

			$fields[ $token_id ] = array( 'key' => (string) $key ) + $field;
		}

		return $fields;
	}

	/**
	 * @param array $field
	 * @param array $data
	 * @param array $attributes
	 *
	 * @return string
	 */
	private function field_value( $field, $data, $attributes ) {

		if ( 'mf-credit-card' === $field['type'] ) {
			return $this->mask_card( $data[ $field['key'] ] ?? '' );
		}

		if ( 'mf-file-upload' === $field['type'] ) {
			return $this->upload_urls( $attributes, $field['key'] );
		}

		return $this->scalarise( $data[ $field['key'] ] ?? '' );
	}

	/**
	 * The form a Form selection names, or 0 for "Any form", empty or invalid.
	 *
	 * @param mixed $selected
	 *
	 * @return int
	 */
	private function selected_form( $selected ) {
		return $this->positive_int( is_scalar( $selected ) ? trim( (string) $selected ) : '' );
	}

	/**
	 * @param mixed $value
	 *
	 * @return int A positive integer, or 0.
	 */
	private function positive_int( $value ) {

		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		return is_string( $value ) && ctype_digit( $value ) ? (int) $value : 0;
	}

	/**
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
