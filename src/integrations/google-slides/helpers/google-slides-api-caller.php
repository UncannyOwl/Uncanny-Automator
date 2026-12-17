<?php
/**
 * Google Slides API Caller
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Api_Caller;

/**
 * Class Google_Slides_Api_Caller
 *
 * Calls `/v3/google-slides/<route>`. What the site owner is told when the
 * platform refuses a call is not decided here: the shared /v3 caller tells it
 * from the answer's error.type (Platform_Failure_Message), the reworded "pick
 * it again" sentences and the settings page's link included.
 *
 * A write passes its action's data, so the shared caller sends its
 * Idempotency-Key and, when the action may go to the background, the
 * background headers. A read passes none.
 *
 * @property Google_Slides_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Api_Caller extends Api_Caller {

	/**
	 * One write of an action: `route` with `body`.
	 *
	 * @param string     $route       The route, e.g. `create_from_template` for `create-from-template`.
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
	 * One read: `route` with `body`, no Idempotency-Key, never in the background
	 * (price 0 for the three reads that fill fields).
	 *
	 * @param string $route The route, e.g. `get_presentation`.
	 * @param array  $body  The route's fields.
	 *
	 * @return array The answer's `data`.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function read( $route, array $body ) {
		$response = $this->api_request( array_merge( array( 'action' => $route ), $body ) );

		return is_array( $response['data'] ?? null ) ? $response['data'] : array();
	}

	/**
	 * A presentation's slides, in order.
	 *
	 * @param string $presentation_id The presentation: an id or a Google link.
	 *
	 * @return array The slides as `get-presentation` answers them.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function slides( $presentation_id ) {
		$data = $this->read( 'get_presentation', array( 'presentation_id' => $presentation_id ) );

		return is_array( $data['slides'] ?? null ) ? $data['slides'] : array();
	}

	/**
	 * A presentation's layouts.
	 *
	 * @param string $presentation_id The presentation: an id or a Google link.
	 *
	 * @return array The layouts as `list-layouts` answers them.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function layouts( $presentation_id ) {
		$data = $this->read( 'list_layouts', array( 'presentation_id' => $presentation_id ) );

		return is_array( $data['layouts'] ?? null ) ? $data['layouts'] : array();
	}

	/**
	 * The `{{tags}}` a presentation holds.
	 *
	 * @param string $presentation_id The presentation: an id or a Google link.
	 *
	 * @return array The placeholders as `list-placeholders` answers them.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function placeholders( $presentation_id ) {
		$data = $this->read( 'list_placeholders', array( 'presentation_id' => $presentation_id ) );

		return is_array( $data['placeholders'] ?? null ) ? $data['placeholders'] : array();
	}
}
