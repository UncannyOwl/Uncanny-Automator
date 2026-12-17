<?php
/**
 * Gmail API Caller
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Gmail;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Api_Caller;

/**
 * Class Gmail_Api_Caller
 *
 * What the site owner is told when the platform refuses a send is not decided
 * here: the shared /v3 caller tells it from the answer's error.type
 * (Platform_Failure_Message).
 *
 * @property Gmail_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Gmail
 *
 * @since 8.3.0
 */
class Gmail_Api_Caller extends Api_Caller {

	/**
	 * Send one email: `POST /v3/gmail/send-email`.
	 *
	 * The action's data makes it the action's own write, so the shared caller
	 * sends its Idempotency-Key (every app action's, {@see \Uncanny_Automator\Recipe\App_Action::next_write_key()}).
	 * It never goes to the background: the platform runs a send only in the
	 * request, so that the email's content is never queued.
	 *
	 * @param array $fields      to, cc, bcc, from_name, email_subject, email_body, body_format.
	 * @param array $action_data The action data of the send.
	 *
	 * @return array The answer's `data`: message_id, thread_id, from, sent_at.
	 *
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function send_email( array $fields, array $action_data ) {
		$response = $this->api_request(
			array_merge( array( 'action' => 'send_email' ), $fields ),
			$action_data,
			array( 'async' => false )
		);

		return is_array( $response['data'] ?? null ) ? $response['data'] : array();
	}
}
