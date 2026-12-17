<?php

namespace Uncanny_Automator\Integrations\Zapier;

use Uncanny_Automator\Recipe\Webhook_Action;

/**
 * Class ZAPIER_SENDWEBHOOK
 *
 * Zapier's send-webhook action. Sending and logging are inherited from Webhook_Action. It runs in the request
 * that runs the recipe, not in the background.
 *
 * @package Uncanny_Automator
 */
class ZAPIER_SENDWEBHOOK extends Webhook_Action {

	/**
	 * Set up the action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'ZAPIER' );
		$this->set_action_code( 'SENDWEBHOOK' );
		$this->set_action_meta( 'WEBHOOK' );
		$this->set_author( 'Uncanny Automator' );

		$this->set_support_link(
			Automator()->get_author_support_link(
				$this->get_action_code(),
				'knowledge-base/send-data-to-a-webhook/?utm_source=uncanny-automator&utm_medium=in-plugin&utm_content=zapier-send-data-to-webhook-help-button'
			)
		);

		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the webhook */
				esc_html_x( 'Send data to Zapier {{webhook:%1$s}}', 'Zapier', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Send data to Zapier {{webhook}}', 'Zapier', 'uncanny-automator' )
		);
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
