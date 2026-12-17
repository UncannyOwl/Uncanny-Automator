<?php
/**
 * HubSpot One Login
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Result;
use Uncanny_Automator\App_Integrations\App_One_Login;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * A site holds one HubSpot login until the plugin offers several. A sign-in or a
 * take-over adds a connection on the platform and leaves the earlier one active,
 * so the login that landed is kept and every other one is ended with the
 * platform's own Disconnect (`DELETE /app/v1/connections/{id}`), which ends its
 * subscriptions in the same save: there is nothing to withdraw first. Core's
 * App_One_Login, on HubSpot's own names. Each Disconnect is sent once, when the
 * login lands (no retries); a login still connected after it is named on the
 * settings page with a button that sends it once more
 * ({@see HubSpot_Settings::handle_disconnect_replaced_hubspot_logins()}).
 *
 * @since 8.3.0
 */
final class HubSpot_One_Login {

	/**
	 * HubSpot's keeper.
	 *
	 * @return App_One_Login
	 */
	public static function keeper() {
		return new App_One_Login(
			'hubspot',
			'automator_hubspot_one_login_keep',
			'automator_hubspot_one_login_lock',
			static function ( Connection $connection ) {
				$service = automator_disconnect_service();

				return null !== $service
					? $service->disconnect( $connection->connection_id() )
					: Disconnect_Result::retry( 'No disconnect service.' );
			}
		);
	}
}
