<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

/**
 * What "A contact is updated in {{a list}}" and "A contact in {{a list}} is
 * unsubscribed" share: the List field ("Any list" first), the contact's tokens
 * with its custom fields and the change's source and time, a run only for its
 * own event type on the connection in use and for the list the recipe names,
 * and one charge per delivered event. Each trigger names its event in
 * event_type(). An anonymous run: the contact's email never binds a WordPress
 * user (R1); it is a token.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Constant_Contact_App_Helpers $helpers
 */
trait Constant_Contact_Contact_Change_Trigger {

	/**
	 * The platform's event type this trigger runs for: `contact.updated` or `contact.unsubscribed`.
	 *
	 * @return string
	 */
	abstract protected function event_type();

	/**
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_list_trigger_config(),
		);
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Constant_Contact_Contact_Tokens::define_change_tokens( $this->event_type() ), $tokens );
	}

	/**
	 * The event came on the connection in use, is this trigger's, and the contact is in the list the recipe names.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && $this->event_type() === ( $event['event_type'] ?? null )
			&& $this->helpers->delivered_on_the_connection_in_use( $hook_args )
			&& $this->helpers->event_in_list( $trigger, $event );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		return $this->with_field_tokens(
			$completed_trigger,
			Constant_Contact_Contact_Tokens::hydrate_change_tokens(
				$this->event_type(),
				$hook_args[0] ?? null,
				array( $this->helpers, 'date_time_text' ),
				$this->helpers->custom_field_names()
			)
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
