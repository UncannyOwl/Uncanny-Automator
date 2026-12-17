<?php

namespace Uncanny_Automator\Integrations\Drip;

/**
 * What every Drip trigger built on one platform event shares: the Drip
 * account it watches first, then its own fields; the tokens of its event
 * (Drip_Event_Tokens); a run only for its own event type on the watched
 * account, when its own fields match; and one charge per delivered event.
 * Each trigger names its event in event_type(). A webhook about a subscriber
 * never binds a WordPress user: each trigger is anonymous, and the
 * subscriber's email is a token.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
trait Drip_Event_Trigger {

	/**
	 * The platform's event type this trigger runs for, e.g. `subscriber.created`.
	 *
	 * @return string
	 */
	abstract protected function event_type();

	/**
	 * The trigger's fields after the Drip account.
	 *
	 * @return array[]
	 */
	protected function own_options() {
		return array();
	}

	/**
	 * Whether the event matches the trigger's fields after the Drip account.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	protected function own_fields_match( $trigger, array $event ) {
		return true;
	}

	/**
	 * The tokens of the trigger's fields after the Drip account: what the event carried for each.
	 *
	 * @param array<string, string> $tokens The event's tokens.
	 *
	 * @return array<string, string>
	 */
	protected function own_field_tokens( array $tokens ) {
		return array();
	}

	/**
	 * @return array
	 */
	public function options() {
		return array_merge( array( $this->helpers->get_account_trigger_config() ), $this->own_options() );
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Drip_Event_Tokens::define_event_tokens( $this->event_type() ), $tokens );
	}

	/**
	 * An event of this trigger's type, of the watched account, that matches the trigger's fields.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && $this->event_type() === ( $event['event_type'] ?? null )
			&& $this->helpers->event_in_account( $trigger, $event )
			&& $this->own_fields_match( $trigger, $event );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event  = $hook_args[0] ?? null;
		$tokens = Drip_Event_Tokens::hydrate_event_tokens(
			$this->event_type(),
			$event,
			$this->helpers->date_time_text( is_array( $event ) ? ( $event['occurred_at'] ?? '' ) : '' )
		);

		return Drip_Event_Tokens::field_tokens( $completed_trigger, array_merge( $tokens, $this->own_field_tokens( $tokens ) ) );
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
