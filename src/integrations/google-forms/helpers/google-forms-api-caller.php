<?php
/**
 * Google Forms API Caller
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Api_Caller;

/**
 * Class Google_Forms_Api_Caller
 *
 * Calls `/v3/google-forms/<route>`. What the site owner is told when the
 * platform refuses a call is not decided here: the shared /v3 caller tells it
 * from the answer's error.type (Platform_Failure_Message), the "pick it again"
 * sentences and the settings page's link included.
 *
 * A write passes its action's data, so the shared caller sends its
 * Idempotency-Key and, when the action may go to the background, the
 * background headers. A read passes none.
 *
 * @property Google_Forms_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Api_Caller extends Api_Caller {

	/**
	 * One write of an action: `route` with `body`.
	 *
	 * @param string     $route       The route, e.g. `create_form` for `create-form`.
	 * @param array      $body        The route's fields; the connection is added by the shared caller.
	 * @param array|null $action_data The action data of the write.
	 *
	 * @return array The answer's `data`; the 202 envelope (`statusCode`, `job_id`) of a job the platform accepted;
	 *               empty when the answer carries no `data`.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function write( $route, array $body, $action_data ) {
		$response = $this->api_request( array_merge( array( 'action' => $route ), $body ), $action_data );

		if ( is_array( $response ) && 202 === (int) ( $response['statusCode'] ?? 0 ) && '' !== (string) ( $response['job_id'] ?? '' ) ) {
			return $response;
		}

		return is_array( $response ) && is_array( $response['data'] ?? null ) ? $response['data'] : array();
	}

	/**
	 * A form as `get-form` answers it (price 0): its questions fill the question
	 * dropdown. No Idempotency-Key, never in the background.
	 *
	 * @param string $form_id The form: an id or its edit link.
	 *
	 * @return array The form.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function get_form( $form_id ) {
		$response = $this->api_request(
			array(
				'action'  => 'get_form',
				'form_id' => $form_id,
			)
		);

		return is_array( $response['data'] ?? null ) ? $response['data'] : array();
	}
}
