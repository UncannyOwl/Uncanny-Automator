<?php
/**
 * ClickUp One Login
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Result;
use Uncanny_Automator\App_Integrations\App_One_Login;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * A site holds one ClickUp login until the plugin offers several. A take-over
 * adds a connection on the platform and leaves the earlier one active, so the
 * login that landed last is kept and every other one is ended with the
 * platform's own Disconnect (`DELETE /app/v1/connections/{id}`). Core's
 * App_One_Login, on ClickUp's own names. Each Disconnect is sent once, when the
 * login lands (no retries); a login still connected after it is named on the
 * settings page with a button that sends it once more
 * ({@see ClickUp_Settings::handle_disconnect_replaced_clickup_logins()}).
 *
 * @since 8.3.0
 */
final class ClickUp_One_Login {

	/**
	 * ClickUp's keeper.
	 *
	 * @return App_One_Login
	 */
	public static function keeper() {
		return new App_One_Login(
			'clickup',
			'automator_clickup_one_login_keep',
			'automator_clickup_one_login_lock',
			static function ( Connection $connection ) {
				$service = automator_disconnect_service();

				return null !== $service
					? $service->disconnect( $connection->connection_id() )
					: Disconnect_Result::retry( 'No disconnect service.' );
			}
		);
	}
}
