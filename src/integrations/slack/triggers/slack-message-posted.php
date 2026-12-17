<?php
/**
 * A message is posted in a Slack channel
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Slack_Message_Posted
 *
 * A message in the recipe's channel: a person's message, a thread reply, a
 * reply also sent to the channel, a file shared or a `/me` message; another
 * app's or a bot's only when the recipe includes bots (as Zapier asks it).
 * Never Automator's own posts, edits, deletions or join notices: the platform
 * never sends them. The platform delivers the message
 * ({@see Slack_Event_Fanout}); this trigger only decides which recipes it
 * belongs to and fills their tokens. An anonymous run: the message names no
 * WordPress user, and its poster's email never binds one (R1).
 *
 * @since 8.3.0
 *
 * @property Slack_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Slack
 */
class Slack_Message_Posted extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SLACK_MESSAGE_POSTED', 'SLACK' )
			->trigger_meta( 'SLACKCHANNEL' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_slack_message_posted', 10, 3 );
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
				/* translators: %1$s: the Channel field */
				esc_html_x( 'A message is posted in {{a channel:%1$s}}', 'Slack', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A message is posted in {{a channel}}', 'Slack', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->channel_trigger_field(),
			$this->helpers->bot_messages_field(),
		);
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
		return array_merge( Slack_Event_Tokens::define_message_tokens(), $tokens );
	}

	/**
	 * A message in the recipe's channel, a bot's only when the recipe includes bots.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return $this->helpers->message_runs( $trigger, $hook_args[0] ?? null, false )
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
		$event   = $hook_args[0] ?? null;
		$channel = $this->helpers->channel_name( $event['channel_id'] ?? '', $completed_trigger );

		return $this->with_field_tokens( $completed_trigger, Slack_Event_Tokens::hydrate_message_tokens( $event, $channel ) + array( 'SLACKCHANNEL' => $channel ) );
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
