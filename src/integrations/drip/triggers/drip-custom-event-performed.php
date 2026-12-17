<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A custom event is recorded for a subscriber of a Drip account, by anyone:
 * Automator's own "Record an event for a subscriber" runs it too.
 * Drip's `subscriber.performed_custom_event`, delivered by the platform.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Custom_Event_Performed extends App_Trigger {

	use Drip_Event_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'DRIP_CUSTOM_EVENT_PERFORMED', 'DRIP' )
			->trigger_meta( 'DRIP_EVENT' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_drip_subscriber_performed_custom_event', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Event name field, %2$s: the Drip account field */
				esc_html_x( 'A subscriber performs {{a custom event:%1$s}} in {{a Drip account:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'DRIP_ACCOUNT:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A subscriber performs {{a custom event}} in {{a Drip account}}', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'subscriber.performed_custom_event';
	}

	/**
	 * @return array[]
	 */
	protected function own_options() {
		return array(
			$this->helpers->get_text_trigger_config(
				'DRIP_EVENT',
				esc_html_x( 'Event name', 'Drip', 'uncanny-automator' ),
				esc_html_x( 'Leave empty for any custom event. Automator\'s own "Record an event for a subscriber" runs this trigger too.', 'Drip', 'uncanny-automator' )
			),
		);
	}

	/**
	 * The custom event named, ignoring case; empty matches every custom event.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	protected function own_fields_match( $trigger, array $event ) {
		return Drip_Event_Filters::named( $trigger, 'DRIP_EVENT', $event['action'] ?? null );
	}

	/**
	 * The custom event that was performed.
	 *
	 * @param array<string, string> $tokens The event's tokens.
	 *
	 * @return array<string, string>
	 */
	protected function own_field_tokens( array $tokens ) {
		return array( 'DRIP_EVENT' => $tokens['EVENT_NAME'] );
	}
}
