<?php

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact is changed in the Brevo account, by anyone: Brevo's `contact_updated`,
 * delivered by the platform. The event's `api_key_name` token (empty for a change
 * made in Brevo's screens, an automation or an import) lets a recipe tell
 * Automator's own updates apart. Which changes Brevo reports is not yet proven on
 * a real account. An anonymous run: the contact's email never binds a WordPress
 * user (R1); it is a token. No field: the Brevo account is the connection's.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Brevo_App_Helpers $helpers
 */
class Brevo_Contact_Updated extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BREVO_CONTACT_UPDATED', 'BREVO' )
			->trigger_meta( 'BREVO_CONTACT' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_brevo_contact_updated', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence( esc_html_x( 'A contact is updated', 'Brevo', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A contact is updated', 'Brevo', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array();
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Brevo_Event_Tokens::define_contact_updated_tokens(), $tokens );
	}

	/**
	 * The event came on the connection in use and is a `contact_updated`.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && 'contact_updated' === ( $event['event_type'] ?? null )
			&& $this->helpers->delivered_on_the_connection_in_use( $hook_args );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return $this->with_field_tokens(
			$completed_trigger,
			Brevo_Event_Tokens::hydrate_contact_updated_tokens( $event, $this->helpers->date_time_text( is_array( $event ) ? ( $event['occurred_at'] ?? '' ) : '' ) )
		);
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
