<?php
/**
 * A participant joins a Google Meet meeting
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Google_Meet_Participant_Joined
 *
 * A participant session starts in a meeting's call. Joining again, or from a
 * second device, is a new session and fires again. The platform delivers the
 * event (Google_Meet_Event_Fanout); every recipe that holds this trigger
 * runs for it, whichever meeting of the account it is in, and this trigger
 * fills their tokens. An anonymous run (the lead, 2026-11-18): the
 * participant is in the tokens, and the recipe's user selector does any
 * matching.
 *
 * @since 8.3.0
 *
 * @property Google_Meet_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 */
class Google_Meet_Participant_Joined extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_MEET_PARTICIPANT_JOINED', 'GOOGLE_MEET' )
			->trigger_meta( 'MEETING' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_meet_participant_joined', 10, 3 );
	}

	/**
	 * Setup the trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();

		$this->set_sentence( esc_html_x( 'A participant joins a meeting', 'Google Meet', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A participant joins a meeting', 'Google Meet', 'uncanny-automator' ) );
	}

	/**
	 * Define tokens: the participant, then the meeting and its call.
	 *
	 * @param array $trigger Trigger data.
	 * @param array $tokens  Existing tokens.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Google_Meet_Event_Tokens::define_participant_tokens(), Google_Meet_Event_Tokens::define_meeting_tokens(), $tokens );
	}

	/**
	 * A participant in any meeting the account owns, delivered on the
	 * connection the triggers watch.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return is_array( $hook_args[0] ?? null )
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

		return $this->with_field_tokens( $completed_trigger, array_merge( Google_Meet_Event_Tokens::hydrate_participant_tokens( $event, $this->helpers ), Google_Meet_Event_Tokens::hydrate_meeting_tokens( $event, $this->helpers ) ) );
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
