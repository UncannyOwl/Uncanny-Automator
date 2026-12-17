<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * An email a Drip account sent to a subscriber bounces.
 * Drip's `subscriber.bounced`, delivered by the platform.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Email_Bounced extends App_Trigger {

	use Drip_Event_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'DRIP_EMAIL_BOUNCED', 'DRIP' )
			->trigger_meta( 'DRIP_ACCOUNT' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_drip_subscriber_bounced', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Drip account field */
				esc_html_x( 'An email from {{a Drip account:%1$s}} bounces', 'Drip', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'An email from {{a Drip account}} bounces', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'subscriber.bounced';
	}
}
