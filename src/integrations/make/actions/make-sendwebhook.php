<?php

namespace Uncanny_Automator\Integrations\Make;

use Uncanny_Automator\Recipe\Webhook_Action;

/**
 * Class MAKE_SENDWEBHOOK
 *
 * Make's send-webhook action. Sending and logging are inherited from Webhook_Action.
 *
 * @package Uncanny_Automator
 */
class MAKE_SENDWEBHOOK extends Webhook_Action {

	/**
	 * Set up the action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'MAKE' );
		$this->set_action_code( 'MAKESENDWEBHOOK' );
		$this->set_action_meta( 'MAKEWEBHOOK' );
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
				esc_html_x( 'Send data to Make {{webhook:%1$s}}', 'Make', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Send data to Make {{webhook}}', 'Make', 'uncanny-automator' )
		);

		$this->set_background_processing( true );
	}
}
