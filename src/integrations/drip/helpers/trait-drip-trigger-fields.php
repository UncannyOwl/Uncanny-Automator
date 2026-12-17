<?php

namespace Uncanny_Automator\Integrations\Drip;

use Exception;

/**
 * The fields Drip's triggers have after the Drip account, and the lists they
 * load. A trigger watches through the platform, so its lists are read on
 * the platform connection whichever route the actions take.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
trait Drip_Trigger_Fields {

	/**
	 * The removed-tag trigger's Tag field: the tag trigger's, with what runs it.
	 *
	 * @return array
	 */
	public function get_removed_tag_trigger_config() {
		return array_merge(
			$this->get_tag_trigger_config(),
			array( 'description' => esc_html_x( 'Automator\'s own "Remove a tag from a subscriber" runs this trigger too.', 'Drip', 'uncanny-automator' ) )
		);
	}

	/**
	 * A campaign trigger's Campaign field: the chosen account's campaigns, "Any campaign" first.
	 *
	 * @param string $description The field's description; none by default.
	 *
	 * @return array
	 */
	public function get_campaign_trigger_config( $description = '' ) {
		return array(
			'option_code'           => 'DRIP_CAMPAIGN',
			'label'                 => esc_html_x( 'Campaign', 'Drip', 'uncanny-automator' ),
			'description'           => $description,
			'input_type'            => 'select',
			'options'               => array(),
			'required'              => true,
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_parent_config( 'campaigns_any', array( 'DRIP_ACCOUNT' ) ),
		);
	}

	/**
	 * The custom field trigger's Field field: the chosen account's custom fields, "Any field" first, or a field's
	 * identifier typed in.
	 *
	 * @return array
	 */
	public function get_custom_field_trigger_config() {
		return array(
			'option_code'           => 'DRIP_FIELD',
			'label'                 => esc_html_x( 'Custom field', 'Drip', 'uncanny-automator' ),
			'description'           => esc_html_x( 'Each custom field that changes runs this trigger once.', 'Drip', 'uncanny-automator' ),
			'input_type'            => 'select',
			'options'               => array(),
			'required'              => true,
			'supports_custom_value' => true,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_parent_config( 'custom_fields_any', array( 'DRIP_ACCOUNT' ) ),
		);
	}

	/**
	 * A text field a trigger matches the event against; empty matches every event.
	 *
	 * @param string $option_code The field.
	 * @param string $label       Its label.
	 * @param string $description Its description.
	 *
	 * @return array
	 */
	public function get_text_trigger_config( $option_code, $label, $description ) {
		return array(
			'option_code'     => $option_code,
			'label'           => $label,
			'description'     => $description,
			'input_type'      => 'text',
			'required'        => false,
			'supports_tokens' => false,
		);
	}

	/**
	 * The chosen account's campaigns, with "Any campaign" first, for the campaign triggers.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_campaigns_any( $request ): array {
		try {
			$options = array(
				array(
					'text'  => esc_html_x( 'Any campaign', 'Drip', 'uncanny-automator' ),
					'value' => '-1',
				),
			);

			return $this->remote_data_success( array_merge( $options, Drip_Api_Caller::campaign_options( $this->read_list( $request, 'platform_campaigns' ) ) ) );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The chosen account's custom fields, with "Any field" first, for the custom field trigger: every identifier Drip
	 * lists, `first_name` and `last_name` included (the actions leave those two out, as fields of their own).
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_custom_fields_any( $request ): array {
		try {
			$options = array(
				array(
					'text'  => esc_html_x( 'Any field', 'Drip', 'uncanny-automator' ),
					'value' => '-1',
				),
			);
			foreach ( $this->read_list( $request, 'platform_custom_field_identifiers' ) as $identifier ) {
				if ( is_string( $identifier ) && '' !== $identifier ) {
					$options[] = array(
						'text'  => $identifier,
						'value' => $identifier,
					);
				}
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}
}
