<?php
declare(strict_types=1);
namespace Uncanny_Automator\App\Bridge;

use Exception;
use Uncanny_Automator\Automator_Send_Webhook;
use Uncanny_Automator\Webhooks\Response_Validator;

/**
 * Send_Webhook_Bridge over the live `Automator()->send_webhook` facade.
 */
final class Automator_Send_Webhook_Bridge implements Send_Webhook_Bridge {

	/**
	 * The configured payload data type.
	 *
	 * @param array       $data         Flat field map.
	 * @param string|null $request_type The method the request is sent with; asked for when null.
	 * @return string
	 */
	public function get_data_type( array $data, ?string $request_type = null ): string {
		return (string) ( null === $request_type ? Automator()->send_webhook->get_data_type( $data ) : Automator()->send_webhook->get_data_type_for_method( $data, $request_type ) );
	}

	/**
	 * The configured webhook URL.
	 *
	 * @param array $data Flat field map.
	 * @return string
	 */
	public function get_url( array $data ): string {
		return (string) Automator()->send_webhook->get_url( $data, false );
	}

	/**
	 * The outgoing request headers.
	 *
	 * @param array  $data      Flat field map.
	 * @param string $data_type Payload data type.
	 * @param int    $action_id Action post id.
	 * @return array
	 */
	public function get_headers( array $data, string $data_type, int $action_id ): array {
		return (array) Automator()->send_webhook->get_headers( $data, $data_type, $action_id );
	}

	/**
	 * The outgoing payload (preview string when $preview).
	 *
	 * @param array  $data      Flat field map.
	 * @param string $data_type Payload data type.
	 * @param bool   $preview   Whether to build the pretty preview.
	 * @return mixed
	 */
	public function get_fields( array $data, string $data_type, bool $preview = false ) {
		return Automator()->send_webhook->get_fields( $data, false, $data_type, array(), $preview );
	}

	/**
	 * The configured HTTP method.
	 *
	 * @param array $data Flat field map.
	 * @return string
	 */
	public function request_type( array $data ): string {
		return (string) Automator()->send_webhook->request_type( $data );
	}

	/**
	 * Fire the webhook.
	 *
	 * @param string $url          Webhook URL.
	 * @param array  $args         Request args.
	 * @param string $request_type HTTP method.
	 * @return array|\WP_Error
	 */
	public function call_webhook( string $url, array $args, string $request_type ) {
		return Automator_Send_Webhook::call_webhook( $url, $args, $request_type );
	}

	/**
	 * The request as a run sends it, after the remote args and remote headers filters.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $request     Request args (method/body/timeout).
	 * @param array  $headers     The headers built for the request.
	 * @param array  $data        Flat field map.
	 * @param string $action_code The action's code.
	 * @return array
	 */
	public function filter_request( array $request, array $headers, array $data, string $action_code ): array {
		$function = Automator()->get->action_execution_function_from_action_code( $action_code );
		$action   = is_array( $function ) ? ( $function[0] ?? null ) : null;

		$request = apply_filters( 'automator_send_webhook_remote_args', $request, $data, $action );

		if ( ! empty( $headers ) ) {
			$request['headers'] = apply_filters( 'automator_send_webhook_remote_headers', $headers, $data, $action );
		}

		return $request;
	}

	/**
	 * Response-token leafs for the action-tokens side effect, without their values.
	 *
	 * @param array|\WP_Error $response HTTP response.
	 * @return array
	 */
	public function collect_response_tokens( $response ): array {
		if ( is_wp_error( $response ) ) {
			return array();
		}

		$header_leafs   = Automator_Send_Webhook::parse_headers( wp_remote_retrieve_headers( $response ) );
		$response_leafs = Automator_Send_Webhook::get_leafs( json_decode( wp_remote_retrieve_body( $response ), true ) );

		return Automator_Send_Webhook::clean_tokens_before_save( array_merge( (array) $header_leafs, (array) $response_leafs ) );
	}

	/**
	 * Whether the answer is a success as a run judges it: the run's response
	 * validator calls it successful (a 2xx whose body reports no error) and
	 * attaches no notice (a 3xx is completed with one).
	 *
	 * @since 8.0.1
	 *
	 * @param array|\WP_Error $response HTTP response.
	 * @return bool
	 */
	public function is_successful_response( $response ): bool {
		try {
			$validated = Response_Validator::validate_webhook_response( $response );
		} catch ( Exception $e ) {
			return false;
		}

		return is_array( $validated ) && empty( $validated['error_message'] );
	}
}
