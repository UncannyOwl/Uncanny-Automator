<?php

namespace Uncanny_Automator\Integrations\Ifttt;

use Uncanny_Automator\Recipe\Webhook_Action;

/**
 * Class IFTTT_SENDWEBHOOK
 *
 * IFTTT's send-webhook action. Sending and logging are inherited from Webhook_Action.
 *
 * @package Uncanny_Automator
 */
class IFTTT_SENDWEBHOOK extends Webhook_Action {

	/**
	 * Set up the action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'IFTTT' );
		$this->set_action_code( 'IFTTTSENDWEBHOOK' );
		$this->set_action_meta( 'WEBHOOK' );
		$this->set_author( 'Uncanny Automator' );

		$this->set_support_link(
			Automator()->get_author_support_link(
				$this->get_action_code(),
				'knowledge-base/send-data-to-a-webhook/?utm_source=uncanny-automator&utm_medium=in-plugin&utm_content=ifttt-send-data-to-webhook-help-button'
			)
		);

		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the webhook */
				esc_html_x( 'Send data to IFTTT {{webhook:%1$s}}', 'Ifttt', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Send data to IFTTT {{webhook}}', 'Ifttt', 'uncanny-automator' )
		);

		$this->set_background_processing( true );
	}

	/**
	 * The shared fields, offering two data formats: JSON, the default, and form-encoded.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function options() {
		return $this->webhook_fields( true, 'json', array( 'json', 'x-www-form-urlencoded' ) );
	}
}
