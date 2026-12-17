<?php
/**
 * Google Drive API Caller
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Api_Caller;

/**
 * Class Google_Drive_Api_Caller
 *
 * Calls `/v3/google-drive/<route>`. What the site owner is told when the
 * platform refuses a call is not decided here: the shared /v3 caller tells it
 * from the answer's error.type (Platform_Failure_Message), the reworded "pick
 * it again" sentences and the settings page's link included.
 *
 * A write passes its action's data, so the shared caller sends its
 * Idempotency-Key and, when the action may go to the background, the
 * background headers. A read passes none.
 *
 * @property Google_Drive_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Api_Caller extends Api_Caller {

	/**
	 * One write of an action: `route` with `body`.
	 *
	 * @param string     $route       The route, e.g. `create_folder` for `create-folder`.
	 * @param array      $body        The route's fields; the connection is added by the shared caller.
	 * @param array|null $action_data The action data of the write.
	 *
	 * @return array The answer's `data`; the 202 envelope (`statusCode`, `job_id`) of a job the platform accepted;
	 *               empty when the answer carries no `data`.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function write( $route, array $body, $action_data ) {
		$response = $this->api_request( array_merge( array( 'action' => $route ), $body ), $action_data );

		return $this->unwrapped( $response );
	}

	/**
	 * One read: `route` with `body`, no Idempotency-Key, never in the background.
	 *
	 * @param string $route The route, e.g. `get_file_metadata`.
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
	 * Upload a file from a signed URL to this site: the upload action's one write.
	 *
	 * Sends the `{body, headers}` bundle from prepare_upload_request() unchanged. Its own Idempotency-Key, derived
	 * from the upload, rides in `$args['headers']` and wins over the shared one.
	 *
	 * @param array      $body        The upload's fields.
	 * @param array      $headers     Idempotency-Key and X-Automator-Source-Token.
	 * @param array|null $action_data The action data of the write.
	 *
	 * @return array The uploaded file's id, path, size, mime_type and shared_url, or the 202 envelope of a job.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function upload_from_url( array $body, array $headers, $action_data ) {
		$response = $this->api_request(
			array_merge( array( 'action' => 'upload_from_url' ), $body ),
			$action_data,
			array( 'headers' => $headers )
		);

		return $this->unwrapped( $response );
	}

	/**
	 * The first page (100) of a file or folder's permissions, for the person
	 * dropdown (price 0).
	 *
	 * @param string $file_id The file or folder: an id or a Google link.
	 *
	 * @return array The permissions.
	 * @throws Action_Error_Exception On a platform refusal.
	 */
	public function list_permissions( $file_id ) {
		$data = $this->read(
			'list_permissions',
			array(
				'file_id'   => $file_id,
				'page_size' => 100,
			)
		);

		return is_array( $data['permissions'] ?? null ) ? $data['permissions'] : array();
	}

	/**
	 * A write's answer: the 202 envelope of an accepted job as it came, else
	 * its `data`.
	 *
	 * @param mixed $response What api_request() returned.
	 *
	 * @return array
	 */
	private function unwrapped( $response ) {
		if ( is_array( $response ) && 202 === (int) ( $response['statusCode'] ?? 0 ) && '' !== (string) ( $response['job_id'] ?? '' ) ) {
			return $response;
		}

		return is_array( $response ) && is_array( $response['data'] ?? null ) ? $response['data'] : array();
	}
}
