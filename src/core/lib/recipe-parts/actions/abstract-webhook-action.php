<?php

namespace Uncanny_Automator\Recipe;

use Uncanny_Automator\App\Infrastructure\Api_Log\Api_Log_Compressor;
use Uncanny_Automator\App\Recipe_Builder\Node_Tests\Providers\Send_Webhook_Tests_Provider;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Automator_Send_Webhook;
use Uncanny_Automator\Webhooks\Response_Validator;

/**
 * Base for the "Send data to a webhook" actions.
 *
 * Offers the shared send-webhook fields, sends the request, writes it to the API log, and saves and
 * hydrates the response tokens. An integration's action extends it and sets its codes and sentences.
 *
 * @since 8.3.0
 *
 * @package Uncanny_Automator\Recipe
 */
abstract class Webhook_Action extends Action {

	use Log_Properties;

	/**
	 * The answered request `automator_webhook_action_completed` announces once the row is complete:
	 * `body`, `response`, `user_id` and `args`. Null when the run has nothing to announce.
	 *
	 * @var array<string, mixed>|null
	 */
	private $answered = null;

	/**
	 * The shared send-webhook fields, with every data format.
	 *
	 * An action that limits its fields overrides this and passes its limits to webhook_fields().
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function options() {
		return $this->webhook_fields();
	}

	/**
	 * Every send-webhook action offers the builder's Send test.
	 *
	 * @since 8.3.0
	 *
	 * @return string|null
	 */
	public function node_test_provider(): ?string {
		return Send_Webhook_Tests_Provider::class;
	}

	/**
	 * The shared send-webhook fields for this action, within the limits it states.
	 *
	 * @param bool        $data_format_required False leaves the data format field out.
	 * @param string|null $default_data_format  The data format selected by default; null is form-encoded.
	 * @param string[]    $allowed_data_formats The data formats offered; empty offers every format.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function webhook_fields( $data_format_required = true, $default_data_format = null, $allowed_data_formats = array() ) {

		$action_meta = $this->get_action_meta();
		$group       = Automator()->send_webhook->fields->options_group( $action_meta, $data_format_required, $default_data_format, $allowed_data_formats );

		return $group[ $action_meta ];
	}

	/**
	 * Offer the response of an earlier answer as action tokens: the status code always, and the saved
	 * response keys with the raw body once an answer was saved.
	 *
	 * A callback for `automator_action_{code}_tokens_renderable`.
	 *
	 * @param mixed[]  $tokens    The tokens offered so far.
	 * @param int|null $action_id Action ID.
	 * @param int|null $recipe_id Recipe ID.
	 *
	 * @return mixed[]
	 */
	public function inject_webhooks_response_tokens( $tokens = array(), $action_id = null, $recipe_id = null ) {

		$tokens[] = array(
			'tokenId'   => 'WEBHOOK_RESPONSE_CODE',
			'tokenName' => esc_html_x( 'Response - Status code', 'webhook', 'uncanny-automator' ),
			'tokenType' => 'int',
		);

		$saved = get_post_meta( $action_id, 'webhook_response_tokens', true );

		if ( empty( $saved ) ) {
			return $tokens;
		}

		$action_code = get_post_meta( $action_id, 'code', true );
		$new_tokens  = array();

		// The saved value decodes to null when it is not JSON.
		foreach ( (array) json_decode( $saved, true ) as $saved_token ) {
			$new_tokens[] = array(
				'tokenId'     => strtoupper( $saved_token['key'] ),
				'tokenParent' => $action_code,
				'tokenName'   => sprintf( '%s - %s', esc_html__( 'Response', 'uncanny-automator' ), $saved_token['key'] ),
				'tokenType'   => $saved_token['type'],
			);
		}

		$new_tokens[] = array(
			'tokenId'     => 'WEBHOOK_RESPONSE_BODY',
			'tokenParent' => $action_code,
			'tokenName'   => esc_html_x( 'Response - Body (raw)', 'Webhook', 'uncanny-automator' ),
			'tokenType'   => 'text',
		);

		return array_merge( $new_tokens, $tokens );
	}

	/**
	 * Send the webhook.
	 *
	 * @param int     $user_id     The run's user.
	 * @param mixed[] $action_data The action.
	 * @param int     $recipe_id   Recipe ID.
	 * @param mixed[] $args        The trigger's args.
	 * @param mixed[] $parsed      The action's parsed meta.
	 *
	 * @return bool|null True when the answer is successful; null, with a notice, when it is a redirect.
	 *
	 * @throws Action_Error_Exception When nothing can be sent, or the answer is an error.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( true === AUTOMATOR_DISABLE_APP_INTEGRATION_REQUESTS ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'Webhooks have been disabled in wp-config.php.', 'Webhook', 'uncanny-automator' ) );
		}

		$start_time = microtime( true );

		$legacy       = isset( $action_data['meta']['WEBHOOKURL'] );
		$parsing_args = array(
			'recipe_id' => $recipe_id,
			'user_id'   => $user_id,
			'args'      => $args,
		);

		$data = $action_data['meta'];
		// The method is asked for once, and the format follows it.
		$request_type = Automator()->send_webhook->request_type( $data );
		$data_type    = Automator()->send_webhook->get_data_type_for_method( $data, $request_type );
		$webhook_url  = Automator()->send_webhook->get_url( $data, $legacy, $parsing_args );
		// Headers before the body: a form-data body is delimited by the boundary its Content-Type header names.
		$headers = Automator()->send_webhook->get_headers( $data, $data_type, $action_data['ID'], $parsing_args );

		try {
			$fields = Automator()->send_webhook->get_fields( $data, $legacy, $data_type, $parsing_args );
		} catch ( \Exception $e ) {
			// A body the helper refuses (a bad XML wrapper) fails the action with the helper's reason; nothing is sent.
			throw Action_Error_Exception::validation_failed( esc_html( $e->getMessage() ) );
		} catch ( \Error $e ) {
			// A body PHP refuses (an XML element with no name) fails the action too, with PHP's reason.
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: the reason PHP gives. */
					esc_html_x( 'The request body could not be built: %s', 'Webhook', 'uncanny-automator' ),
					esc_html( $e->getMessage() )
				)
			);
		}

		if ( empty( $webhook_url ) ) {
			throw Action_Error_Exception::validation_failed( esc_html__( 'Webhook URL is empty.', 'uncanny-automator' ) );
		}

		$request = apply_filters(
			'automator_send_webhook_remote_args',
			array(
				'method'  => $request_type,
				'body'    => $fields,
				'timeout' => '30',
			),
			$data,
			$this
		);

		if ( ! empty( $headers ) ) {
			$request['headers'] = apply_filters( 'automator_send_webhook_remote_headers', $headers, $data, $this );
		}

		$response = null;

		try {
			$response = Automator_Send_Webhook::call_webhook( $webhook_url, $request, $request_type );

			$response_headers = wp_remote_retrieve_headers( $response );

			$this->set_log_properties(
				array(
					'type'       => 'code',
					'label'      => esc_html_x( 'Response headers', 'Send webhook action response headers property', 'uncanny-automator' ),
					'value'      => wp_json_encode( $response_headers instanceof \WpOrg\Requests\Utility\CaseInsensitiveDictionary ? $response_headers->getAll() : array() ),
					'attributes' => array(
						'code_language' => 'json',
					),
				),
				array(
					'type'       => 'code',
					'label'      => esc_html_x( 'Response body', 'Send webhook action log response body property', 'uncanny-automator' ),
					'value'      => wp_remote_retrieve_body( $response ),
					'attributes' => array(
						'code_language' => 'json',
					),
				)
			);

			$response_tokens = array_merge(
				Automator_Send_Webhook::parse_headers( $response_headers ),
				Automator_Send_Webhook::get_leafs( json_decode( wp_remote_retrieve_body( $response ), true ), true )
			);

			$this->hydrate_tokens( Automator_Send_Webhook::before_hydrate_tokens( $response_tokens, $response ) );

			$validated = Response_Validator::validate_webhook_response( $response );
		} catch ( \Exception $e ) {
			$this->log_request( $request, $webhook_url, $response, $action_data, $start_time );

			throw Action_Error_Exception::from_http_status( esc_html( $e->getMessage() ), absint( $e->getCode() ) );
		}

		$this->log_request( $request, $webhook_url, $response, $action_data, $start_time );

		$this->answered = array(
			'body'     => wp_remote_retrieve_body( $response ),
			'response' => $response,
			'user_id'  => $user_id,
			'args'     => array(
				'action_data'     => $action_data,
				'recipe_id'       => $recipe_id,
				'webhook_url'     => $webhook_url,
				'sent_to_webhook' => $request,
				'request_type'    => $request_type,
			),
		);

		if ( ! empty( $validated['error_message'] ) ) {
			// A redirect completes the action with a notice, not an error.
			$this->set_complete_with_notice( true );
			$this->add_log_error( $validated['error_message'] );

			return null;
		}

		// Only a successful answer offers its response tokens to later actions.
		$this->save_response_tokens( $action_data['ID'], $response_tokens, $response );

		return true;
	}

	/**
	 * Complete the row, then announce the answered request: `automator_webhook_action_completed` fires
	 * after completion, so a listener finds the action's status as the run leaves it.
	 *
	 * @param mixed $result What process_action() returned.
	 *
	 * @return void
	 */
	protected function complete_from_result( $result ) {

		$answered       = $this->answered;
		$this->answered = null;

		parent::complete_from_result( $result );

		if ( null === $answered ) {
			return;
		}

		/**
		 * Fires after a webhook action completed on a successful answer, or completed with a notice
		 * on a redirect. It does not fire when the action fails.
		 *
		 * @since 4.5
		 *
		 * @param string         $body     The response body.
		 * @param array          $response The response.
		 * @param int            $user_id  The run's user.
		 * @param mixed[]        $args     `action_data`, `recipe_id`, `webhook_url`, `sent_to_webhook` (the request) and `request_type`.
		 * @param Webhook_Action $action   The action.
		 */
		do_action( 'automator_webhook_action_completed', $answered['body'], $answered['response'], $answered['user_id'], $answered['args'], $this );
	}

	/**
	 * Save a successful answer's response tokens, without their values, as the tokens the action offers.
	 *
	 * Tokens are saved once, unless `automator_outgoing_webhook_live_response_tokens` asks for every
	 * answer's. A saved list that is empty or is not JSON counts as unsaved, so the next successful
	 * answer fills it. A saved list that holds tokens is kept, whichever answer it came from.
	 *
	 * @param int     $action_id Action ID.
	 * @param mixed[] $tokens    The answer's header and body tokens.
	 * @param array   $response  The answer.
	 *
	 * @return void
	 */
	private function save_response_tokens( $action_id, $tokens, $response ) {

		$saved = get_post_meta( $action_id, 'webhook_response_tokens', true );
		$saved = is_string( $saved ) ? json_decode( $saved, true ) : $saved;

		if ( ! empty( $saved ) && true !== apply_filters( 'automator_outgoing_webhook_live_response_tokens', false, $response ) ) {
			return;
		}

		// Slashed, because update_post_meta() unslashes: a key with an accent or a quote keeps its JSON escapes.
		update_post_meta( $action_id, 'webhook_response_tokens', wp_slash( wp_json_encode( Automator_Send_Webhook::clean_tokens_before_save( $tokens ) ) ) );
	}

	/**
	 * Write the request to the API log, which Resend replays.
	 *
	 * @param mixed[]              $request     The request as sent.
	 * @param string               $webhook_url The URL it was sent to.
	 * @param array|\WP_Error|null $response    The answer; null when the request failed before one arrived.
	 * @param mixed[]              $action_data The action.
	 * @param float                $start_time  When the action started, from microtime( true ).
	 *
	 * @return void
	 */
	private function log_request( $request, $webhook_url, $response, $action_data, $start_time ) {

		$response_code = wp_remote_retrieve_response_code( $response );

		Automator()->db->api->add(
			array(
				'type'          => 'action',
				'recipe_log_id' => $action_data['recipe_log_id'] ?? null,
				'item_log_id'   => $action_data['action_log_id'] ?? null,
				'endpoint'      => 'internal:webhook',
				'params'        => Api_Log_Compressor::encode( $request ),
				'request'       => Api_Log_Compressor::encode( array( 'http_url' => $webhook_url ) ),
				'response'      => Api_Log_Compressor::encode( array( 'code' => $response_code ) ),
				'balance'       => null,
				'price'         => null,
				'status'        => $response_code,
				'time_spent'    => ( microtime( true ) - $start_time ) * 1000,
			)
		);
	}
}
