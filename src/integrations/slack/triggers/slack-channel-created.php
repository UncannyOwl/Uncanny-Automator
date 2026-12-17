<?php
/**
 * A new channel is created in the Slack workspace
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Slack_Channel_Created
 *
 * A person makes a public channel in the connected workspace, whether the bot
 * is in it or not; a channel Automator's own bot makes never arrives. The
 * platform delivers it ({@see Slack_Event_Fanout}) with who made it, named
 * only while the poster's name and email switch is on. Only the connected
 * workspace is watched, so there is no field. An anonymous run: the creator's
 * email never binds a WordPress user (R1, R10); it is a token.
 *
 * @since 8.3.0
 *
 * @property Slack_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Slack
 */
class Slack_Channel_Created extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SLACK_CHANNEL_CREATED', 'SLACK' )
			->trigger_meta( 'SLACK_NEW_CHANNEL' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_slack_channel_created', 10, 3 );
	}

	/**
	 * Setup the trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();

		$this->set_sentence( esc_html_x( 'A new channel is created', 'Slack', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A new channel is created', 'Slack', 'uncanny-automator' ) );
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
		return array_merge( Slack_Event_Tokens::define_channel_created_tokens(), $tokens );
	}

	/**
	 * A channel created in the connected workspace.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && 'channel_created' === ( $event['event_type'] ?? null )
			&& is_string( $event['channel_id'] ?? null ) && '' !== $event['channel_id']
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
		return $this->with_field_tokens( $completed_trigger, Slack_Event_Tokens::hydrate_channel_created_tokens( $hook_args[0] ?? null ) );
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
