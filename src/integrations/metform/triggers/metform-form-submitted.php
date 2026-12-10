<?php

namespace Uncanny_Automator\Integrations\Metform;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Metform_Form_Submitted
 *
 * "{{A form}} is submitted": the anonymous half of the form pair. The run keeps
 * whoever is logged in when the form is submitted, if anyone; a typed email is
 * a token, never a binding (R1).
 *
 * @package Uncanny_Automator\Integrations\Metform
 * @since 8.2.0
 *
 * @property Metform_Helpers $item_helpers
 */
class Metform_Form_Submitted extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'METFORM_FORM_SUBMITTED', 'METFORM' )
			->trigger_meta( 'METFORM_FORM' )
			->trigger_type( 'anonymous' )
			->hook( 'metform_after_store_form_data', 10, 4 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected form */
				esc_html_x( '{{A form:%1$s}} is submitted', 'MetForm', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( '{{A form}} is submitted', 'MetForm', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array( $this->item_helpers->form_field() );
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
			$this->item_helpers->submission_token_definitions( $trigger['meta'][ $this->get_trigger_meta() ] ?? '' )
		);
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return $this->item_helpers->matches_form( $trigger['meta'][ $this->get_trigger_meta() ] ?? '', $hook_args[0] ?? 0 );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {
		return $this->item_helpers->submission_token_values( $trigger['meta'][ $this->get_trigger_meta() ] ?? '', $hook_args );
	}

	/**
	 * A field token saved before its form was converted to MetForm's builder
	 * reads the field's converted id.
	 *
	 * @param mixed $value
	 * @param mixed $pieces
	 * @param mixed $recipe_id
	 * @param mixed $trigger_data
	 * @param mixed $user_id
	 * @param mixed $replace_arg
	 *
	 * @return mixed
	 */
	public function fetch_token_data( $value, $pieces, $recipe_id, $trigger_data, $user_id, $replace_arg ) {
		return parent::fetch_token_data( $value, $this->item_helpers->saved_token_pieces( $pieces, $replace_arg ), $recipe_id, $trigger_data, $user_id, $replace_arg );
	}
}
