<?php
/**
 * Slack One Login
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Result;
use Uncanny_Automator\App_Integrations\App_One_Login;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * A site holds one Slack login until the plugin offers several (the lead,
 * 2026-12-02). A sign-in to another workspace adds a connection on the
 * platform and leaves the earlier one active, so the platform's Slack sign-in
 * keeps the login that landed and ends every other one with the platform's
 * own Disconnect (`DELETE /app/v1/connections/{id}`), which ends its
 * subscriptions in the same save: there is nothing to withdraw first. Core's
 * App_One_Login, on Slack's own names. Each Disconnect is sent once, at the
 * sign-in (the lead, 2026-12-02: no retries); a workspace still connected
 * after it is named on the settings page with a button that sends it once
 * more ({@see Slack_Settings::handle_disconnect_replaced_slack_workspaces()}).
 * The sign-in stores its row under the same lock as each Disconnect
 * ({@see Slack_Settings::store_v3_oauth_connection()}).
 *
 * @since 8.3.0
 */
final class Slack_One_Login {

	/**
	 * Slack's keeper.
	 *
	 * @return App_One_Login
	 */
	public static function keeper() {
		return new App_One_Login(
			'slack',
			'automator_slack_one_login_keep',
			'automator_slack_one_login_lock',
			static function ( Connection $connection ) {
				$service = automator_disconnect_service();

				return null !== $service
					? $service->disconnect( $connection->connection_id() )
					: Disconnect_Result::retry( 'No disconnect service.' );
			}
		);
	}
}
