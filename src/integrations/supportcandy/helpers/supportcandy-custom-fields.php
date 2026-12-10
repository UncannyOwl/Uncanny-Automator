<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

/**
 * Class Supportcandy_Custom_Fields
 *
 * The SupportCandy custom fields "Create a ticket" offers, and the ticket
 * columns it writes for them.
 *
 * Only the ticket and agent-only fields of SupportCandy's twelve core value
 * types are offered (decided 2026-10-05, CR1). Skipped: both file-attachment
 * types, whose ticket-created listener moves every attachment id in the field
 * onto the new ticket whoever uploaded it; `cf_html`, which stores nothing;
 * the default `df_*` fields; and any type an add-on registers, whose storage
 * format is not in the base plugin.
 *
 * Each value is written in the format the type's set_create_ticket_data()
 * writes, and an empty value takes the type's get_default_value().
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 */
class Supportcandy_Custom_Fields {

	/**
	 * Offered type slugs and the action field each one gets.
	 */
	const TYPES = array(
		'cf_textfield'     => 'text',
		'cf_textarea'      => 'textarea',
		'cf_email'         => 'email',
		'cf_url'           => 'url',
		'cf_number'        => 'float',
		'cf_date'          => 'date',
		'cf_datetime'      => 'text',
		'cf_time'          => 'time',
		'cf_single_select' => 'select',
		'cf_multi_select'  => 'select',
		'cf_radio_button'  => 'select',
		'cf_checkbox'      => 'select',
	);

	/**
	 * Types that store several option ids, pipe-joined.
	 */
	const MULTIPLE = array( 'cf_multi_select', 'cf_checkbox' );

	/**
	 * @var Supportcandy_Helpers
	 */
	private $helpers;

	/**
	 * @param Supportcandy_Helpers $helpers
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * Offered fields, keyed by slug.
	 *
	 * @return array
	 */
	public function fields() {

		if ( ! class_exists( '\WPSC_Custom_Field' ) || ! is_array( \WPSC_Custom_Field::$custom_fields ) ) {
			return array();
		}

		$fields = array();

		foreach ( \WPSC_Custom_Field::$custom_fields as $cf ) {

			$slug = (string) $this->helpers->entity_attr( $cf, 'slug' );

			if ( '' === $slug || ! isset( self::TYPES[ $this->type_slug( $cf ) ] ) ) {
				continue;
			}

			if ( in_array( (string) $this->helpers->entity_attr( $cf, 'field' ), array( 'ticket', 'agentonly' ), true ) ) {
				$fields[ $slug ] = $cf;
			}
		}

		return $fields;
	}

	/**
	 * One optional action field per offered custom field.
	 *
	 * @return array
	 */
	public function options() {

		$options = array();

		foreach ( $this->fields() as $slug => $cf ) {

			$type  = $this->type_slug( $cf );
			$field = array(
				'option_code' => $this->option_code( $slug ),
				'label'       => $this->field_name( $cf ),
				'input_type'  => self::TYPES[ $type ],
				'required'    => false,
				'description' => esc_html_x( "Leave empty to use the field's default value.", 'SupportCandy', 'uncanny-automator' ),
			);

			if ( 'cf_datetime' === $type ) {
				$field['placeholder'] = esc_html_x( 'YYYY-MM-DD HH:MM', 'SupportCandy', 'uncanny-automator' );
			}

			if ( 'cf_textarea' === $type ) {
				$field['supports_tinymce'] = false;
			}

			if ( 'select' === self::TYPES[ $type ] ) {
				$field = array_merge( $field, $this->select_args( $cf, $type ) );
			}

			$options[] = $field;
		}

		return $options;
	}

	/**
	 * Ticket columns from the action's values.
	 *
	 * @param array $parsed
	 *
	 * @return array array( 'data' => slug => value, 'invalid' => field names ).
	 */
	public function ticket_data( $parsed ) {

		$data    = array();
		$invalid = array();

		foreach ( $this->fields() as $slug => $cf ) {

			$value = $this->stored_value( $cf, $parsed[ $this->option_code( $slug ) ] ?? '' );

			if ( null === $value ) {
				$invalid[] = $this->field_name( $cf );
				continue;
			}

			if ( '' === $value ) {
				$value = $this->default_value( $cf );
			}

			if ( '' !== $value ) {
				$data[ $slug ] = $value;
			}
		}

		return array(
			'data'    => $data,
			'invalid' => $invalid,
		);
	}

	/**
	 * @param string $slug
	 *
	 * @return string
	 */
	private function option_code( $slug ) {
		return 'WPSC_CF_' . $slug;
	}

	/**
	 * @param object $cf
	 *
	 * @return string
	 */
	private function field_name( $cf ) {
		return (string) $this->helpers->entity_attr( $cf, 'name' );
	}

	/**
	 * The field type's slug, the test SupportCandy itself uses.
	 *
	 * @param object $cf
	 *
	 * @return string
	 */
	private function type_slug( $cf ) {

		$type = $this->helpers->entity_attr( $cf, 'type' );

		if ( ! is_string( $type ) || '' === $type || ! class_exists( $type ) || ! property_exists( $type, 'slug' ) ) {
			return '';
		}

		return (string) $type::$slug;
	}

	/**
	 * @param object $cf
	 * @param string $type
	 *
	 * @return array
	 */
	private function select_args( $cf, $type ) {

		$multiple = in_array( $type, self::MULTIPLE, true );
		$choices  = array();

		// An optional single select would otherwise pick its first option.
		if ( ! $multiple ) {
			$choices[] = array(
				'value' => '',
				'text'  => esc_html_x( 'Default value', 'SupportCandy', 'uncanny-automator' ),
			);
		}

		foreach ( $this->choices( $cf ) as $id => $name ) {
			$choices[] = array(
				'value' => (string) $id,
				'text'  => $name,
			);
		}

		return array(
			'options'                  => $choices,
			'options_show_id'          => false,
			'supports_multiple_values' => $multiple,
		);
	}

	/**
	 * The field's options, id => name.
	 *
	 * @param object $cf
	 *
	 * @return array
	 */
	private function choices( $cf ) {

		if ( ! method_exists( $cf, 'get_options' ) ) {
			return array();
		}

		try {
			$rows = $cf->get_options();
		} catch ( \Throwable $e ) {
			return array();
		}

		$choices = array();

		foreach ( (array) $rows as $row ) {
			$id = $this->helpers->model_id( $row );
			if ( 0 !== $id ) {
				$choices[ $id ] = $this->helpers->row_label( $row, $id );
			}
		}

		return $choices;
	}

	/**
	 * The column value for one field: '' when left empty, null when the value
	 * cannot be stored.
	 *
	 * @param object $cf
	 * @param mixed  $raw
	 *
	 * @return string|null
	 */
	private function stored_value( $cf, $raw ) {

		$type = $this->type_slug( $cf );

		if ( in_array( $type, self::MULTIPLE, true ) ) {
			return $this->multiple_value( $cf, $raw );
		}

		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';

		if ( '' === $raw ) {
			return '';
		}

		switch ( $type ) {
			case 'cf_textfield':
				$limit = absint( $this->helpers->entity_attr( $cf, 'char_limit' ) );
				$limit = ( 0 !== $limit && $limit < 255 ) ? $limit : 255;
				return mb_substr( sanitize_text_field( $raw ), 0, $limit );
			case 'cf_textarea':
				$value = sanitize_textarea_field( $raw );
				$limit = absint( $this->helpers->entity_attr( $cf, 'char_limit' ) );
				return ( 0 !== $limit && mb_strlen( $value ) > $limit ) ? null : $value;
			case 'cf_email':
				$value = strtolower( sanitize_email( $raw ) );
				return is_email( $value ) ? $value : null;
			case 'cf_url':
				$value = esc_url_raw( $raw );
				return false !== filter_var( $value, FILTER_VALIDATE_URL ) ? $value : null;
			case 'cf_number':
				return is_numeric( $raw ) ? $raw : null;
			case 'cf_date':
				return $this->date_value( $raw, 'Y-m-d 00:00:00' );
			case 'cf_datetime':
				return $this->date_value( $raw, 'Y-m-d H:i:00' );
			case 'cf_time':
				return $this->date_value( $raw, 'H:i' );
			default:
				return $this->choice_id( $cf, $raw );
		}
	}

	/**
	 * Pipe-joined option ids, as multi-value fields store them.
	 *
	 * @param object $cf
	 * @param mixed  $raw
	 *
	 * @return string|null
	 */
	private function multiple_value( $cf, $raw ) {

		$ids = array();

		foreach ( $this->value_list( $raw ) as $one ) {

			$one = is_scalar( $one ) ? trim( (string) $one ) : '';

			if ( '' === $one ) {
				continue;
			}

			$id = $this->choice_id( $cf, $one );

			if ( null === $id ) {
				return null;
			}

			$ids[] = $id;
		}

		return implode( '|', array_unique( $ids ) );
	}

	/**
	 * A multi-select value as a list: an array, a JSON array or a
	 * comma-separated string.
	 *
	 * @param mixed $raw
	 *
	 * @return array
	 */
	private function value_list( $raw ) {

		if ( is_array( $raw ) ) {
			return $raw;
		}

		$raw = is_scalar( $raw ) ? trim( (string) $raw ) : '';

		if ( '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );

		return is_array( $decoded ) ? $decoded : explode( ',', $raw );
	}

	/**
	 * The option id a value names, by id or by name.
	 *
	 * @param object $cf
	 * @param string $value
	 *
	 * @return string|null
	 */
	private function choice_id( $cf, $value ) {

		foreach ( $this->choices( $cf ) as $id => $name ) {
			if ( (string) $id === $value || 0 === strcasecmp( $name, $value ) ) {
				return (string) $id;
			}
		}

		return null;
	}

	/**
	 * @param string $raw
	 * @param string $format
	 *
	 * @return string|null
	 */
	private function date_value( $raw, $format ) {

		$moment = date_create( $raw, wp_timezone() );

		return false === $moment ? null : $moment->format( $format );
	}

	/**
	 * The type's own default for the field.
	 *
	 * @param object $cf
	 *
	 * @return string
	 */
	private function default_value( $cf ) {

		$type = $this->helpers->entity_attr( $cf, 'type' );

		if ( ! is_string( $type ) || ! method_exists( $type, 'get_default_value' ) ) {
			return '';
		}

		try {
			$value = call_user_func( array( $type, 'get_default_value' ), $cf );
		} catch ( \Throwable $e ) {
			return '';
		}

		return is_scalar( $value ) ? (string) $value : '';
	}
}
