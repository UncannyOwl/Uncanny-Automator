<?php

namespace Uncanny_Automator\Integrations\Konnectz_It;

use Uncanny_Automator\Recipe\Webhook_Action;

/**
 * Class KONNECTZ_IT_SENDWEBHOOK
 *
 * KonnectzIT's send-webhook action. Sending and logging are inherited from Webhook_Action.
 *
 * @package Uncanny_Automator
 */
class KONNECTZ_IT_SENDWEBHOOK extends Webhook_Action {

	/**
	 * Set up the action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'KONNECTZ_IT' );
		$this->set_action_code( 'KONNECTZ_IT_SENDWEBHOOK' );
		$this->set_action_meta( 'KONNECTZ_IT_SENDWEBHOOK_META' );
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
				esc_html_x( 'Send data to KonnectzIT {{webhook:%1$s}}', 'Konnectz It', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Send data to KonnectzIT {{webhook}}', 'Konnectz It', 'uncanny-automator' )
		);

		$this->set_background_processing( true );
	}
}
