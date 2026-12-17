<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Profilepress_Profile_Updated
 *
 * "A user updates their profile" on a ProfilePress edit-profile form, a melange form
 * or the My Account edit-profile tab. ProfilePress updates only the logged-in user's
 * profile there, so the run keeps the session user the framework bound.
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 *
 * @property Profilepress_Helpers $item_helpers
 *
 * @since 8.3.0
 */
class Profilepress_Profile_Updated extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'PROFILEPRESS_PROFILE_UPDATED', 'PROFILEPRESS' )
			->trigger_meta( 'PROFILEPRESS_PROFILE' )
			->hook( 'ppress_after_profile_update', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_sentence( esc_html_x( 'A user updates their profile', 'ProfilePress', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A user updates their profile', 'ProfilePress', 'uncanny-automator' ) );
	}

	/**
	 * @param array $trigger
	 * @param array $tokens
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( $tokens, $this->item_helpers->tokens()->profile_definitions() );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args $user_data, $form_id, $old_user_data.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return is_user_logged_in();
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {
		return $this->item_helpers->tokens()->profile_values( get_current_user_id(), absint( $hook_args[1] ?? 0 ), $hook_args[2] ?? null );
	}
}
