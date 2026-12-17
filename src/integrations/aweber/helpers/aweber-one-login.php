<?php
/**
 * AWeber One Login
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Result;
use Uncanny_Automator\App_Integrations\App_One_Login;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * A site holds one AWeber login until the plugin offers several (the lead,
 * 2026-12-02). A platform sign-in to another AWeber login adds a connection on
 * the platform and leaves the earlier one active, so the sign-in keeps the
 * login that landed and ends every other one with the platform's own
 * Disconnect (`DELETE /app/v1/connections/{id}`), which ends its subscriptions
 * in the same save. Core's App_One_Login, on AWeber's own names. Each
 * Disconnect is sent once, when the login lands (no retries); a login still
 * connected after it is named on the settings page with a button that sends
 * it once more ({@see Aweber_Settings::handle_disconnect_replaced_aweber_logins()}).
 *
 * @since 8.3.0
 */
final class Aweber_One_Login {

	/**
	 * AWeber's keeper.
	 *
	 * @return App_One_Login
	 */
	public static function keeper() {
		return new App_One_Login(
			'aweber',
			'automator_aweber_one_login_keep',
			'automator_aweber_one_login_lock',
			static function ( Connection $connection ) {
				$service = automator_disconnect_service();

				return null !== $service
					? $service->disconnect( $connection->connection_id() )
					: Disconnect_Result::retry( 'No disconnect service.' );
			}
		);
	}
}
