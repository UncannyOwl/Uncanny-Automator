<?php
/**
 * A message with a mention or a keyword is posted in a Slack channel
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Slack_Message_Mention_Keyword
 *
 * A message in the recipe's channel that mentions one of the recipe's people
 * (`<@U…>`) or holds one of its keywords, in any letter case: the messages
 * "A message is posted" takes, filtered as the platform's own filter reads
 * them (`SlackTargetPolicy::fires()`). The platform filters by the union of
 * every recipe on the channel, or not at all when that union is more than it
 * takes; this trigger filters each recipe by its own. An anonymous run (R1).
 *
 * @since 8.3.0
 *
 * @property Slack_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Slack
 */
class Slack_Message_Mention_Keyword extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SLACK_MESSAGE_MENTION_KEYWORD', 'SLACK' )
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
				/* translators: 1: the Mentions field, 2: the Keywords field, 3: the Channel field */
				esc_html_x( 'A message with {{a mention:%1$s}} or {{a keyword:%2$s}} is posted in {{a channel:%3$s}}', 'Slack', 'uncanny-automator' ),
				'SLACK_MENTIONS:' . $this->get_trigger_meta(),
				'SLACK_KEYWORDS:' . $this->get_trigger_meta(),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A message with {{a mention}} or {{a keyword}} is posted in {{a channel}}', 'Slack', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->channel_trigger_field(),
			$this->helpers->mentions_field(),
			$this->helpers->keywords_field(),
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
	 * A message in the recipe's channel that mentions one of its people or holds one of its keywords.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return $this->helpers->message_runs( $trigger, $hook_args[0] ?? null, true )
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
