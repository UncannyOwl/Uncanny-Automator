<?php
/**
 * A person joins a Slack channel
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Slack_Channel_Joined
 *
 * A person joins the recipe's channel by themselves or is added to it, a
 * public channel or a private one the bot is in (Slack sends nothing from a
 * channel the bot isn't in). The platform delivers it
 * ({@see Slack_Event_Fanout}); this trigger only decides which recipes it
 * belongs to and fills their tokens. An anonymous run: the person's email
 * never binds a WordPress user (R1, R10); it is a token.
 *
 * @since 8.3.0
 *
 * @property Slack_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Slack
 */
class Slack_Channel_Joined extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SLACK_CHANNEL_JOINED', 'SLACK' )
			->trigger_meta( 'SLACKCHANNEL' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_slack_channel_joined', 10, 3 );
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
				esc_html_x( 'A person joins {{a channel:%1$s}}', 'Slack', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A person joins {{a channel}}', 'Slack', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array( $this->helpers->channel_trigger_field() );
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
		return array_merge( Slack_Event_Tokens::define_channel_join_tokens(), $tokens );
	}

	/**
	 * A person joining the recipe's channel.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && 'member_joined_channel' === ( $event['event_type'] ?? null )
			&& $this->helpers->event_in_channel( $trigger, $event )
			&& is_string( $event['user_id'] ?? null ) && '' !== $event['user_id']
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

		return $this->with_field_tokens( $completed_trigger, Slack_Event_Tokens::hydrate_channel_join_tokens( $event, $channel ) + array( 'SLACKCHANNEL' => $channel ) );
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
