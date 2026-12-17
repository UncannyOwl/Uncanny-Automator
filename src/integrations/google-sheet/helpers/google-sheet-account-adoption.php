<?php
namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App\Infrastructure\Connections\Adopt_Result;
use Uncanny_Automator\App_Integrations\App_Account_Adoption;

/**
 * The take-over of the site's `/v2` Sheets grant for native triggers; the
 * actions remain on `/v2` ({@see App_Account_Adoption}, whose answer rules
 * every app shares). Sheets sends its stored grant, and asks for a new
 * sign-in only once the platform withdrew the account's binding.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Google_Sheet_Account_Adoption extends App_Account_Adoption {

	/**
	 * @return string
	 */
	protected function slug() {
		return 'google_sheets';
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Google Sheets';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'google_sheets_adoption';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_google_sheets_adoption';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_google_sheets_adoption_status';
	}

	/**
	 * @return string
	 */
	protected function wait_option() {
		return 'automator_google_sheets_adoption_wait';
	}

	/**
	 * @return string
	 */
	protected function sign_in_option() {
		return 'automator_google_sheets_adoption_sign_in';
	}

	/**
	 * @return Google_Sheet_Adoption_Context
	 */
	protected function new_context() {
		return new Google_Sheet_Adoption_Context();
	}

	/**
	 * @return void
	 */
	protected function announce_adopted() {
		do_action( 'automator_google_sheets_adopted' );
	}

	/**
	 * Only a withdrawal: the platform will not bring back the account's
	 * binding for this credential, so waiting never helps.
	 *
	 * @return string[]
	 */
	protected function sign_in_needed() {
		return array( Adopt_Result::OUTCOME_WITHDRAWN );
	}

	/**
	 * @return string
	 */
	protected function sign_in_again() {
		return esc_html_x( 'Sign in to Google Sheets again to use triggers. If this keeps happening, contact support.', 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function disconnect_unfinished() {
		return esc_html_x( 'Google Sheets could not finish disconnecting. Please try again.', 'Google Sheet', 'uncanny-automator' );
	}
}
