<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Restful\License;

use Uncanny_Automator\App\Plan\Addons\Services\License_Summary_Service;
use Uncanny_Automator\App\Transports\Restful\Utilities\Traits\Rest_Responses;
use Uncanny_Automator\App\Transports\Restful\Utilities\Traits\Restful_Permissions;
use Uncanny_Automator\Community_Support;
use WP_REST_Request;
use WP_REST_Response;

/**
 * License REST registration hub.
 *
 * Static-only. Provides the read-only `GET /uap/v2/license/get-summary`
 * endpoint the AddOns page and the upgrade banners read, and the read-only
 * `GET /uap/v2/license/get-support` endpoint that says where the site gets
 * support. Two inline handlers, no `Routes/` split.
 */
final class License_Rest_Controller {

	use Restful_Permissions;
	use Rest_Responses;

	/**
	 * Namespace for the REST API.
	 *
	 * @var string
	 */
	private const NAMESPACE_ID = AUTOMATOR_REST_API_END_POINT;

	/**
	 * Base route segment for the license surface.
	 *
	 * @var string
	 */
	private const REST_BASE = 'license';

	/**
	 * Register every license REST route. Called once per process from
	 * `Restful_Bootstrap::register_rest_routes()` on `rest_api_init`.
	 *
	 * @return void
	 */
	public static function register_routes(): void {

		// GET /uap/v2/license/get-summary
		register_rest_route(
			self::NAMESPACE_ID,
			'/' . self::REST_BASE . '/get-summary',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_summary' ),
					'permission_callback' => array( self::class, 'permissions_check' ),
				),
			)
		);

		// GET /uap/v2/license/get-support
		register_rest_route(
			self::NAMESPACE_ID,
			'/' . self::REST_BASE . '/get-support',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'get_support' ),
					'permission_callback' => array( self::class, 'permissions_check' ),
				),
			)
		);
	}

	/**
	 * GET handler. Whether the site is sent to the community support forum:
	 * the same answer every PHP screen gets from `Community_Support`, read
	 * from stored license state alone, so it never waits on the platform.
	 *
	 * @since 8.2.0
	 *
	 * @param WP_REST_Request $request Incoming request.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_support( WP_REST_Request $request ): WP_REST_Response {
		return self::success(
			array(
				'support' => array(
					'community_forum' => Community_Support::is_offered(),
				),
			)
		);
	}

	/**
	 * GET handler. Returns the current license summary.
	 *
	 * @param WP_REST_Request $request Incoming request.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_summary( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response(
			License_Summary_Response::body( License_Summary_Service::instance()->get_snapshot() ),
			200
		);
	}
}
