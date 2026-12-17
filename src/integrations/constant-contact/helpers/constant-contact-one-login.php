<?php
namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Result;
use Uncanny_Automator\App_Integrations\App_One_Login;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * A site holds one Constant Contact login until the plugin offers several. The
 * platform adds a connection for every take-over and leaves an earlier one active,
 * so the login that lands last is kept and every other one is ended as Disconnect
 * ends one: Constant Contact's own route (`DELETE /v3/constant-contact/connection`),
 * which ends the login's triggers with it. Core's App_One_Login, on Constant
 * Contact's own names. Each Disconnect is sent once, when the login lands; a login
 * still connected after it is named on the settings page with a button that sends
 * it once more ({@see Constant_Contact_Settings::handle_disconnect_replaced_constant_contact_logins()}).
 *
 * @since 8.3.0
 */
final class Constant_Contact_One_Login {

	/**
	 * Constant Contact's keeper.
	 *
	 * @return App_One_Login
	 */
	public static function keeper() {
		return new App_One_Login(
			'constant-contact',
			'automator_constant_contact_one_login_keep',
			'automator_constant_contact_one_login_lock',
			static function ( Connection $connection ) {
				$service = automator_disconnect_service();

				return null !== $service
					? $service->disconnect_through( $connection->connection_id(), Constant_Contact_Api_Caller::V3_ENDPOINT . '/connection' )
					: Disconnect_Result::retry( 'No disconnect service.' );
			}
		);
	}
}
