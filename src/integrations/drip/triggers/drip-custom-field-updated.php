<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A custom field of a subscriber of a Drip account changes: one event for
 * each field changed.
 * Drip's `subscriber.updated_custom_field`, delivered by the platform.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Custom_Field_Updated extends App_Trigger {

	use Drip_Event_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'DRIP_CUSTOM_FIELD_UPDATED', 'DRIP' )
			->trigger_meta( 'DRIP_FIELD' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_drip_subscriber_updated_custom_field', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Custom field field, %2$s: the Drip account field */
				esc_html_x( '{{A custom field:%1$s}} is updated for a subscriber in {{a Drip account:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'DRIP_ACCOUNT:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( '{{A custom field}} is updated for a subscriber in {{a Drip account}}', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'subscriber.updated_custom_field';
	}

	/**
	 * @return array[]
	 */
	protected function own_options() {
		return array( $this->helpers->get_custom_field_trigger_config() );
	}

	/**
	 * The custom field picked or typed in, exactly (Drip's field identifiers are case-sensitive); "Any field" matches
	 * every field.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	protected function own_fields_match( $trigger, array $event ) {
		return Drip_Event_Filters::picked( $trigger, 'DRIP_FIELD', $event['identifier'] ?? null );
	}

	/**
	 * The custom field that changed.
	 *
	 * @param array<string, string> $tokens The event's tokens.
	 *
	 * @return array<string, string>
	 */
	protected function own_field_tokens( array $tokens ) {
		return array( 'DRIP_FIELD' => $tokens['FIELD'] );
	}
}
