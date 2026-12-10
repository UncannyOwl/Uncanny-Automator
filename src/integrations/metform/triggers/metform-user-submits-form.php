<?php

namespace Uncanny_Automator\Integrations\Metform;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Metform_User_Submits_Form
 *
 * "A user submits {{a form}}": the user half of the form pair. It runs only for
 * a logged-in submitter, as the session user the framework binds, whatever
 * email was typed into the form (R1). A guest submission runs the anonymous
 * trigger only.
 *
 * @package Uncanny_Automator\Integrations\Metform
 * @since 8.2.0
 *
 * @property Metform_Helpers $item_helpers
 */
class Metform_User_Submits_Form extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'METFORM_USER_SUBMITS_FORM', 'METFORM' )
			->trigger_meta( 'METFORM_FORM' )
			->hook( 'metform_after_store_form_data', 10, 4 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected form */
				esc_html_x( 'A user submits {{a form:%1$s}}', 'MetForm', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user submits {{a form}}', 'MetForm', 'uncanny-automator' ) );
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
		return is_user_logged_in() && $this->item_helpers->matches_form( $trigger['meta'][ $this->get_trigger_meta() ] ?? '', $hook_args[0] ?? 0 );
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
