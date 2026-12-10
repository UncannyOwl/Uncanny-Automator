<?php

namespace Uncanny_Automator\Integrations\Bit_Form;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Bit_Form_Form_Submitted
 *
 * "{{A form}} is submitted": the anonymous half of the form pair. It runs as the
 * logged-in submitter when there is one, and with no user for a guest; the
 * entry's account is a token, never the run's user (R1).
 *
 * @package Uncanny_Automator\Integrations\Bit_Form
 * @since 8.2.0
 *
 * @property Bit_Form_Helpers $item_helpers
 */
class Bit_Form_Form_Submitted extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BIT_FORM_FORM_SUBMITTED', 'BIT_FORM' )
			->trigger_meta( 'BIT_FORM_FORM' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_bit_form_entry_created', 10, 4 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected form */
				esc_html_x( '{{A form:%1$s}} is submitted', 'Bit Form', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( '{{A form}} is submitted', 'Bit Form', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {

		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Form', 'Bit Form', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'forms' ),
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
		return array_merge(
			$tokens,
			$this->item_helpers->tokens()->submission_definitions( $trigger['meta'][ $this->get_trigger_meta() ] ?? '' )
		);
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args $form_id, $entry_id, $data, $files.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return $this->item_helpers->matches_form( $trigger, $hook_args[0] ?? 0, $this->get_trigger_meta() );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {
		return $this->item_helpers->tokens()->submission_values( $trigger['meta'][ $this->get_trigger_meta() ] ?? '', $hook_args );
	}
}
