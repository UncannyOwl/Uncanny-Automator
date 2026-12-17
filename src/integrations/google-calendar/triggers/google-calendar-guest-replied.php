<?php
/**
 * A guest replies to an event in a Google Calendar calendar
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Google_Calendar_Guest_Replied
 *
 * A guest of an event on the recipe's calendar accepts, declines or answers
 * maybe, or changes that answer: one run for each guest whose reply changed.
 * The guest's email is a token and never binds a WordPress user (the lead,
 * G35). The platform delivers the event (Google_Calendar_Event_Fanout); this
 * trigger only decides which recipes it belongs to and fills their tokens.
 *
 * @since 8.3.0
 *
 * @property Google_Calendar_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Calendar
 */
class Google_Calendar_Guest_Replied extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_CALENDAR_GUEST_REPLIED', 'GOOGLE_CALENDAR' )
			->trigger_meta( 'CALENDAR' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_calendar_guest_replied', 10, 3 );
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
				esc_html_x( 'A guest replies to an event in {{a calendar:%1$s}}', 'Google Calendar', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A guest replies to an event in {{a calendar}}', 'Google Calendar', 'uncanny-automator' ) );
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
		return array_merge( Google_Calendar_Event_Tokens::define_event_tokens(), Google_Calendar_Event_Tokens::define_guest_tokens(), $tokens );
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

		return $this->with_field_tokens( $completed_trigger, array_merge( Google_Calendar_Event_Tokens::hydrate_event_tokens( $event, $this->helpers ), Google_Calendar_Event_Tokens::hydrate_guest_tokens( $event ) ) );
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
