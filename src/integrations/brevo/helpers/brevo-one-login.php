<?php
/**
 * Brevo One Login
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Result;
use Uncanny_Automator\App_Integrations\App_One_Login;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * A site holds one Brevo login until the plugin offers several. The platform
 * adds a connection for every new Brevo login of the site and leaves the
 * earlier one active, so the login that lands last is kept and every other one
 * is ended with the platform's own Disconnect (`DELETE /app/v1/connections/{id}`),
 * which ends its Brevo webhook in the same save. Core's App_One_Login, on
 * Brevo's own names. Each Disconnect is sent once, when the login lands; a
 * login still connected after it is named on the settings page with a button
 * that sends it once more
 * ({@see Brevo_Settings::handle_disconnect_replaced_brevo_logins()}).
 *
 * @since 8.3.0
 */
final class Brevo_One_Login {

	/**
	 * Brevo's keeper.
	 *
	 * @return App_One_Login
	 */
	public static function keeper() {
		return new App_One_Login(
			'brevo',
			'automator_brevo_one_login_keep',
			'automator_brevo_one_login_lock',
			static function ( Connection $connection ) {
				$service = automator_disconnect_service();

				return null !== $service
					? $service->disconnect( $connection->connection_id() )
					: Disconnect_Result::retry( 'No disconnect service.' );
			}
		);
	}
}
