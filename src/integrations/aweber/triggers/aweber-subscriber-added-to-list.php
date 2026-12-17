<?php

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A subscriber is added to a list in the connected AWeber account: AWeber's
 * `subscriber.subscribed` (confirmed, or added to a single opt-in list) or,
 * when the trigger also takes unconfirmed subscribers, `subscriber.added`,
 * delivered by the platform (Automator-Platform `app/Integrations/AWeber/README.md`,
 * "The trigger"). Automator's own "Add a subscriber to a list" runs it too.
 * An anonymous run: the subscriber's email never binds a WordPress user (R1);
 * it is a token. The account is the connection's own, so there is no account
 * field.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Aweber_App_Helpers $helpers
 */
class Aweber_Subscriber_Added_To_List extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'AWEBER_SUBSCRIBER_ADDED_TO_LIST', 'AWEBER' )
			->trigger_meta( 'AWEBER_LIST' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_aweber_subscriber_added_to_list', 10, 3 );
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
				esc_html_x( 'A subscriber is added to {{a list:%1$s}}', 'AWeber', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A subscriber is added to {{a list}}', 'AWeber', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_trigger_list_option_config(),
			array(
				'option_code'   => 'AWEBER_CONFIRMED_ONLY',
				'input_type'    => 'checkbox',
				'label'         => esc_html_x( 'Only confirmed subscribers', 'AWeber', 'uncanny-automator' ),
				'description'   => esc_html_x( 'Turn off to also run for subscribers who have not confirmed yet.', 'AWeber', 'uncanny-automator' ),
				'required'      => false,
				'default_value' => true,
			),
		);
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Aweber_Event_Tokens::define_tokens(), $tokens );
	}

	/**
	 * The event came on the connection in use, is the event the trigger's "Only confirmed subscribers" waits for,
	 * and is of the list the trigger names.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event )
			&& Aweber_App_Helpers::event_for( Aweber_App_Helpers::confirmed_only( $trigger ) ) === ( $event['event_type'] ?? null )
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
			Aweber_Event_Tokens::hydrate_tokens(
				$event,
				$this->helpers->date_time_text( $event['occurred_at'] ?? '' ),
				$this->helpers->date_time_text( $event['subscribed_at'] ?? '' )
			)
		);
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once.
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
