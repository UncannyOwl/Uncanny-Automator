<?php

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A subscriber is unsubscribed from a list in the connected AWeber account:
 * AWeber's `subscriber.unsubscribed`, delivered by the platform on the same
 * target as the join trigger (Automator-Platform `app/Integrations/AWeber/README.md`,
 * "The trigger"). Leaving twice is two events, so two runs. An anonymous run:
 * the subscriber's email never binds a WordPress user (R1, R10); it is a token.
 * The account is the connection's own, so there is no account field, and an
 * unsubscribe has no "Only confirmed subscribers".
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Aweber_App_Helpers $helpers
 */
class Aweber_Subscriber_Unsubscribed_From_List extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'AWEBER_SUBSCRIBER_UNSUBSCRIBED_FROM_LIST', 'AWEBER' )
			->trigger_meta( 'AWEBER_LIST' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_aweber_subscriber_unsubscribed_from_list', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the List field */
				esc_html_x( 'A subscriber is unsubscribed from {{a list:%1$s}}', 'AWeber', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A subscriber is unsubscribed from {{a list}}', 'AWeber', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_trigger_list_option_config(),
		);
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Aweber_Event_Tokens::define_tokens(), Aweber_Event_Tokens::define_unsubscribe_tokens(), $tokens );
	}

	/**
	 * The event is an unsubscribe, came on the connection in use, and is of the list the trigger names.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event )
			&& 'subscriber.unsubscribed' === ( $event['event_type'] ?? null )
			&& $this->helpers->delivered_on_the_connection_in_use( $hook_args )
			&& $this->helpers->event_in_list( $trigger, $event );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;
		$event = is_array( $event ) ? $event : array();

		return $this->with_field_tokens(
			$completed_trigger,
			array_merge(
				Aweber_Event_Tokens::hydrate_tokens(
					$event,
					$this->helpers->date_time_text( $event['occurred_at'] ?? '' ),
					$this->helpers->date_time_text( $event['subscribed_at'] ?? '' )
				),
				Aweber_Event_Tokens::hydrate_unsubscribe_tokens(
					$event,
					$this->helpers->date_time_text( $event['unsubscribed_at'] ?? '' )
				)
			)
		);
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once, and leaving again is a
	 * new event with its own id.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
