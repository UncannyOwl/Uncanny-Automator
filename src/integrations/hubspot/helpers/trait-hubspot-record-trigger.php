<?php

namespace Uncanny_Automator\Integrations\HubSpot;

/**
 * What every HubSpot trigger of one event shares, beside "A contact is created in
 * HubSpot": no field (the account is the connection's own), the tokens of its
 * event (HubSpot_Record_Tokens), a run only for its own event type on the
 * connection in use, and one charge per delivered event. Each trigger names its
 * event in event_type(). An app webhook about a record never binds a WordPress
 * user: each trigger is anonymous, and an email it carries is a token.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property HubSpot_App_Helpers $helpers
 */
trait HubSpot_Record_Trigger {

	/**
	 * The platform's event type this trigger runs for, e.g. `company.creation`.
	 *
	 * @return string
	 */
	abstract protected function event_type();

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
		return array_merge( HubSpot_Record_Tokens::define_tokens( $this->event_type() ), $tokens );
	}

	/**
	 * An event of this trigger's type that names its record, on the connection in use.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && $this->event_type() === ( $event['event_type'] ?? null )
			&& '' !== HubSpot_Trigger_Events::record_id( $event )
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
			HubSpot_Record_Tokens::hydrate_tokens( $this->event_type(), $event, $this->helpers->date_time_text( is_array( $event ) ? ( $event['occurred_at'] ?? '' ) : '' ) )
		);
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once.
	 *
	 * @param array $trigger   The trigger that is completing.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
