<?php

namespace Uncanny_Automator\Integrations\Webhooks;

use Uncanny_Automator\Recipe\Webhook_Action;

/**
 * Class Send_Raw_Json_Webhook
 *
 * The "Send raw JSON to a webhook" action: the owner writes the JSON body, with tokens, and it is sent as written.
 * Sending, logging, the response tokens and the Send test are inherited from Webhook_Action; the shared builder
 * fills in the body's tokens.
 *
 * @since 8.3.0
 *
 * @package Uncanny_Automator
 */
class Send_Raw_Json_Webhook extends Webhook_Action {

	/**
	 * Set up the action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'WEBHOOKS' );
		$this->set_action_code( 'WPSENDRAWJSON' );
		$this->set_action_meta( 'WPRAWJSONWEBHOOK' );
		$this->set_author( 'Uncanny Automator' );

		$this->set_support_link(
			Automator()->get_author_support_link(
				$this->get_action_code(),
				'knowledge-base/send-data-to-a-webhook/?utm_source=uncanny-automator&utm_medium=in-plugin&utm_content=automator-send-raw-json-to-webhook-help-button'
			)
		);

		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the webhook */
				esc_html_x( 'Send raw JSON to {{a webhook:%1$s}}', 'Webhooks', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Send raw JSON to {{a webhook}}', 'Webhooks', 'uncanny-automator' )
		);

		$this->set_background_processing( true );

		add_filter( 'automator_action_WPSENDRAWJSON_tokens_renderable', array( $this, 'inject_webhooks_response_tokens' ), 99, 3 );
		add_filter( 'automator_skip_cslashing_value', array( $this, 'keep_field_text_as_written' ), 10, 3 );
	}

	/**
	 * The shared URL, method, authorization and headers fields, and the JSON body.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function options() {
		return Automator()->send_webhook->fields->raw_json_fields( $this->get_action_meta() );
	}

	/**
	 * Keep this action's parsed field text as written. The token parser otherwise strips backslashes and runs
	 * shortcodes after filling tokens in, which would change a value before the JSON body escapes it.
	 *
	 * A callback for `automator_skip_cslashing_value`.
	 *
	 * @since 8.3.0
	 *
	 * @param bool   $skip             Whether to keep the text as written; false unless another callback said so.
	 * @param string $field_text       The parsed text.
	 * @param string $action_meta_code The code of the action whose field is parsed.
	 *
	 * @return bool
	 */
	public function keep_field_text_as_written( $skip, $field_text, $action_meta_code ) {
		return $this->get_action_code() === $action_meta_code ? true : $skip;
	}
}
