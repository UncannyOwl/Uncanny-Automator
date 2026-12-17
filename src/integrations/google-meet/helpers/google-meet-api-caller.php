<?php
/**
 * Google Meet API Caller
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Api_Caller;

/**
 * Class Google_Meet_Api_Caller
 *
 * The calls to `/v3/google-meet` routes. What the site owner is told when the
 * platform refuses one is not decided here: the shared /v3 caller tells it
 * from the answer's error.type (Platform_Failure_Message).
 *
 * @property Google_Meet_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 *
 * @since 8.3.0
 */
class Google_Meet_Api_Caller extends Api_Caller {

	/**
	 * Create a meeting: `POST /v3/google-meet/create-meeting`, which takes no
	 * field and makes a new meeting with the account's default settings.
	 *
	 * The action's data makes it the action's own write, so the shared caller
	 * sends its Idempotency-Key (every app action's, {@see \Uncanny_Automator\Recipe\App_Action::next_write_key()}).
	 *
	 * @param array $action_data The action data of the run.
	 *
	 * @return array The answer's `data`: space_name, meeting_uri, meeting_code.
	 *
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function create_meeting( array $action_data ) {
		$response = $this->api_request( array( 'action' => 'create_meeting' ), $action_data );

		return $this->answer_data( $response );
	}

	/**
	 * End the call running in a meeting: `POST /v3/google-meet/end-meeting`.
	 * Google ends a call only by the meeting's ID, and only in a meeting this
	 * app created. When no call is running, the platform passes Google's
	 * refusal on as Google gives it.
	 *
	 * The action's data makes it the action's own write, so the shared caller
	 * sends its Idempotency-Key (every app action's, {@see \Uncanny_Automator\Recipe\App_Action::next_write_key()}).
	 *
	 * @param string $space_name  The meeting's ID: `spaces/{id}`, or the id alone.
	 * @param array  $action_data The action data of the run.
	 *
	 * @return array The answer's `data`: space_name, as the platform normalized it.
	 *
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function end_meeting( $space_name, array $action_data ) {
		$response = $this->api_request(
			array(
				'action'     => 'end_meeting',
				'space_name' => $space_name,
			),
			$action_data
		);

		return $this->answer_data( $response );
	}

	/**
	 * Read who attended a meeting's latest call: `POST /v3/google-meet/get-attendees`.
	 *
	 * A read: it passes no action data, so it carries no Idempotency-Key and
	 * never goes to the background; the shared caller still logs it against
	 * the running action.
	 *
	 * @param string $meeting A Meeting ID, a meeting code or a meeting link.
	 *
	 * @return array The answer's `data`: space_name, conference_record, started_at, ended_at, attendees, truncated.
	 *
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function get_attendees( $meeting ) {
		$response = $this->api_request(
			array(
				'action'  => 'get_attendees',
				'meeting' => $meeting,
			)
		);

		return $this->answer_data( $response );
	}

	/**
	 * The `data` of a platform answer, or an empty array when it has none.
	 *
	 * @param array $response The platform's answer.
	 *
	 * @return array
	 */
	private function answer_data( array $response ) {
		return is_array( $response['data'] ?? null ) ? $response['data'] : array();
	}
}
