<?php
/**
 * Google Calendar Trigger Intent
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Trigger_Intent_Api;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Runner;
use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;
use function Uncanny_Automator\App\Infrastructure\automator_connection_sync;

/**
 * Keeps the platform's list of watched calendars equal to this site's live
 * Google Calendar triggers while Enable triggers is on, and empty while it is
 * off ({@see Configured_Target_Trigger_Intent}).
 *
 * The list goes on the site's Calendar `/v3` connection: the one the
 * take-over of the site's `/v2` sign-in adopted
 * ({@see Google_Calendar_Account_Adoption}), or else the license-owned account
 * the platform writes from a Calendar sign-in, which connection sync gives the
 * site as a `google_calendar` row. Calendar's actions still sign in and run on
 * `/v2`; a row is used only while that sign-in is on file, so a disconnected
 * Calendar watches nothing. A new sign-in also asks for a connection sync and
 * owes a run that reads the platform first.
 *
 * @since 8.3.0
 */
final class Google_Calendar_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/** @var callable(): void */
	private $sync;

	/** @var Google_Calendar_Account_Adoption|null */
	private $adoption;

	/**
	 * @param Trigger_Intent_Runner|null            $runner       Drives the platform's intent.
	 * @param callable|null                         $connection   Returns the site's Calendar `/v3` connection, or null.
	 * @param callable|null                         $targets      Returns the complete target list.
	 * @param Capability_Discovery|null             $capabilities Whether the platform takes Calendar intent.
	 * @param Platform_Trigger_Intent_Api|null      $api          Reads what the platform says about each calendar.
	 * @param callable|null                         $sync         Asks for a connection sync.
	 * @param Google_Calendar_Account_Adoption|null $adoption     The take-over of the site's `/v2` sign-in.
	 */
	public function __construct( $runner = null, $connection = null, $targets = null, $capabilities = null, $api = null, $sync = null, $adoption = null ) {
		parent::__construct( $runner, $connection, $targets, $capabilities, $api );
		$this->sync     = $sync ?? static function () {
			$sync = automator_connection_sync();
			if ( null !== $sync ) {
				$sync->request();
			}
		};
		$this->adoption = $adoption;
	}

	/**
	 * @return Google_Calendar_Helpers
	 */
	protected function new_helpers() {
		return new Google_Calendar_Helpers( Google_Calendar_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'google_calendar';
	}

	/**
	 * @return string
	 */
	protected function switch_option() {
		return 'automator_google_calendar_triggers_enabled';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'google_calendar_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_google_calendar_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_google_calendar_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_google_calendar_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_google_calendar_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_google_calendar_capabilities_checked';
	}

	/**
	 * @return string
	 */
	protected function adopted_hook() {
		return 'automator_google_calendar_adopted';
	}

	/**
	 * @return Connection|null
	 */
	public function default_connection() {
		return $this->calendar_connection();
	}

	/**
	 * The site's Calendar `/v3` connection, while the Calendar sign-in is on
	 * file: the connection the take-over adopted, or else the default active
	 * `google_calendar` row with an identity and a signature. Once the gate
	 * deleted the sign-in, the connection the actions' calls carry
	 * ({@see Google_Calendar_Route::connection()}). Null otherwise.
	 *
	 * @return Connection|null
	 */
	public function calendar_connection() {
		$route = new Google_Calendar_Route(
			function () {
				return $this->adoption()->connection();
			}
		);
		if ( ! $route->has_local_token() ) {
			return $route->connection();
		}

		$credentials = $this->helpers()->get_credentials();
		if ( ! is_array( $credentials ) || empty( $credentials['access_token'] ) ) {
			return null;
		}

		$adopted = $this->adoption()->connection();
		if ( null !== $adopted ) {
			return $adopted;
		}

		$registry = automator_connection_registry();
		$row      = null === $registry ? null : $registry->get_default( 'google_calendar' );

		return null !== $row && 'google_calendar' === $row->integration() && $row->is_active()
			&& Connection::PLATFORM_VERSION_V3 === $row->platform_version()
			&& ! empty( $row->identity_id() ) && ! empty( $row->connection_signature() ) ? $row : null;
	}

	/**
	 * The live triggers' calendars.
	 *
	 * @return array
	 */
	public function collect_targets() {
		return ( new Google_Calendar_Trigger_Targets() )->collect();
	}

	/**
	 * Without a Calendar `/v3` connection, the take-over of the site's sign-in
	 * is tried in the save.
	 *
	 * @return void
	 */
	protected function prepare_connection() {
		if ( $this->adoption()->adoptable() ) {
			// After an update the take-over waits up to a minute of jitter; the owner is here, so it runs now.
			$this->adoption()->attempt_now();
		}
	}

	/**
	 * Why the triggers have no connection yet, as the owner reads it, having
	 * asked for a connection sync, so one the platform holds is there on the
	 * next try. A site whose sign-in can be taken over is never asked to sign
	 * in again unless the platform's answer means only that can help; a
	 * take-over on its way (the platform's 424 hold, a registration settling)
	 * is being prepared. A sign-in that can't be taken over (the take-over is
	 * off, or the grant has no refresh token) is told triggers aren't
	 * available: signing in again would change nothing.
	 *
	 * @return string
	 */
	protected function no_connection_refusal() {
		( $this->sync )();

		$refusal = $this->adoption()->refusal();
		if ( '' === $refusal ) {
			$refusal = $this->adoption()->not_open();
		}

		return '' !== $refusal ? $refusal : esc_html_x( "Google Calendar triggers aren't available right now. Please try again shortly.", 'Google Calendar', 'uncanny-automator' );
	}

	/**
	 * @param string $outcome    The sync's outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new Google_Calendar_Watch_Status() )->sync_refusal( $outcome, $error_type );
	}

	/**
	 * A Calendar sign-in completed. Connection sync is asked for at once, so
	 * the `/v3` row the platform writes from the sign-in is there when the
	 * settings page loads, and the intent is brought to the switch, on or off,
	 * reading the platform first: a connection the platform brought back can
	 * still hold the targets it had, under a new generation.
	 *
	 * @return void
	 */
	public function on_connected() {
		( $this->sync )();
		$this->request_verify();
	}

	/**
	 * The take-over, as the constructor was given it or built on first use.
	 *
	 * @return Google_Calendar_Account_Adoption
	 */
	private function adoption() {
		if ( null === $this->adoption ) {
			$this->adoption = new Google_Calendar_Account_Adoption();
		}

		return $this->adoption;
	}
}
