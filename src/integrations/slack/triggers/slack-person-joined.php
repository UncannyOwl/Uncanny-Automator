<?php
/**
 * A new person joins the Slack workspace
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Slack_Person_Joined
 *
 * A person joins the connected workspace; a bot user never arrives. The
 * platform delivers it with the person's name and email whatever the
 * poster's name and email switch says ({@see Slack_Event_Fanout}). Only the
 * connected workspace is watched, so there is no field. An anonymous run: the
 * person's email never binds a WordPress user (R1); it is a token.
 *
 * @since 8.3.0
 *
 * @property Slack_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Slack
 */
class Slack_Person_Joined extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SLACK_PERSON_JOINED', 'SLACK' )
			->trigger_meta( 'SLACK_WORKSPACE' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_slack_person_joined', 10, 3 );
	}

	/**
	 * Setup the trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();

		$this->set_sentence( esc_html_x( 'A new person joins the workspace', 'Slack', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A new person joins the workspace', 'Slack', 'uncanny-automator' ) );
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
		return array_merge( Slack_Event_Tokens::define_person_tokens(), $tokens );
	}

	/**
	 * A new person in the connected workspace.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && is_string( $event['user_id'] ?? null ) && '' !== $event['user_id']
			&& $this->helpers->delivered_on_the_connection_in_use( $hook_args );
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
		return $this->with_field_tokens( $completed_trigger, Slack_Event_Tokens::hydrate_person_tokens( $hook_args[0] ?? null ) );
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once.
	 *
	 * @param array $trigger   The trigger that is completing.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
