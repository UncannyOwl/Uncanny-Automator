<?php
namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Infrastructure\Connections\Adopt_Result;
use Uncanny_Automator\App_Integrations\App_Account_Adoption;

/**
 * The take-over of an existing ClickUp sign-in: the site hands the platform the
 * token its `/v2` sign-in stored (`credentials: {access_token}`), and the
 * platform proves it with ClickUp (the user, and the Workspaces it reaches) and
 * binds the site to that ClickUp user as a `clickup` connection. An existing
 * customer never signs in again, and a new sign-in, which still goes through
 * `/v2`, is taken over at once. The token stays where it is until `/v3` is
 * proven ({@see ClickUp_Local_Token}).
 *
 * The answer rules every app shares ({@see App_Account_Adoption}): a token
 * ClickUp refuses needs a new sign-in; ClickUp unreachable is a wait.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class ClickUp_Account_Adoption extends App_Account_Adoption {

	/**
	 * @return string
	 */
	protected function slug() {
		return 'clickup';
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'ClickUp';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'clickup_adoption';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_clickup_adoption';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_clickup_adoption_status';
	}

	/**
	 * @return string
	 */
	protected function wait_option() {
		return 'automator_clickup_adoption_wait';
	}

	/**
	 * @return string
	 */
	protected function sign_in_option() {
		return 'automator_clickup_adoption_sign_in';
	}

	/**
	 * @return ClickUp_Adoption_Context
	 */
	protected function new_context() {
		return new ClickUp_Adoption_Context();
	}

	/**
	 * @return void
	 */
	protected function announce_adopted() {
		$this->keep_one_login();

		do_action( 'automator_clickup_adopted' );
	}

	/**
	 * One ClickUp login per site: the platform added the take-over's connection beside any other, so the take-over's
	 * is kept and each other login ended once ({@see ClickUp_One_Login}). The adoption's guarded sync stores the
	 * take-over's row under ClickUp's lock, as a sign-in's store does, and only when it is not stored yet. A row the
	 * sync could not store keeps nothing and ends nothing; the settings page names any other login left.
	 *
	 * @return void
	 */
	private function keep_one_login() {
		$connection_id = $this->confirmed_connection_id();
		if ( '' === $connection_id ) {
			return;
		}

		try {
			ClickUp_One_Login::keeper()->keep(
				$connection_id,
				function () {
					$this->sync_adopted_now();
				}
			);
		} catch ( \RuntimeException $error ) {
			// Never the exception text: it can name storage internals.
			automator_log( 'ClickUp could not settle its logins after the take-over.', 'ClickUp_Account_Adoption', true );
		}
	}

	/**
	 * A withdrawn connection, a token ClickUp refuses, a retry naming another ClickUp user, and a revoked identity:
	 * only a new sign-in gets past them.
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
		return esc_html_x( 'Connect ClickUp again to keep it on the Automator platform. If this keeps happening, contact support.', 'ClickUp', 'uncanny-automator' );
	}

	/**
	 * A license the platform has not switched on answers 424 for weeks, and the hourly retry goes on.
	 *
	 * @return string
	 */
	protected function still_preparing() {
		return esc_html_x( "ClickUp isn't ready on the Automator platform yet. Your ClickUp actions keep working. Please try again shortly.", 'ClickUp', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function disconnect_unfinished() {
		return esc_html_x( 'ClickUp could not finish disconnecting. Please try again.', 'ClickUp', 'uncanny-automator' );
	}
}
