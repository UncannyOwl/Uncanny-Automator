<?php
namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Result;
use Uncanny_Automator\App_Integrations\App_One_Login;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * Drip_One_Login
 *
 * A site holds one Drip login until the plugin offers several (the lead, 2026-12-02). The platform adds a connection
 * for every new Drip login, by a sign-in or a take-over, and leaves the earlier one active, so the login that lands
 * last is kept and every other Drip login the platform still holds for the site is ended. Core's App_One_Login, on
 * Drip's own names, ends each as Disconnect ends one: Drip's own route (`DELETE /v3/drip/connection`), the one that
 * ends the platform's hooks at Drip and the login's triggers with it; a login that is no longer active
 * there falls back to the generic route ({@see \Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Service::disconnect_through()}).
 *
 * Each Disconnect is sent once, at the login, under Drip's own lock (the lead, 2026-12-02: no retries, no cron). A
 * login still connected after it is named on the settings page with a button that sends it once more
 * ({@see Drip_Settings::handle_disconnect_replaced_drip_logins()}). A sign-in stores its row under the same lock
 * ({@see Drip_Settings::store_v3_oauth_connection()}); a take-over has the connection sync store its row there
 * ({@see Drip_Account_Adoption::announce_adopted()}).
 *
 * @package Uncanny_Automator\Integrations\Drip
 *
 * @since 8.3.0
 */
final class Drip_One_Login {

	/**
	 * Drip's keeper.
	 *
	 * @return App_One_Login
	 */
	public static function keeper() {
		return new App_One_Login(
			'drip',
			'automator_drip_one_login_keep',
			'automator_drip_one_login_lock',
			static function ( Connection $connection ) {
				$service = automator_disconnect_service();

				return null !== $service
					? $service->disconnect_through( $connection->connection_id(), Drip_Api_Caller::V3_ENDPOINT . '/connection' )
					: Disconnect_Result::retry( 'No disconnect service.' );
			}
		);
	}
}
