<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A subscriber clicks a Drip trigger link (a tracking link). A link clicked
 * in a Drip email is "A subscriber clicks a link in an email from a Drip
 * account".
 * Drip's `subscriber.clicked_trigger_link`, delivered by the platform.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Trigger_Link_Clicked extends App_Trigger {

	use Drip_Event_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'DRIP_TRIGGER_LINK_CLICKED', 'DRIP' )
			->trigger_meta( 'DRIP_LINK' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_drip_subscriber_clicked_trigger_link', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Link field, %2$s: the Drip account field */
				esc_html_x( 'A subscriber clicks {{a trigger link:%1$s}} in {{a Drip account:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'DRIP_ACCOUNT:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A subscriber clicks {{a trigger link}} in {{a Drip account}}', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'subscriber.clicked_trigger_link';
	}

	/**
	 * @return array[]
	 */
	protected function own_options() {
		return array(
			$this->helpers->get_text_trigger_config(
				'DRIP_LINK',
				esc_html_x( 'Link contains', 'Drip', 'uncanny-automator' ),
				esc_html_x( 'Leave empty for any trigger link.', 'Drip', 'uncanny-automator' )
			),
		);
	}

	/**
	 * A link that contains the text, ignoring case; empty matches every link.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	protected function own_fields_match( $trigger, array $event ) {
		return $this->helpers->link_matches( $trigger, $event );
	}

	/**
	 * The trigger link that was clicked.
	 *
	 * @param array<string, string> $tokens The event's tokens.
	 *
	 * @return array<string, string>
	 */
	protected function own_field_tokens( array $tokens ) {
		return array( 'DRIP_LINK' => $tokens['URL'] );
	}
}
