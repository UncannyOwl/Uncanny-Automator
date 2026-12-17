<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;

use function Uncanny_Automator\App\Infrastructure\automator_connection_sync;

/**
 * Keeps the platform's list of watched ClickUp Workspaces equal to the live
 * triggers while Enable triggers is on (trigger intent version 2, configured
 * targets of kind `workspace`; Automator-Platform `app/Integrations/ClickUp/README.md`,
 * "The triggers"). The take-over landing (`automator_clickup_adopted`) sends
 * the list again, so a site whose triggers were on before the take-over starts
 * watching by itself.
 *
 * Core runs the owed work on every request (`Owed_Work_Runners`): the cron
 * request that sends the empty list after the last live ClickUp recipe is gone
 * may load no ClickUp at all.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class ClickUp_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/**
	 * Asks connection sync to run.
	 *
	 * @var callable
	 */
	private $sync;

	/**
	 * The take-over of the `/v2` sign-in.
	 *
	 * @var ClickUp_Account_Adoption|null
	 */
	private $adoption;

	/**
	 * @param mixed                         $runner       The trigger intent runner.
	 * @param mixed                         $connection   The connection; the route's by default.
	 * @param callable|null                 $targets      The targets; the live triggers' by default.
	 * @param mixed                         $capabilities The capability discovery.
	 * @param mixed                         $api          The platform trigger intent API.
	 * @param callable|null                 $sync         Asks connection sync to run.
	 * @param ClickUp_Account_Adoption|null $adoption     The take-over.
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
	 * @return ClickUp_App_Helpers
	 */
	protected function new_helpers() {
		return new ClickUp_App_Helpers( ClickUp_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'clickup';
	}

	/**
	 * Whether the account of the connection ClickUp uses was refused, as the route reads it.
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
		return ClickUp_App_Helpers::TRIGGERS_OPTION;
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'clickup_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_clickup_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_clickup_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_clickup_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_clickup_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_clickup_capabilities_checked';
	}

	/**
	 * @return string
	 */
	protected function adopted_hook() {
		return 'automator_clickup_adopted';
	}

	/**
	 * The connection ClickUp's actions use: the take-over's while the `/v2` token is kept, else the site's `clickup`
	 * row.
	 *
	 * @return Connection|null
	 */
	public function default_connection() {
		return ( new ClickUp_Route(
			function () {
				return $this->adoption()->connection();
			}
		) )->connection();
	}

	/**
	 * @return array[]
	 */
	public function collect_targets() {
		return ( new ClickUp_Trigger_Targets() )->collect();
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

		return '' !== $refusal ? $refusal : esc_html_x( "ClickUp triggers aren't available right now. Please try again shortly.", 'ClickUp', 'uncanny-automator' );
	}

	/**
	 * @param string $outcome    The outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new ClickUp_Watch_Status() )->sync_refusal( $outcome, $error_type );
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
	 * @return ClickUp_Account_Adoption
	 */
	private function adoption() {
		if ( null === $this->adoption ) {
			$this->adoption = new ClickUp_Account_Adoption();
		}

		return $this->adoption;
	}
}
