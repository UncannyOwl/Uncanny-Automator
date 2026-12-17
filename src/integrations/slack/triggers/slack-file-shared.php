<?php
/**
 * A file is shared in a Slack channel
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Slack_File_Shared
 *
 * A message in the recipe's channel that shares at least one file, a person's
 * own or in a thread; another app's or a bot's never (there is no field for
 * it). Slack has no event of its own for it that the sign-in's permissions
 * reach: the platform delivers the message with its files
 * ({@see Slack_Event_Fanout}), and this trigger only decides which recipes it
 * belongs to and fills their tokens (the message's, with `FILE_NAMES` and
 * `FILE_IDS`). An anonymous run: the message names no WordPress user, and its
 * poster's email never binds one (R1, R10).
 *
 * @since 8.3.0
 *
 * @property Slack_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Slack
 */
class Slack_File_Shared extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SLACK_FILE_SHARED', 'SLACK' )
			->trigger_meta( 'SLACKCHANNEL' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_slack_file_shared', 10, 3 );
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
				esc_html_x( 'A file is shared in {{a channel:%1$s}}', 'Slack', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A file is shared in {{a channel}}', 'Slack', 'uncanny-automator' ) );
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
		return array_merge( Slack_Event_Tokens::define_message_tokens(), $tokens );
	}

	/**
	 * A message with files in the recipe's channel, from a person.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && 'message' === ( $event['event_type'] ?? null )
			&& array() !== array_filter( is_array( $event['files'] ?? null ) ? $event['files'] : array(), 'is_array' )
			&& $this->helpers->message_runs( $trigger, $event, false )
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
