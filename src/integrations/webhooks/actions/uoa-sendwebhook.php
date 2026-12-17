<?php

namespace Uncanny_Automator\Integrations\Webhooks;

use Uncanny_Automator\Recipe\Webhook_Action;

/**
 * Class UOA_SENDWEBHOOK
 *
 * The "Send data to a webhook" action. Sending, logging and the response tokens are inherited from Webhook_Action.
 *
 * @package Uncanny_Automator
 */
class UOA_SENDWEBHOOK extends Webhook_Action {

	/**
	 * Set up the action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'WEBHOOKS' );
		$this->set_action_code( 'WPSENDWEBHOOK' );
		$this->set_action_meta( 'WPWEBHOOK' );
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
				esc_html_x( 'Send data to {{a webhook:%1$s}}', 'Webhooks', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Send data to {{a webhook}}', 'Webhooks', 'uncanny-automator' )
		);

		$this->set_background_processing( true );

		add_filter( 'automator_action_WPSENDWEBHOOK_tokens_renderable', array( $this, 'inject_webhooks_response_tokens' ), 99, 3 );
	}
}
