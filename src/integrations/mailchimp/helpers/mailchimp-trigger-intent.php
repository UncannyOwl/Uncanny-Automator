<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;

/**
 * Keeps the platform's watched Mailchimp audiences equal to the live triggers
 * while Enable triggers is on (trigger intent version 2, configured targets;
 * the contract's section 3).
 *
 * The switch is the one the hand-pasted webhook always used, so a site whose
 * released triggers already run keeps them on, and its audiences move with no
 * step of the owner's ({@see Mailchimp_Trigger_Move}): the take-over fires
 * `automator_mailchimp_adopted`, which owes a run while the switch is on.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Mailchimp_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/** Enable triggers: the hand-pasted webhook's own switch, `on` or the older `checked`. */
	const SWITCH_OPTION = 'uap_mailchimp_enable_webhook';

	/**
	 * @return Mailchimp_App_Helpers
	 */
	protected function new_helpers() {
		return new Mailchimp_App_Helpers( Mailchimp_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'mailchimp';
	}

	/**
	 * The switch as the hand-pasted webhook reads it, older `checked` included.
	 *
	 * @return bool
	 */
	public function switch_on() {
		return self::is_switch_on();
	}

	/**
	 * The switch as the hand-pasted webhook reads it, without building the intent.
	 *
	 * @return bool
	 */
	public static function is_switch_on() {
		return in_array( automator_get_option( self::SWITCH_OPTION, false ), array( 'on', 'checked', 1, '1', true, 'true' ), true );
	}

	/**
	 * Whether the account of the connection Mailchimp uses was refused, as the route reads it.
	 *
	 * @return bool
	 */
	public function connection_revoked() {
		return $this->helpers()->route()->is_revoked();
	}

	/**
	 * @return string
	 */
	protected function switch_option() {
		return self::SWITCH_OPTION;
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'mailchimp_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_mailchimp_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_mailchimp_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_mailchimp_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_mailchimp_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_mailchimp_capabilities_checked';
	}

	/**
	 * @return string
	 */
	protected function adopted_hook() {
		return 'automator_mailchimp_adopted';
	}

	/**
	 * The connection Mailchimp's actions use: the take-over's while the `/v2` token is kept, else the site's row.
	 *
	 * @return \Uncanny_Automator\App\Infrastructure\Connections\Connection|null
	 */
	public function default_connection() {
		return $this->helpers()->route()->connection();
	}

	/**
	 * @return array[]
	 */
	public function collect_targets() {
		return ( new Mailchimp_Trigger_Targets() )->collect();
	}

	/**
	 * After an update the take-over waits up to a minute of jitter; the owner is here, so it runs now.
	 *
	 * @return void
	 */
	protected function prepare_connection() {
		$adoption = new Mailchimp_Account_Adoption();
		if ( $adoption->adoptable() ) {
			$adoption->attempt_now();
		}
	}

	/**
	 * @return string
	 */
	protected function no_connection_refusal() {
		$adoption = new Mailchimp_Account_Adoption();
		$refusal  = $adoption->refusal();
		if ( '' === $refusal ) {
			$refusal = $adoption->not_open();
		}

		return '' !== $refusal ? $refusal : esc_html_x( "Mailchimp triggers aren't available right now. Please try again shortly.", 'Mailchimp', 'uncanny-automator' );
	}

	/**
	 * @param string $outcome    The outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new Mailchimp_Watch_Status() )->sync_refusal( $outcome, $error_type );
	}

	/**
	 * Every heartbeat while the switch is on: an audience whose `has_site_webhook` was not known is asked again (a
	 * fresh audience list), so "Any audience" settles without a timer of its own; then the intent is verified.
	 *
	 * @return void
	 */
	public function on_heartbeat() {
		if ( ! $this->switch_on() ) {
			return;
		}

		$connection = $this->connection();
		$kept       = null === $connection ? null : Mailchimp_Audiences::kept( $connection->connection_id() );
		if ( null !== $kept && in_array( null, $kept['webhook'], true ) ) {
			try {
				$this->helpers()->read_audiences();
			} catch ( \Throwable $error ) {
				automator_log( 'Mailchimp audiences could not be read again: ' . $error->getMessage(), 'Mailchimp_Trigger_Intent', true );
			}
		}

		parent::on_heartbeat();
	}

	/**
	 * Every run may change what the platform watches: read what moved soon after.
	 *
	 * @return void
	 */
	public function run() {
		$due = $this->owed()->is_due();
		parent::run();
		if ( $due ) {
			( new Mailchimp_Trigger_Move() )->schedule_soon();
		}
	}
}
