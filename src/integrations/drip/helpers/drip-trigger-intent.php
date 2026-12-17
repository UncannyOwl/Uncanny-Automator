<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;
use function Uncanny_Automator\App\Infrastructure\automator_connection_sync;

/**
 * Keeps the platform's list of watched Drip accounts equal to the live
 * triggers while Enable triggers is on (trigger intent version 2, configured
 * targets; Automator-Platform `b4bd63d38`, `app/Integrations/Drip/Triggers/README.md`).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Drip_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/**
	 * Asks connection sync to run.
	 *
	 * @var callable
	 */
	private $sync;

	/**
	 * The take-over of the `/v2` sign-in.
	 *
	 * @var Drip_Account_Adoption|null
	 */
	private $adoption;

	/**
	 * @param mixed                      $runner       The trigger intent runner.
	 * @param mixed                      $connection   The connection; the route's by default.
	 * @param callable|null              $targets      The targets; the live triggers' by default.
	 * @param mixed                      $capabilities The capability discovery.
	 * @param mixed                      $api          The platform trigger intent API.
	 * @param callable|null              $sync         Asks connection sync to run.
	 * @param Drip_Account_Adoption|null $adoption     The take-over.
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
	 * @return Drip_App_Helpers
	 */
	protected function new_helpers() {
		return new Drip_App_Helpers( Drip_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'drip';
	}

	/**
	 * Whether the account of the connection Drip uses was refused, as the route reads it: the default row may be
	 * another login.
	 *
	 * @since 8.3.0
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
		return Drip_App_Helpers::TRIGGERS_OPTION;
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'drip_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_drip_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_drip_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_drip_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_drip_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_drip_capabilities_checked';
	}

	/**
	 * @return string
	 */
	protected function adopted_hook() {
		return 'automator_drip_adopted';
	}

	/**
	 * The connection Drip's actions use: the take-over's while the `/v2`
	 * sign-in is kept, else the platform sign-in.
	 *
	 * @return \Uncanny_Automator\App\Infrastructure\Connections\Connection|null
	 */
	public function default_connection() {
		return ( new Drip_Route(
			function () {
				return $this->adoption()->connection();
			}
		) )->connection();
	}

	/**
	 * @return array[]
	 */
	public function collect_targets() {
		return ( new Drip_Trigger_Targets() )->collect();
	}

	/**
	 * After an update the take-over waits up to a minute of jitter; the owner is here, so it runs now.
	 *
	 * @return void
	 */
	protected function prepare_connection() {
		if ( $this->adoption()->adoptable() ) {
			$this->adoption()->attempt_now();
		}
	}

	/**
	 * @return string
	 */
	protected function no_connection_refusal() {
		( $this->sync )();

		$refusal = $this->adoption()->refusal();
		if ( '' === $refusal ) {
			$refusal = $this->adoption()->not_open();
		}

		return '' !== $refusal ? $refusal : esc_html_x( "Drip triggers aren't available right now. Please try again shortly.", 'Drip', 'uncanny-automator' );
	}

	/**
	 * @param string $outcome    The outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new Drip_Watch_Status() )->sync_refusal( $outcome, $error_type );
	}

	/**
	 * A sign-in stored the connection: sync, then read the platform's intent before the next write.
	 *
	 * @return void
	 */
	public function on_connected() {
		( $this->sync )();
		$this->request_verify();
	}

	/**
	 * @return Drip_Account_Adoption
	 */
	private function adoption() {
		if ( null === $this->adoption ) {
			$this->adoption = new Drip_Account_Adoption();
		}

		return $this->adoption;
	}
}
