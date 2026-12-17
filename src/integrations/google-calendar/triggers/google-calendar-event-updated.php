<?php
/**
 * An event is updated in a Google Calendar calendar
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Google_Calendar_Event_Updated
 *
 * A real change is saved in an event on the recipe's calendar, or a cancelled
 * event is restored. A guest's reply alone never runs it: the platform sends
 * that only as a reply (the lead, G34). The platform delivers the event
 * (Google_Calendar_Event_Fanout); this trigger only decides which recipes it
 * belongs to and fills their tokens. An anonymous run: the event names no
 * WordPress user.
 *
 * @since 8.3.0
 *
 * @property Google_Calendar_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Calendar
 */
class Google_Calendar_Event_Updated extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_CALENDAR_EVENT_UPDATED', 'GOOGLE_CALENDAR' )
			->trigger_meta( 'CALENDAR' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_calendar_event_updated', 10, 3 );
	}

	/**
	 * Setup the trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Calendar field */
				esc_html_x( 'An event is updated in {{a calendar:%1$s}}', 'Google Calendar', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'An event is updated in {{a calendar}}', 'Google Calendar', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array( $this->helpers->calendar_trigger_field() );
	}

	/**
	 * Define tokens.
	 *
	 * @param array $trigger Trigger data.
	 * @param array $tokens  Existing tokens.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Google_Calendar_Event_Tokens::define_event_tokens(), Google_Calendar_Event_Tokens::define_changed_tokens(), Google_Calendar_Event_Tokens::define_changed_dates_tokens(), $tokens );
	}

	/**
	 * An event on the recipe's calendar, delivered on the connection the
	 * triggers watch.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return $this->helpers->event_in_calendar( $trigger, $hook_args[0] ?? null )
			&& $this->helpers->delivered_on_trigger_connection( $hook_args[2] ?? null );
	}

	/**
	 * Hydrate tokens.
	 *
	 * @param array $completed_trigger Completed trigger data.
	 * @param array $hook_args         ( $event, $event_id, $connection_id ).
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return $this->with_field_tokens(
			$completed_trigger,
			array_merge(
				Google_Calendar_Event_Tokens::hydrate_event_tokens( $event, $this->helpers ),
				Google_Calendar_Event_Tokens::hydrate_changed_tokens( $event ),
				Google_Calendar_Event_Tokens::hydrate_changed_dates_tokens( $event, $this->helpers )
			)
		);
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is
	 * charged once.
	 *
	 * @param array $trigger   The trigger that is completing.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return $this->helpers->event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
