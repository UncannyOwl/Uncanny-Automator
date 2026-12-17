<?php
namespace Uncanny_Automator\App_Integrations;

use RuntimeException;

/**
 * The local `/v2` token of an app moving from `/v2` to `/v3`, as the shared
 * gate that deletes it once `/v3` is proven sees it
 * ({@see App_Local_Token_Retirement}), for an app on {@see App_V3_Route_Helpers}
 * and {@see App_V3_Route_Caller}.
 *
 * Its name and route are the helpers'; deleting it removes the route's
 * `local_token_option()` alone, not `delete_credentials()`, which is a
 * disconnect's path and fences the take-over; its live action codes are the
 * app's action codes a live recipe holds. A read goes through the caller,
 * pinned to the path asked for ({@see self::caller()}).
 *
 * | The app supplies   | What it is                                                      |
 * |--------------------|-----------------------------------------------------------------|
 * | `action_codes()`   | the codes of its actions                                        |
 * | `live_resources()` | every resource a live recipe uses, by id, with the name to show |
 * | `read_resource()`  | one resource read on one path, through `caller()->on_route()`   |
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class App_V3_Route_Local_Token implements App_Local_Token {

	/**
	 * The app's helpers: its name and its route.
	 *
	 * @var App_Helpers
	 */
	protected $helpers;

	/**
	 * Sends the reads.
	 *
	 * @var App_V3_Route_Caller|null
	 */
	protected $api;

	/**
	 * @param App_Helpers              $helpers The app's helpers, on App_V3_Route_Helpers.
	 * @param App_V3_Route_Caller|null $api     Sends the reads.
	 */
	public function __construct( App_Helpers $helpers, $api = null ) {

		$this->helpers = $helpers;
		$this->api     = $api;
	}

	/**
	 * The codes of the app's actions.
	 *
	 * @return string[]
	 */
	abstract protected function action_codes(): array;

	/**
	 * @return string
	 */
	public function app_name(): string {

		return (string) $this->helpers->get_name();
	}

	/**
	 * @return App_Platform_Route
	 */
	public function route(): App_Platform_Route {

		return $this->helpers->route()->platform_route();
	}

	/**
	 * Only the token's option. Not delete_credentials(): that is a
	 * disconnect's path, which fences the take-over.
	 *
	 * @return void
	 */
	public function delete_local_token(): void {

		automator_delete_option( $this->helpers->route()->local_token_option() );
	}

	/**
	 * @return string[] Sorted.
	 */
	public function live_action_codes(): array {

		$codes = array();
		foreach ( App_Live_Actions::of( $this->action_codes() ) as $action ) {
			$codes[ $action['code'] ] = $action['code'];
		}
		ksort( $codes, SORT_STRING );

		return array_values( $codes );
	}

	/**
	 * The caller the reads go through.
	 *
	 * @return App_V3_Route_Caller
	 * @throws RuntimeException When there is no caller to read with.
	 */
	protected function caller(): App_V3_Route_Caller {

		if ( ! $this->api instanceof App_V3_Route_Caller ) {
			throw new RuntimeException( sprintf( '%s has no caller to read with.', esc_html( $this->app_name() ) ) );
		}

		return $this->api;
	}
}
