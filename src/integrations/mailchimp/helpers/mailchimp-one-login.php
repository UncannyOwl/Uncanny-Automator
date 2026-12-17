<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Result;
use Uncanny_Automator\App_Integrations\App_One_Login;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * One Mailchimp login per site ({@see App_One_Login}): the take-over of a new
 * sign-in keeps its connection and sends each other Mailchimp connection the
 * platform holds for the site one Disconnect.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Mailchimp_One_Login {

	/**
	 * @return App_One_Login
	 */
	public static function keeper() {
		return new App_One_Login(
			'mailchimp',
			'automator_mailchimp_one_login_keep',
			'automator_mailchimp_one_login_lock',
			static function ( Connection $connection ) {
				$service = automator_disconnect_service();

				return null !== $service
					? $service->disconnect_through( $connection->connection_id(), Mailchimp_Api_Caller::V3_ENDPOINT . '/connection' )
					: Disconnect_Result::retry( 'No disconnect service.' );
			}
		);
	}
}
