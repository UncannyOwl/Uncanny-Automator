<?php

namespace Uncanny_Automator;

/**
 * Automator_Send_Webhook_Fields
 */
class Automator_Send_Webhook_Fields {
	/**
	 * Automator_Send_Webhook_Fields instance
	 *
	 * @var
	 */
	public static $instance;
	/**
	 * Store data types
	 *
	 * @var array
	 */
	private $data_format_types;
	/**
	 * @var array
	 */
	private $data_types = array();
	/**
	 * @var array
	 */
	private $data_types_key_store = array();

	/**
	 * Get instance
	 *
	 * @return Automator_Send_Webhook_Fields
	 */
	public static function get_instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor
	 */
	public function __construct() {
	}

	/**
	 * The data formats a webhook can be sent in, as value => label, which is what the
	 * `automator_outgoing_webhook_content_types` filter takes and returns.
	 *
	 * @return mixed
	 */
	public function get_data_format_types() {
		return apply_filters(
			'automator_outgoing_webhook_content_types',
			array(
				'x-www-form-urlencoded' => 'x-www-form-urlencoded',
				'form-data'             => 'form-data',
				'json'                  => 'JSON',
				'plain'                 => 'Text',
				'html'                  => 'HTML',
				'xml'                   => 'XML',
				'GraphQL'               => 'GraphQL',
				'raw'                   => 'Raw',
			)
		);
	}

	/**
	 * Return options Group for all outgoing webhooks. Every list of choices is a list of value and text pairs.
	 *
	 * @param $action_meta
	 * @param bool $data_format_required
	 * @param string|null $default_data_format The data format chosen by default.
	 * @param array $allowed
	 *
	 * @return array
	 */
	public function options_group( $action_meta, $data_format_required = true, $default_data_format = null, $allowed = array() ) {

		if ( null === $default_data_format ) {
			$default_data_format = 'x-www-form-urlencoded';
		}

		$fields = array();

		// Webhook URL
		$fields[] = array(
			'input_type'      => 'url',
			'option_code'     => 'WEBHOOK_URL',
			'label'           => esc_attr__( 'URL', 'uncanny-automator' ),
			'supports_tokens' => true,
			'required'        => true,
			'description'     => esc_attr__( 'Enter the URL of the destination webhook.', 'uncanny-automator' ),
		);

		// Action event
		$fields[] = array(
			'input_type'    => 'select',
			'option_code'   => 'ACTION_EVENT',
			/* translators: HTTP request method */
			'label'         => esc_attr__( 'Request method', 'uncanny-automator' ),
			'description'   => esc_attr__( 'Select the HTTP request method supported by the webhook destination. If you are unsure, leave this value unchanged unless you are experiencing issues.', 'uncanny-automator' ),
			'required'      => true,
			'default_value' => 'POST',
			'options'       => array(
				array(
					'value' => 'GET',
					'text'  => 'GET',
				),
				array(
					'value' => 'PUT',
					'text'  => 'PUT',
				),
				array(
					'value' => 'POST',
					'text'  => 'POST',
				),
				array(
					'value' => 'PATCH',
					'text'  => 'PATCH',
				),
				array(
					'value' => 'DELETE',
					'text'  => 'DELETE',
				),
				array(
					'value' => 'HEAD',
					'text'  => 'HEAD',
				),
				array(
					'value' => 'OPTIONS',
					'text'  => 'OPTIONS',
				),
			),
		);

		// Data format field
		if ( $data_format_required ) {
			$options  = $this->get_data_format_types();
			$new_list = array();
			if ( ! empty( $allowed ) ) {
				foreach ( $allowed as $allow ) {
					$value              = isset( $options[ $allow ] ) ? $options[ $allow ] : strtoupper( $allow );
					$new_list[ $allow ] = $value;
				}
				$options = $new_list;
			}
			$data_formats = array(
				'input_type'            => 'select',
				'option_code'           => 'DATA_FORMAT',
				/* translators: HTTP request method */
				'label'                 => esc_attr__( 'Data format', 'uncanny-automator' ),
				'description'           => esc_attr__( 'Select the data format supported by the webhook destination. If you are unsure, leave this value unchanged unless you are experiencing issues.', 'uncanny-automator' ),
				'required'              => false,
				'supports_custom_value' => false,
				'default_value'         => $default_data_format,
				'options'               => automator_array_as_options( $options ),
				'dynamic_visibility'    => array(
					'default_state'    => 'visible',
					'visibility_rules' => array(
						array(
							'operator'             => 'OR',
							'rule_conditions'      => array(
								array(
									'option_code' => 'ACTION_EVENT',
									'compare'     => '==',
									'value'       => 'GET',
								),
								array(
									'option_code' => 'ACTION_EVENT',
									'compare'     => '==',
									'value'       => 'HEAD',
								),
							),
							'resulting_visibility' => 'hide',
						),
					),
				),
			);
			$fields[]     = $data_formats;
		}

		// Authorizations.
		$fields[] = array(
			'input_type'  => 'text',
			'option_code' => 'WEBHOOK_AUTHORIZATIONS',
			'label'       => esc_attr__( 'Authorization', 'uncanny-automator' ),
			'description' => esc_attr__( 'The authorization string will be automatically incorporated into the header. Once saved, the value will be masked.', 'uncanny-automator' ),
			'required'    => false,
		);

		// Header
		$fields[] = array(
			'input_type'        => 'repeater',
			'option_code'       => 'WEBHOOK_HEADERS',
			'label'             => esc_attr__( 'Headers', 'uncanny-automator' ),
			'description'       => esc_attr__( 'Add any HTTP request headers required by the webhook destination.', 'uncanny-automator' ),
			'required'          => false,
			'default_value'     => array(
				array(
					'NAME'  => 'Accept',
					'VALUE' => 'application/json',
				),
			),
			'fields'            => array(
				array(
					'input_type'      => 'text',
					'option_code'     => 'NAME',
					'label'           => esc_attr__( 'Name', 'uncanny-automator' ),
					'supports_tokens' => true,
					'required'        => true,
				),
				array(
					'input_type'      => 'text',
					'option_code'     => 'VALUE',
					'label'           => esc_attr__( 'Value', 'uncanny-automator' ),
					'supports_tokens' => true,
					'required'        => true,
				),
			),

			/* translators: Non-personal infinitive verb */
			'add_row_button'    => esc_attr__( 'Add header', 'uncanny-automator' ),
			/* translators: Non-personal infinitive verb */
			'remove_row_button' => esc_attr__( 'Remove header', 'uncanny-automator' ),
		);

		// Fields.
		$fields[] = array(
			'input_type'        => 'repeater',
			'option_code'       => 'WEBHOOK_FIELDS',
			'label'             => esc_attr__( 'Body', 'uncanny-automator' ),
			'required'          => false,
			'fields'            => array(
				array(
					'input_type'      => 'text',
					'option_code'     => 'KEY',
					'label'           => esc_attr__( 'Key', 'uncanny-automator' ),
					'supports_tokens' => true,
					'required'        => false,
					'placeholder'     => esc_html__( 'first_name', 'uncanny-automator' ),
					'description'     => sprintf( '<i>%s</i>', esc_html__( 'Separate keys with / to build nested data.', 'uncanny-automator' ) ),
				),
				array(
					'option_code'     => 'VALUE_TYPE',
					'label'           => esc_html__( 'Data type', 'uncanny-automator' ),
					'input_type'      => 'select',
					'required'        => false,
					'options_show_id' => false,
					'options'         => $this->get_webhook_data_types(),
				),
				array(
					'input_type'      => 'text',
					'option_code'     => 'VALUE',
					'label'           => esc_attr__( 'Value', 'uncanny-automator' ),
					'supports_tokens' => true,
					'required'        => false,
				),
			),

			/* translators: Non-personal infinitive verb */
			'add_row_button'    => esc_attr__( 'Add pair', 'uncanny-automator' ),
			/* translators: Non-personal infinitive verb */
			'remove_row_button' => esc_attr__( 'Remove pair', 'uncanny-automator' ),
		);

		return array( $action_meta => $fields );
	}

	/**
	 * The fields of "Send raw JSON to a webhook": the shared URL, method, authorization and headers fields, then
	 * a JSON body in place of the data format and the Body rows. Only the methods that carry a body are offered.
	 *
	 * @since 8.3.0
	 *
	 * @param string $action_meta The action's meta code.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function raw_json_fields( $action_meta ) {

		$fields = array();

		foreach ( $this->options_group( $action_meta, false )[ $action_meta ] as $field ) {

			if ( 'WEBHOOK_FIELDS' === $field['option_code'] ) {
				continue;
			}

			if ( 'ACTION_EVENT' === $field['option_code'] ) {
				$field['options'] = array_values(
					array_filter(
						$field['options'],
						static function ( $option ) {
							return in_array( $option['value'], array( 'POST', 'PUT', 'PATCH', 'DELETE' ), true );
						}
					)
				);
			}

			$fields[] = $field;
		}

		$fields[] = array(
			'input_type'      => 'textarea',
			'option_code'     => 'WEBHOOK_BODY',
			'label'           => esc_attr__( 'Body', 'uncanny-automator' ),
			'description'     => esc_attr__( 'The JSON to send, exactly as written. A token inside quotes is escaped so the JSON stays valid. A token outside quotes is inserted as it is, and an empty one is sent as null.', 'uncanny-automator' ),
			'placeholder'     => '{ "key": "value" }',
			'supports_tokens' => true,
			'required'        => true,
		);

		return $fields;
	}

	/**
	 * @return mixed|null
	 */
	public function get_webhook_data_types() {
		return apply_filters(
			'automator_outgoing_webhook_data_types',
			array(
				array(
					'value' => 'text',
					'text'  => esc_html__( 'Text', 'uncanny-automator' ),
				),
				array(
					'value' => 'float',
					'text'  => esc_html__( 'Number', 'uncanny-automator' ),
				),
				array(
					'value' => 'bool',
					'text'  => esc_html__( 'Boolean', 'uncanny-automator' ),
				),
				array(
					'value' => 'null',
					'text'  => esc_html__( 'NULL', 'uncanny-automator' ),
				),
			)
		);
	}
}
