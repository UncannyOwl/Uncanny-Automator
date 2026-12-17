<?php

namespace Uncanny_Automator\Integrations\HubSpot;

/**
 * What "A contact's, company's or deal's property is updated in HubSpot" share
 * (Automator-Platform `app/Integrations/HubSpot/README.md`, "Records updated and
 * forms submitted"): the platform reads the account on a timer and delivers one
 * event for each change of each property a target lists, so each trigger names
 * its properties in one field (its trigger meta), and runs for a change of one
 * of them on the connection in use. No "any property": the platform reads each
 * watched property's whole history, and HubSpot moves records for system
 * properties nobody watches. An app event about a record never binds a
 * WordPress user: each trigger is anonymous, and an email it carries is a token.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property HubSpot_App_Helpers $helpers
 */
trait HubSpot_Updated_Trigger {

	/**
	 * The platform's event type this trigger runs for, e.g. `deal.updated`.
	 *
	 * @return string
	 */
	abstract protected function event_type();

	/**
	 * The trigger's field: the properties it watches.
	 *
	 * @return array
	 */
	public function options() {
		return array( $this->helpers->watched_properties_field( $this->event_type(), $this->get_trigger_meta() ) );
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
	 * A change of a property this trigger watches, of this trigger's object, on the connection in use. The platform
	 * delivers a change of any property one of the site's targets lists, so each trigger checks its own.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;
		if ( ! is_array( $event ) || $this->event_type() !== ( $event['event_type'] ?? null ) || '' === HubSpot_Trigger_Events::record_id( $event ) ) {
			return false;
		}

		$property = $event['property'] ?? null;

		return is_string( $property ) && in_array( $property, HubSpot_Timed_Watch::properties_of( $this->event_type(), $trigger )['names'], true )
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
