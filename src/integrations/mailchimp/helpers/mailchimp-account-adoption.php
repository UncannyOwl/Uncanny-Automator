<?php
namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App\Infrastructure\Connections\Adopt_Result;
use Uncanny_Automator\App_Integrations\App_Account_Adoption;

/**
 * The take-over of a Mailchimp sign-in: the site hands the platform the access
 * token and data centre of its `/v2` sign-in, and the platform binds the site to
 * that Mailchimp account as a `mailchimp` connection. An existing customer never
 * signs in again, and a new sign-in, which stays on `/v2`, is taken over at once
 * ({@see Mailchimp_Settings::authorize_account()}). The `/v2` sign-in stays.
 *
 * The answer rules every app shares ({@see App_Account_Adoption}).
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Mailchimp_Account_Adoption extends App_Account_Adoption {

	/**
	 * @return string
	 */
	protected function slug() {
		return 'mailchimp';
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Mailchimp';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'mailchimp_adoption';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_mailchimp_adoption';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_mailchimp_adoption_status';
	}

	/**
	 * @return string
	 */
	protected function wait_option() {
		return 'automator_mailchimp_adoption_wait';
	}

	/**
	 * @return string
	 */
	protected function sign_in_option() {
		return 'automator_mailchimp_adoption_sign_in';
	}

	/**
	 * @return Mailchimp_Adoption_Context
	 */
	protected function new_context() {
		return new Mailchimp_Adoption_Context();
	}

	/**
	 * @return void
	 */
	protected function announce_adopted() {
		$this->keep_one_login();

		do_action( 'automator_mailchimp_adopted' );
	}

	/**
	 * One Mailchimp login per site: the platform added the take-over's connection beside any other, so the
	 * take-over's is kept and each other login ended once ({@see Mailchimp_One_Login}). A row the sync could not store
	 * keeps nothing and ends nothing.
	 *
	 * @return void
	 */
	private function keep_one_login() {
		$connection_id = $this->confirmed_connection_id();
		if ( '' === $connection_id ) {
			return;
		}

		try {
			Mailchimp_One_Login::keeper()->keep(
				$connection_id,
				function () {
					$this->sync_adopted_now();
				}
			);
		} catch ( \RuntimeException $error ) {
			// Never the exception text: it can name storage internals.
			automator_log( 'Mailchimp could not settle its logins after the take-over.', 'Mailchimp_Account_Adoption', true );
		}
	}

	/**
	 * A withdrawn connection, a token Mailchimp refuses (422), a broken stored token (400) and a revoked identity:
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
		return esc_html_x( 'Mailchimp could not confirm this saved connection. Connect Mailchimp again.', 'Mailchimp', 'uncanny-automator' );
	}

	/**
	 * Mailchimp unreachable (424 `vendor_unavailable`), or a platform that has not opened the take-over yet: the
	 * actions keep working on the saved sign-in, and the take-over is tried again later.
	 *
	 * @return string
	 */
	protected function still_preparing() {
		return esc_html_x( "Mailchimp isn't ready on the Automator platform yet. Your Mailchimp actions keep working. Please try again shortly.", 'Mailchimp', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function disconnect_unfinished() {
		return esc_html_x( 'Mailchimp could not finish disconnecting. Please try again.', 'Mailchimp', 'uncanny-automator' );
	}
}
