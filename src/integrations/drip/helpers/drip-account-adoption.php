<?php
namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App\Infrastructure\Connections\Adopt_Result;
use Uncanny_Automator\App_Integrations\App_Account_Adoption;

/**
 * The take-over of an existing Drip sign-in: the site hands the platform the
 * access token of its `/v2` sign-in and the Drip account it stored, and the
 * platform binds the site to that Drip login as a `drip` connection, with the
 * stored account as its default. An existing customer never signs in again.
 * The `/v2` sign-in stays where it is until `/v3` is proven
 * ({@see Drip_Local_Token}).
 *
 * The answer rules every app shares ({@see App_Account_Adoption}).
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Drip_Account_Adoption extends App_Account_Adoption {

	/**
	 * @return string
	 */
	protected function slug() {
		return 'drip';
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Drip';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'drip_adoption';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_drip_adoption';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_drip_adoption_status';
	}

	/**
	 * @return string
	 */
	protected function wait_option() {
		return 'automator_drip_adoption_wait';
	}

	/**
	 * @return string
	 */
	protected function sign_in_option() {
		return 'automator_drip_adoption_sign_in';
	}

	/**
	 * @return Drip_Adoption_Context
	 */
	protected function new_context() {
		return new Drip_Adoption_Context();
	}

	/**
	 * @return void
	 */
	protected function announce_adopted() {
		$this->keep_one_login();

		do_action( 'automator_drip_adopted' );
	}

	/**
	 * One Drip login per site: the platform added the take-over's connection beside any other, so the take-over's is
	 * kept and each other login ended once ({@see Drip_One_Login}). The connection sync stores the take-over's row
	 * under Drip's lock, as a sign-in's store does. A row the sync could not store keeps nothing and ends nothing:
	 * the take-over itself is unaffected, and no retry is scheduled (the lead, 2026-12-02).
	 *
	 * @return void
	 */
	private function keep_one_login() {
		$connection_id = $this->confirmed_connection_id();
		if ( '' === $connection_id ) {
			return;
		}

		try {
			Drip_One_Login::keeper()->keep(
				$connection_id,
				function () {
					$this->sync_adopted_now();
				}
			);
		} catch ( \RuntimeException $error ) {
			unset( $error );
		}
	}

	/**
	 * A withdrawn connection, a token Drip refuses, a retry naming another
	 * account, and a revoked identity: only a new sign-in gets past them.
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
		return esc_html_x( 'Sign in to Drip again to use triggers. If this keeps happening, contact support.', 'Drip', 'uncanny-automator' );
	}

	/**
	 * A license the platform has not switched on answers 424 for weeks, and
	 * the hourly retry goes on.
	 *
	 * @return string
	 */
	protected function still_preparing() {
		return esc_html_x( "Drip triggers aren't available right now. Please try again shortly.", 'Drip', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function disconnect_unfinished() {
		return esc_html_x( 'Drip could not finish disconnecting. Please try again.', 'Drip', 'uncanny-automator' );
	}
}
