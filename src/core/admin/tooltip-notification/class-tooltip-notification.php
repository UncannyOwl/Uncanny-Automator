<?php

namespace Uncanny_Automator;

use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Class Automator_Tooltip_Notification
 *
 * Handles the tooltip notification that appears 48 hours after installation if no recipe is created.
 */
class Automator_Tooltip_Notification {
	/**
	 * Automator_Tooltip_Notification constructor.
	 *
	 * Initializes the class and registers the REST route.
	 */
	public function __construct() {
		// Register the REST API route
		add_action( 'rest_api_init', array( $this, 'register_rest_route' ) );

		// Enqueue the tooltip scripts
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Registers the REST API route for the tooltip notification.
	 *
	 * The route is /tooltip-notification/tooltip_id/{tooltip_id}/tooltip_action/{tooltip_action}/
	 *
	 * @return void
	 */
	public function register_rest_route() {
		register_rest_route(
			AUTOMATOR_REST_API_END_POINT,
			'/tooltip-notification/tooltip_id/(?P<tooltip_id>[\w-]+)/tooltip_action/(?P<tooltip_action>[\w-]+)/',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'tooltip_notification_endpoint' ),
				'permission_callback' => function () {
					return is_user_logged_in() && current_user_can( automator_get_capability() );
				},
			)
		);
	}

	/**
	 * Callback function for the REST API endpoint.
	 *
	 * Handles the POST request to update the tooltip visibility based on the tooltip ID and action provided.
	 *
	 * @param WP_REST_Request $request The REST API request object.
	 *
	 * @return WP_REST_Response The REST API response object.
	 */
	public function tooltip_notification_endpoint( WP_REST_Request $request ) {
		// Get the current user ID
		$user_id = get_current_user_id();

		// Check if the user is logged in
		if ( ! $user_id ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'User not logged in.',
				),
				401
			);
		}

		$tooltip_id     = $request->get_param( 'tooltip_id' );
		$tooltip_action = $request->get_param( 'tooltip_action' );

		if ( ! isset( $tooltip_id ) || ! isset( $tooltip_action ) ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'Missing required parameters: tooltip_id or tooltip_action',
				),
				200
			);
		}

		$update_result = self::set_visibility( $user_id, (string) $tooltip_id, time() );

		if ( ! $update_result ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'message' => 'Failed to update tooltip visibility.',
				),
				500
			);
		}

		return new WP_REST_Response(
			array(
				'success'        => true,
				'tooltip_id'     => $tooltip_id,
				'tooltip_action' => $tooltip_action,
			),
			200
		);
	}

	/**
	 * Record a time in the user's tooltip visibility map without losing what else it holds.
	 *
	 * The map is one user meta row. It is changed from what the database holds now ({@see Locked_Option_Change::change_meta()}): a
	 * failed read, or a map that is not an array, changes nothing.
	 *
	 * @param int    $user_id    The user.
	 * @param string $key        The tooltip id, or a marker key.
	 * @param int    $time       Unix time to record.
	 * @param bool   $only_once  Keep the time already recorded for the key instead of replacing it.
	 *
	 * @return bool Whether the map holds a time for the key. False when the map could not be read or kept.
	 */
	public static function set_visibility( $user_id, $key, $time, $only_once = false ) {

		$user_id = absint( $user_id );

		if ( 0 === $user_id ) {
			return false;
		}

		try {
			Locked_Option_Change::change_meta(
				'user',
				$user_id,
				'automator_tooltips_visibility',
				static function ( $map ) use ( $key, $time, $only_once ) {

					if ( null === $map || '' === $map ) {
						$map = array();
					}

					if ( ! is_array( $map ) ) {
						throw new \RuntimeException( 'The tooltip map is not in the expected form, so it was not changed.' );
					}

					if ( $only_once && isset( $map[ $key ] ) ) {
						return $map;
					}

					$map[ $key ] = $time;

					return $map;
				}
			);
		} catch ( \RuntimeException $unchanged ) {
			return false;
		}

		return true;
	}

	/**
	 * Load assets for tooltip notifications. These are loaded on all admin pages.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		if ( apply_filters( 'automator_tooltip_notifications_disable_assets', false ) ) {
			return;
		}

		Utilities::enqueue_asset(
			'uap-tooltip-notification',
			'tooltip-notification',
			array(
				'localize' => array(
					'UncannyAutomatorTooltipNotification' => $this->assets_tooltip_notification_js_object(),
				),
			)
		);
	}

	/**
	 * Get the JavaScript object for the tooltip notification.
	 *
	 * @return array The JavaScript object.
	 */
	private function assets_tooltip_notification_js_object() {
		$data = array(
			'rest' => array(
				'url'   => esc_url_raw( rest_url() . AUTOMATOR_REST_API_END_POINT ),
				'nonce' => \wp_create_nonce( 'wp_rest' ),
			),
		);

		return $data;
	}
}
