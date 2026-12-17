<?php
/**
 * Google Meet Trigger Intent
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure_Message;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Runner;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Sync_Result;
use Uncanny_Automator\App_Integrations\App_Trigger_Intent;

/**
 * Keeps the platform's Meet subscriptions for this site's Google Meet
 * connection equal to the events its live Meet triggers wait for, while
 * Enable triggers is on, and off while it is off or no live recipe uses a
 * Meet trigger ({@see App_Trigger_Intent}).
 *
 * The platform watches every meeting the connected Google account owns. A
 * site registers no target: it subscribes to each event it wants in Meet's one
 * scope, `meetings` / `owned` (Google_Meet_Subscribed_Events), through the
 * trigger intent route's subscription tuples, and each recipe then runs only
 * for its own meeting. An event is published to the site only when its
 * subscription was written before the event occurred.
 *
 * @since 8.3.0
 */
final class Google_Meet_Trigger_Intent extends App_Trigger_Intent {

	/** @var callable(): array */
	private $subscriptions;

	/**
	 * @param Trigger_Intent_Runner|null $runner        Drives the platform's intent.
	 * @param callable|null              $connection    Returns the site's active Google Meet connection, or null.
	 * @param callable|null              $subscriptions Returns the complete tuple set the live recipes need.
	 * @param Capability_Discovery|null  $capabilities  Whether the platform takes Meet intent.
	 */
	public function __construct( $runner = null, $connection = null, $subscriptions = null, $capabilities = null ) {
		parent::__construct( $runner, $connection, $capabilities );
		$this->subscriptions = $subscriptions ?? static function () {
			return ( new Google_Meet_Subscribed_Events() )->collect();
		};
	}

	/**
	 * @return Google_Meet_App_Helpers
	 */
	protected function new_helpers() {
		return new Google_Meet_App_Helpers( Google_Meet_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'google_meet';
	}

	/**
	 * @return string
	 */
	protected function switch_option() {
		return 'automator_google_meet_triggers_enabled';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'google_meet_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_google_meet_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_google_meet_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_google_meet_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_google_meet_capabilities_checked';
	}

	/**
	 * Turning Meet's triggers on sends the set without reading the platform
	 * first, as Meet did before the trigger intent was shared.
	 *
	 * @return bool
	 */
	protected function verify_on_turn_on() {
		return false;
	}

	/**
	 * The live triggers' events while on, on while the set holds one and off
	 * while it is empty.
	 *
	 * @param Connection $connection The connection.
	 * @param bool       $enabled    Whether the triggers are on.
	 * @param bool       $verify     Read the platform's state first.
	 *
	 * @return Trigger_Intent_Sync_Result
	 */
	protected function send( Connection $connection, $enabled, $verify ) {
		$subscriptions = $enabled ? ( $this->subscriptions )() : array();

		return $this->runner()->sync_subscriptions( $connection, array() !== $subscriptions, $subscriptions, $verify );
	}

	/**
	 * A local site's refusal reads as the sentence its triggers switch already
	 * shows ({@see Platform_Failure_Message::local_site()}).
	 *
	 * @param string $outcome    The sync's outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		switch ( $outcome ) {
			case Trigger_Intent_Sync_Result::OUTCOME_UNAVAILABLE:
				return esc_html_x( "Google Meet triggers aren't available right now. Please try again shortly.", 'Google Meet', 'uncanny-automator' );
			case Trigger_Intent_Sync_Result::OUTCOME_REFUSED:
				return esc_html_x( "Google Meet triggers couldn't be turned on for this account. Sign in with Google again, then try again.", 'Google Meet', 'uncanny-automator' );
			case Trigger_Intent_Sync_Result::OUTCOME_LOCAL_SITE:
				return Platform_Failure_Message::local_site()->text();
			case Trigger_Intent_Sync_Result::OUTCOME_UNBOUND:
			case Trigger_Intent_Sync_Result::OUTCOME_INVALID:
				return esc_html_x( "Google Meet triggers couldn't be turned on. Please try again shortly.", 'Google Meet', 'uncanny-automator' );
		}

		return '';
	}

	/**
	 * @return string
	 */
	protected function no_connection_refusal() {
		return esc_html_x( 'Google Meet is not connected. Sign in with Google, then try again.', 'Google Meet', 'uncanny-automator' );
	}
}
