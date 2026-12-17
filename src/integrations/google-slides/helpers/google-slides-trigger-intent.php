<?php
/**
 * Google Slides Trigger Intent
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App_Integrations\Google_File_Trigger_Intent;

/**
 * Keeps the platform's list of watched Google Slides presentations and folders equal to the live Google Slides file triggers while Enable
 * triggers is on ({@see Google_File_Trigger_Intent}), on the site's default Google Slides connection.
 *
 * @since 8.3.0
 */
final class Google_Slides_Trigger_Intent extends Google_File_Trigger_Intent {

	/**
	 * @return Google_Slides_App_Helpers
	 */
	protected function new_helpers() {
		return new Google_Slides_App_Helpers( Google_Slides_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'google_slides_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_google_slides_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_google_slides_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_google_slides_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_google_slides_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_google_slides_capabilities_checked';
	}
}
