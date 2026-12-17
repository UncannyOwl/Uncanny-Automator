<?php
namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App\Infrastructure\Connections\Adopt_Result;
use Uncanny_Automator\App_Integrations\App_Account_Adoption;

/**
 * The take-over of an existing Calendar sign-in: the site hands the platform
 * the refresh token of its `/v2` Calendar grant, and the platform binds the
 * site to that Google account as a `google_calendar` connection for the
 * triggers, so an existing customer never signs in again. The `/v2` grant
 * stays where it is, for the actions.
 *
 * The answer rules every app shares ({@see App_Account_Adoption}), read by
 * the platform's built contract for Calendar: only the refresh token is sent;
 * 409 CONFLICT, 409 IDENTITY_REVOKED and 422 ask for a new sign-in; and the
 * page says the account is still being prepared once the quick rungs are used
 * up.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Google_Calendar_Account_Adoption extends App_Account_Adoption {

	/**
	 * @return string
	 */
	protected function slug() {
		return 'google_calendar';
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Google Calendar';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'google_calendar_adoption';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_google_calendar_adoption';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_google_calendar_adoption_status';
	}

	/**
	 * @return string
	 */
	protected function wait_option() {
		return 'automator_google_calendar_adoption_wait';
	}

	/**
	 * @return string
	 */
	protected function sign_in_option() {
		return 'automator_google_calendar_adoption_sign_in';
	}

	/**
	 * @return Google_Calendar_Adoption_Context
	 */
	protected function new_context() {
		return new Google_Calendar_Adoption_Context();
	}

	/**
	 * @return void
	 */
	protected function announce_adopted() {
		do_action( 'automator_google_calendar_adopted' );
	}

	/**
	 * A withdrawn connection, a grant Google refuses or that lacks Calendar's
	 * permission, and a revoked identity: only a new sign-in gets past them.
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
		return esc_html_x( 'Sign in to Google Calendar again to use triggers. If this keeps happening, contact support.', 'Google Calendar', 'uncanny-automator' );
	}

	/**
	 * A license the platform has not switched on answers 424 for weeks, and
	 * the hourly retry goes on.
	 *
	 * @return string
	 */
	protected function still_preparing() {
		return esc_html_x( "Google Calendar triggers aren't available right now. Please try again shortly.", 'Google Calendar', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function disconnect_unfinished() {
		return esc_html_x( 'Google Calendar could not finish disconnecting. Please try again.', 'Google Calendar', 'uncanny-automator' );
	}
}
