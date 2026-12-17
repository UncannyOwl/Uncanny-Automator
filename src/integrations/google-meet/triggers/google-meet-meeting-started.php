<?php
/**
 * A Google Meet meeting starts
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Google_Meet_Meeting_Started
 *
 * A call starts in a meeting: the first person opened its link. The platform
 * delivers the event (Google_Meet_Event_Fanout); every recipe that holds
 * this trigger runs for it, whichever meeting of the account it is in, and
 * this trigger fills their tokens. An anonymous run: the event names no
 * WordPress user.
 *
 * @since 8.3.0
 *
 * @property Google_Meet_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 */
class Google_Meet_Meeting_Started extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_MEET_MEETING_STARTED', 'GOOGLE_MEET' )
			->trigger_meta( 'MEETING' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_meet_meeting_started', 10, 3 );
	}

	/**
	 * Setup the trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();

		$this->set_sentence( esc_html_x( 'A meeting starts', 'Google Meet', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A meeting starts', 'Google Meet', 'uncanny-automator' ) );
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
		return array_merge( Google_Meet_Event_Tokens::define_meeting_tokens(), $tokens );
	}

	/**
	 * A call that started in any meeting the account owns, delivered on the
	 * connection the triggers watch. An event without its call is no call that
	 * started.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event )
			&& is_string( $event['conference_record'] ?? null )
			&& '' !== $event['conference_record']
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
		return $this->with_field_tokens( $completed_trigger, Google_Meet_Event_Tokens::hydrate_meeting_tokens( $hook_args[0] ?? null, $this->helpers ) );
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
