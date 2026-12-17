<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Profilepress_User_Registers
 *
 * "A user registers through {{a form}}". ProfilePress passes the account it just
 * created, so the run binds that user when automator_can_bind_user() allows it (R1):
 * a form can give new accounts a role that manages the site. Form IDs repeat across form types, so
 * the pill's values are `{type}:{form_id}`; the membership checkout and the
 * login/registration widget both pass form 0, and the signup source ProfilePress
 * records on the account tells them apart (Q9 a).
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 *
 * @property Profilepress_Helpers $item_helpers
 *
 * @since 8.3.0
 */
class Profilepress_User_Registers extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'PROFILEPRESS_USER_REGISTERS', 'PROFILEPRESS' )
			->trigger_meta( 'PROFILEPRESS_FORM' )
			->hook( 'ppress_after_registration', 10, 4 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_is_login_required( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The form */
				esc_html_x( 'A user registers through {{a form:%1$s}}', 'ProfilePress', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user registers through {{a form}}', 'ProfilePress', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Form', 'ProfilePress', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'registration_forms' ),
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
		return array_merge( $tokens, $this->item_helpers->tokens()->registration_definitions() );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args $form_id, $user_data, $user_id, $is_melange.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$user_id = $this->item_helpers->positive_int( $hook_args[2] ?? 0 );
		$user    = 0 === $user_id ? false : get_userdata( $user_id );

		if ( false === $user || ! automator_can_bind_user( $user ) ) {
			return false;
		}

		$selected = $this->item_helpers->selected_value( $trigger, $this->get_trigger_meta() );

		if ( '' === $selected ) {
			return false;
		}

		if ( '-1' !== $selected && $selected !== $this->source_key( $hook_args, $user_id ) ) {
			return false;
		}

		$this->set_user_id( $user_id );

		return true;
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		$user_id = $this->item_helpers->positive_int( $hook_args[2] ?? 0 );
		$key     = $this->source_key( $hook_args, $user_id );
		$type    = (string) strtok( $key, ':' );

		return $this->item_helpers->tokens()->registration_values(
			$user_id,
			$hook_args[1] ?? array(),
			absint( $hook_args[0] ?? 0 ),
			$type,
			in_array( $type, array( 'checkout', 'tab_widget' ), true ) ? $type : ( '' === $type ? '' : 'form' )
		);
	}

	/**
	 * The pill value this registration matches: `melange:{id}` or `registration:{id}`
	 * for a form, `checkout:0` or `tab_widget:0` by the signup source ProfilePress
	 * recorded on the account, '' when none applies.
	 *
	 * @param array $hook_args
	 * @param int   $user_id
	 *
	 * @return string
	 */
	private function source_key( $hook_args, $user_id ) {

		$form_id = $this->item_helpers->positive_int( $hook_args[0] ?? 0 );

		if ( true === ( $hook_args[3] ?? false ) && 0 < $form_id ) {
			return 'melange:' . $form_id;
		}

		if ( 0 < $form_id ) {
			return 'registration:' . $form_id;
		}

		$via = 0 < $user_id ? (string) get_user_meta( $user_id, '_pp_signup_via', true ) : '';

		return in_array( $via, array( 'checkout', 'tab_widget' ), true ) ? $via . ':0' : '';
	}
}
