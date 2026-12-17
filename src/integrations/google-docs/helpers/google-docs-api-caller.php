<?php
/**
 * Google Docs API Caller
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Api_Caller;

/**
 * Class Google_Docs_Api_Caller
 *
 * Calls `/v3/google-docs/<route>`. What the site owner is told when the
 * platform refuses a call is not decided here: the shared /v3 caller tells it
 * from the answer's error.type (Platform_Failure_Message), the reworded "pick
 * it again" sentences and the settings page's link included.
 *
 * A write passes its action's data, so the shared caller sends its
 * Idempotency-Key and, when the action may go to the background, the
 * background headers. A read passes none.
 *
 * @property Google_Docs_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Api_Caller extends Api_Caller {

	/**
	 * The outlines read in this request, by document: the tab, named-range and
	 * placeholder dropdowns of one field change all read the same document.
	 *
	 * @var array<string, array>
	 */
	private $outlines = array();

	/**
	 * One write of an action: `route` with `body`.
	 *
	 * @param string     $route       The route, e.g. `create_document` for `create-document`.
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

		return $this->data_of( $response );
	}

	/**
	 * One read: `route` with `body`, no Idempotency-Key, never in the background.
	 *
	 * @param string $route The route, e.g. `get_document_outline`.
	 * @param array  $body  The route's fields.
	 *
	 * @return array The answer's `data`.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function read( $route, array $body ) {
		return $this->data_of( $this->api_request( array_merge( array( 'action' => $route ), $body ) ) );
	}

	/**
	 * A document's tabs (each with its tables and named ranges) and its
	 * template placeholders (price 0), read once per request.
	 *
	 * @param string $document_id The document: an id or a Google link.
	 *
	 * @return array The outline: `document_id`, `title`, `url`, `tabs`, `placeholders`.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function get_document_outline( $document_id ) {
		if ( ! isset( $this->outlines[ $document_id ] ) ) {
			$this->outlines[ $document_id ] = $this->read( 'get_document_outline', array( 'document_id' => $document_id ) );
		}

		return $this->outlines[ $document_id ];
	}

	/**
	 * An answer's `data`, or an empty array when it carries none.
	 *
	 * @param mixed $response What api_request() returned.
	 *
	 * @return array
	 */
	private function data_of( $response ) {
		return is_array( $response ) && is_array( $response['data'] ?? null ) ? $response['data'] : array();
	}
}
