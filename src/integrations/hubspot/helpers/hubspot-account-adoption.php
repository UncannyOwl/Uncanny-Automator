<?php
namespace Uncanny_Automator\Integrations\HubSpot;

use Throwable;
use Uncanny_Automator\App\Infrastructure\Connections\Adopt_Result;
use Uncanny_Automator\App_Integrations\App_Account_Adoption;

use function Uncanny_Automator\App\Infrastructure\automator_connection_sync;

/**
 * The take-over of an existing HubSpot sign-in: the site hands the platform the
 * reference its `/v2` sign-in left (`credentials: {hubspot_id, vault_signature}`),
 * and the platform reads the portal's shared `/v2` row with it, proves the grant
 * and binds the site to the portal as a `hubspot` connection. An existing
 * customer never signs in again. The reference stays where it is until `/v3` is
 * proven ({@see HubSpot_Local_Token}). The `/v2` `disconnect` is never part of
 * it: it deletes the portal's shared row for every site.
 *
 * The answer rules every app shares ({@see App_Account_Adoption}).
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class HubSpot_Account_Adoption extends App_Account_Adoption {

	/**
	 * @return string
	 */
	protected function slug() {
		return 'hubspot';
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'HubSpot';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'hubspot_adoption';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_hubspot_adoption';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_hubspot_adoption_status';
	}

	/**
	 * @return string
	 */
	protected function wait_option() {
		return 'automator_hubspot_adoption_wait';
	}

	/**
	 * @return string
	 */
	protected function sign_in_option() {
		return 'automator_hubspot_adoption_sign_in';
	}

	/**
	 * @return HubSpot_Adoption_Context
	 */
	protected function new_context() {
		return new HubSpot_Adoption_Context();
	}

	/**
	 * The take-over landed: the connection's row is stored now (connection sync runs here, as the platform's answer
	 * names the connection before the sync stores it), so the site keeps one HubSpot login, the one that landed.
	 *
	 * @return void
	 */
	protected function announce_adopted() {
		$connection_id = $this->confirmed_connection_id();

		try {
			$sync = automator_connection_sync();
			if ( null !== $sync ) {
				// Stores the take-over's row, so the keeper finds it.
				$sync->request();
				$sync->run_owed();
			}
			HubSpot_One_Login::keeper()->keep( $connection_id, static function () {} );
		} catch ( Throwable $error ) {
			// Never the exception text: it can name storage internals. The settings page names any other login left.
			automator_log( 'HubSpot could not settle its logins after the take-over.', 'HubSpot_Account_Adoption', true );
		}

		do_action( 'automator_hubspot_adopted' );
	}

	/**
	 * A withdrawn connection, a grant HubSpot refuses, a retry naming another portal, and a revoked identity: only a
	 * new sign-in gets past them.
	 *
	 * @return string[]
	 */
	protected function sign_in_needed() {
		return array(
			Adopt_Result::OUTCOME_WITHDRAWN,
			Adopt_Result::OUTCOME_INVALID,
			Adopt_Result::OUTCOME_NOT_PERMITTED,
			Adopt_Result::OUTCOME_RECONNECT_REQUIRED,
		);
	}

	/**
	 * @return string
	 */
	protected function sign_in_again() {
		return esc_html_x( 'Connect HubSpot again to use triggers. If this keeps happening, contact support.', 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * A license the platform has not switched on answers 424 for weeks, and the hourly retry goes on.
	 *
	 * @return string
	 */
	protected function still_preparing() {
		return esc_html_x( "HubSpot triggers aren't available right now. Please try again shortly.", 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function disconnect_unfinished() {
		return esc_html_x( 'HubSpot could not finish disconnecting. Please try again.', 'HubSpot', 'uncanny-automator' );
	}
}
