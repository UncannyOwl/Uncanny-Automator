<?php
/**
 * Google Sheets Trigger Intent
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Trigger_Intent_Api;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Runner;
use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;

/**
 * Keeps the platform's list of watched sheets equal to this site's live Google
 * Sheets row triggers while Enable triggers is on, and empty while it is off
 * ({@see Configured_Target_Trigger_Intent}). Only the site's Sheets connection
 * carries the list: the take-over's on a site with the `/v2` grant, else its
 * own ({@see Google_Sheet_Route}). An owner turning the switch on while the
 * take-over still waits gets it tried in the save.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/** @var callable(): string */
	private $account_refusal;

	/** @var callable(): void */
	private $adopt_now;

	/**
	 * @param Trigger_Intent_Runner|null       $runner       Drives the platform's intent.
	 * @param callable|null                    $connection   Returns the Sheets connection (Google_Sheet_Route), or null.
	 * @param callable|null                    $targets      Returns the complete target list.
	 * @param Capability_Discovery|null        $capabilities Whether the platform takes Sheets intent.
	 * @param Platform_Trigger_Intent_Api|null $api          Reads what the platform says about each sheet.
	 * @param callable|null                    $refusal      Returns why triggers cannot use the account (a final answer, or a take-over the platform hasn't opened), '' when nothing rules it out.
	 * @param callable|null                    $adopt_now    Tries a take-over that is still waiting, for an owner turning triggers on.
	 */
	public function __construct( $runner = null, $connection = null, $targets = null, $capabilities = null, $api = null, $refusal = null, $adopt_now = null ) {
		parent::__construct( $runner, $connection, $targets, $capabilities, $api );
		$this->account_refusal = $refusal ?? static function () {
			$adoption = new Google_Sheet_Account_Adoption();
			$refusal  = $adoption->refusal();

			return '' !== $refusal ? $refusal : $adoption->not_open();
		};
		$this->adopt_now       = $adopt_now ?? static function () {
			( new Google_Sheet_Account_Adoption() )->attempt_now();
		};
	}

	/**
	 * @return Google_Sheet_Helpers
	 */
	protected function new_helpers() {
		return new Google_Sheet_Helpers( Google_Sheet_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'google_sheets';
	}

	/**
	 * @return string
	 */
	protected function switch_option() {
		return 'automator_google_sheets_triggers_enabled';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'google_sheets_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_google_sheets_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_google_sheets_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_google_sheets_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_google_sheets_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_google_sheets_capabilities_checked';
	}

	/**
	 * @return string
	 */
	protected function adopted_hook() {
		return 'automator_google_sheets_adopted';
	}

	/**
	 * The site's Sheets connection: the take-over's, or on the shared Google account the site's own.
	 *
	 * @return Connection|null
	 */
	public function default_connection() {
		return ( new Google_Sheet_Route() )->connection();
	}

	/**
	 * The live row triggers' sheets.
	 *
	 * @return array
	 */
	public function collect_targets() {
		return ( new Google_Sheet_Trigger_Targets() )->collect();
	}

	/**
	 * After an update the take-over waits up to a minute of jitter; the owner is here, so it runs now.
	 *
	 * @return void
	 */
	protected function prepare_connection() {
		( $this->adopt_now )();
	}

	/**
	 * A refused account never becomes ready; only an adoption still on its way is worth the wait.
	 *
	 * @return string
	 */
	protected function no_connection_refusal() {
		$refusal = ( $this->account_refusal )();

		return '' !== $refusal ? $refusal : esc_html_x( "Google Sheets triggers aren't available right now. Please try again shortly.", 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * @param string $outcome    The sync's outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new Google_Sheet_Watch_Status() )->sync_refusal( $outcome, $error_type );
	}
}
