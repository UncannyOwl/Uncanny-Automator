<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A subscriber unsubscribes from an Email Series Campaign of a Drip account.
 * Drip's `subscriber.unsubscribed_from_campaign`, delivered by the platform.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Campaign_Unsubscribed extends App_Trigger {

	use Drip_Event_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'DRIP_CAMPAIGN_UNSUBSCRIBED', 'DRIP' )
			->trigger_meta( 'DRIP_CAMPAIGN' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_drip_subscriber_unsubscribed_from_campaign', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Campaign field, %2$s: the Drip account field */
				esc_html_x( 'A subscriber unsubscribes from {{a campaign:%1$s}} in {{a Drip account:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'DRIP_ACCOUNT:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A subscriber unsubscribes from {{a campaign}} in {{a Drip account}}', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'subscriber.unsubscribed_from_campaign';
	}

	/**
	 * @return array[]
	 */
	protected function own_options() {
		return array( $this->helpers->get_campaign_trigger_config() );
	}

	/**
	 * The campaign picked, by its id; "Any campaign" matches every campaign.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	protected function own_fields_match( $trigger, array $event ) {
		return Drip_Event_Filters::picked( $trigger, 'DRIP_CAMPAIGN', $event['campaign_id'] ?? null );
	}

	/**
	 * The campaign the event names, by its name, or its id when Drip gives no name.
	 *
	 * @param array<string, string> $tokens The event's tokens.
	 *
	 * @return array<string, string>
	 */
	protected function own_field_tokens( array $tokens ) {
		return array( 'DRIP_CAMPAIGN' => '' !== $tokens['CAMPAIGN_NAME'] ? $tokens['CAMPAIGN_NAME'] : $tokens['CAMPAIGN_ID'] );
	}
}
