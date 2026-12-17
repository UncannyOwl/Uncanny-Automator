<?php
/**
 * Google Forms Trigger Intent
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;

/**
 * Keeps the platform's list of watched forms equal to this site's live Google
 * Forms response triggers while Enable triggers is on, and empty while it is
 * off, on the site's default Google Forms connection
 * ({@see Configured_Target_Trigger_Intent}). A sign-in, a rebound connection, a
 * site move and each heartbeat owe a run too.
 *
 * @since 8.3.0
 */
final class Google_Forms_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/**
	 * @return Google_Forms_App_Helpers
	 */
	protected function new_helpers() {
		return new Google_Forms_App_Helpers( Google_Forms_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'google_forms';
	}

	/**
	 * @return string
	 */
	protected function switch_option() {
		return 'automator_google_forms_triggers_enabled';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'google_forms_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_google_forms_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_google_forms_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_google_forms_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_google_forms_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_google_forms_capabilities_checked';
	}

	/**
	 * The live response triggers' forms.
	 *
	 * @return array
	 */
	public function collect_targets() {
		return ( new Google_Forms_Trigger_Targets() )->collect();
	}

	/**
	 * @param string $outcome    The sync's outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new Google_Forms_Watch_Status() )->sync_refusal( $outcome, $error_type );
	}

	/**
	 * @return string
	 */
	protected function no_connection_refusal() {
		return esc_html_x( 'Google Forms is not connected. Connect a Google account on this page, then try again.', 'Google Forms', 'uncanny-automator' );
	}
}
