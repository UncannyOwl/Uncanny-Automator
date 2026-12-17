<?php
declare(strict_types=1);
namespace Uncanny_Automator\App\Bridge;

use Uncanny_Automator\Automator_Send_Webhook;

/**
 * Seam over the legacy `Automator()->send_webhook` facade
 * (Automator_Send_Webhook) for node-test providers.
 */
interface Send_Webhook_Bridge {

	/**
	 * The data format of a JSON body the owner writes, which is shown and sent exactly as written.
	 *
	 * @since 8.3.0
	 */
	public const RAW_JSON = Automator_Send_Webhook::RAW_JSON;

	/**
	 * The configured payload data type (json/xml/…).
	 *
	 * @param array       $data         Flat code => value field map.
	 * @param string|null $request_type The method the request is sent with; asked for when null.
	 * @return string
	 */
	public function get_data_type( array $data, ?string $request_type = null ): string;

	/**
	 * The configured webhook URL.
	 *
	 * @param array $data Flat field map.
	 * @return string
	 */
	public function get_url( array $data ): string;

	/**
	 * The outgoing request headers.
	 *
	 * @param array  $data      Flat field map.
	 * @param string $data_type Payload data type.
	 * @param int    $action_id Action post id.
	 * @return array
	 */
	public function get_headers( array $data, string $data_type, int $action_id ): array;

	/**
	 * The outgoing payload — preview string when $preview, else the request body.
	 *
	 * @param array  $data      Flat field map.
	 * @param string $data_type Payload data type.
	 * @param bool   $preview   Whether to build the pretty preview.
	 * @return mixed
	 */
	public function get_fields( array $data, string $data_type, bool $preview = false );

	/**
	 * The configured HTTP method.
	 *
	 * @param array $data Flat field map.
	 * @return string
	 */
	public function request_type( array $data ): string;

	/**
	 * The request as a run sends it: after the `automator_send_webhook_remote_args` filter, with the headers after
	 * the `automator_send_webhook_remote_headers` filter. Both are given the action the code names, as a run gives
	 * them, or null when no action has that code.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $request     wp_remote_* args (method/body/timeout).
	 * @param array  $headers     The headers built for the request.
	 * @param array  $data        Flat code => value field map.
	 * @param string $action_code The action's code.
	 * @return array
	 */
	public function filter_request( array $request, array $headers, array $data, string $action_code ): array;

	/**
	 * Fire the webhook.
	 *
	 * @param string $url          Webhook URL.
	 * @param array  $args         wp_remote_* args (method/body/headers/timeout).
	 * @param string $request_type HTTP method.
	 * @return array|\WP_Error
	 */
	public function call_webhook( string $url, array $args, string $request_type );

	/**
	 * Response-token leafs (headers + body) for the action-tokens side effect, without their values, as a run
	 * saves them.
	 *
	 * @param array|\WP_Error $response HTTP response.
	 * @return array
	 */
	public function collect_response_tokens( $response ): array;

	/**
	 * Whether the answer is a success as a run judges it: a 2xx whose body
	 * reports no error.
	 *
	 * @since 8.0.1
	 *
	 * @param array|\WP_Error $response HTTP response.
	 * @return bool
	 */
	public function is_successful_response( $response ): bool;
}
