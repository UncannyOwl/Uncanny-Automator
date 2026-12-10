<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Restful\Template_Library\Routes;

use Uncanny_Automator\App\Recipe_Builder\Recipe\Template_Library\Template_Feed_Service;
use Uncanny_Automator\App\Transports\Restful\Utilities\Streamed_Rest_Response;
use Uncanny_Automator\App\Transports\Restful\Utilities\Traits\Rest_Responses;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * GET /uap/v2/recipe-template/get — the enriched template-library feed, sent a feed page at a time.
 */
final class Get_Templates_Route {

	use Rest_Responses;

	/**
	 * Handle the request: the feed's failure, or a response that sends the templates a feed page at a time
	 * and falls back to the fully built feed when anything else reads or shapes it.
	 *
	 * The response is hooked in to serve itself on `rest_pre_serve_request` at priority 10. A route runs
	 * after `rest_api_init`, where WordPress added rest_send_cors_headers() at that same priority, so the
	 * response lands after it and the CORS headers go out before the body. Priority 10 also keeps it ahead
	 * of the Page Builder's priority-11 server, which reads every response's data and would make this one
	 * fall back to the built feed.
	 *
	 * @since 8.2.0 Returns a Streamed_Rest_Response.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle( WP_REST_Request $request ) {
		$service = Template_Feed_Service::instance();
		$stream  = $service->stream_feed();

		if ( is_wp_error( $stream ) ) {
			return self::feed_failure( $stream );
		}

		$response = new Streamed_Rest_Response(
			'templates',
			$stream->pages(),
			static function () use ( $stream ): array {
				return array( 'categories' => $stream->categories() );
			},
			static function () use ( $service ): WP_REST_Response {
				return self::built( $service );
			}
		);
		$response->add_serve_filter();

		return $response;
	}

	/**
	 * The fully built response: the whole feed, or its failure as WordPress sends it.
	 *
	 * @since 8.2.0
	 *
	 * @param Template_Feed_Service $service The feed service.
	 * @return WP_REST_Response
	 */
	private static function built( Template_Feed_Service $service ): WP_REST_Response {
		$feed = $service->get_feed();

		if ( is_wp_error( $feed ) ) {
			return rest_convert_error_to_response( self::feed_failure( $feed ) );
		}

		return self::success( $feed );
	}

	/**
	 * The feed's error with the route's status for it.
	 *
	 * @since 8.2.0
	 *
	 * @param WP_Error $error The feed's error.
	 * @return WP_Error
	 */
	private static function feed_failure( WP_Error $error ): WP_Error {
		return self::failure( $error->get_error_message(), Route_Error_Status::for_error( $error ), (string) $error->get_error_code() );
	}
}
