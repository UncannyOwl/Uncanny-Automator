<?php

namespace Uncanny_Automator\Integrations\Pabbly_Connect;

use Uncanny_Automator\Recipe\Webhook_Action;

/**
 * Class PABBLYCONNECT_SENDWEBHOOK
 *
 * Pabbly Connect's send-webhook action. Sending and logging are inherited from Webhook_Action.
 *
 * @package Uncanny_Automator
 */
class PABBLYCONNECT_SENDWEBHOOK extends Webhook_Action {

	/**
	 * Set up the action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'PABBLYCONNECT' );
		$this->set_action_code( 'PBCNCTSENDWEBHOOK' );
		$this->set_action_meta( 'PBCNCTWEBHOOK' );
		$this->set_author( 'Uncanny Automator' );

		$this->set_support_link(
			Automator()->get_author_support_link(
				$this->get_action_code(),
				'knowledge-base/send-data-to-a-webhook/?utm_source=uncanny-automator&utm_medium=in-plugin&utm_content=automator-send-data-to-webhook-help-button'
			)
		);

		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the webhook */
				esc_html_x( 'Send data to Pabbly Connect {{webhook:%1$s}}', 'Pabbly Connect', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Send data to Pabbly Connect {{webhook}}', 'Pabbly Connect', 'uncanny-automator' )
		);

		$this->set_background_processing( true );
	}
}
