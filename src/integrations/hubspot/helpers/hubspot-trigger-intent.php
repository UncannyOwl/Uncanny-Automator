<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;
use function Uncanny_Automator\App\Infrastructure\automator_connection_sync;

/**
 * Keeps the platform's list of watched HubSpot accounts equal to the live
 * triggers while Enable triggers is on (trigger intent version 2, configured
 * targets; Automator-Platform `app/Integrations/HubSpot/README.md`).
 *
 * The target names the connection's own portal, which connection sync brings
 * (`external_user_id`). While a live trigger waits for it the list goes without
 * the target, a connection sync is asked for, and the work stays owed until a
 * list with the target is sent. Whether it is owed is decided by the list that
 * was sent, never by reading the portal again after the send.
 *
 * Core runs the owed work on every request (`Owed_Work_Runners`): the cron
 * request that sends the empty list after the last live HubSpot recipe is gone
 * may load no HubSpot at all.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/**
	 * Asks connection sync to run.
	 *
	 * @var callable
	 */
	private $sync;

	/**
	 * Whether the list `$targets` just returned left the portal's target out for want of its id.
	 *
	 * @var callable(): bool
	 */
	private $portal_left_out;

	/**
	 * Whether the list this run sent left the portal's target out; null while none was sent.
	 *
	 * @var bool|null
	 */
	private $sent_without_portal = null;

	/**
	 * The take-over of the `/v2` sign-in.
	 *
	 * @var HubSpot_Account_Adoption|null
	 */
	private $adoption;

	/**
	 * @param mixed                         $runner          The trigger intent runner.
	 * @param mixed                         $connection      The connection; the route's by default.
	 * @param callable|null                 $targets         The targets; the live triggers' by default.
	 * @param mixed                         $capabilities    The capability discovery.
	 * @param mixed                         $api             The platform trigger intent API.
	 * @param callable|null                 $sync            Asks connection sync to run.
	 * @param HubSpot_Account_Adoption|null $adoption        The take-over.
	 * @param callable|null                 $portal_left_out Whether the list just collected left the portal's target out.
	 */
	public function __construct( $runner = null, $connection = null, $targets = null, $capabilities = null, $api = null, $sync = null, $adoption = null, $portal_left_out = null ) {
		if ( null === $targets ) {
			$collector       = new HubSpot_Trigger_Targets();
			$targets         = array( $collector, 'collect' );
			$portal_left_out = $portal_left_out ?? array( $collector, 'waits_for_portal' );
		}
		$this->portal_left_out = $portal_left_out ?? static function () {
			return false;
		};

		parent::__construct(
			$runner,
			$connection,
			function () use ( $targets ) {
				$list = $targets();
				// Read with the list, from the build that made it: what is sent is what decides.
				$this->sent_without_portal = true === ( $this->portal_left_out )();

				return $list;
			},
			$capabilities,
			$api
		);

		$this->sync     = $sync ?? static function () {
			$sync = automator_connection_sync();
			if ( null !== $sync ) {
				$sync->request();
			}
		};
		$this->adoption = $adoption;
	}

	/**
	 * Owed work, sent when due; it stays owed while the target waits for the portal's id.
	 *
	 * @return void
	 */
	public function run() {
		$due = $this->owed()->is_due();

		$this->sent_without_portal = null;
		parent::run();

		if ( $due ) {
			$this->keep_owed_for_the_portal( $this->switch_on() );
		}
	}

	/**
	 * Enable triggers turned on; the work stays owed while the target waits for the portal's id.
	 *
	 * @return void
	 * @throws \Exception When the platform refuses.
	 */
	public function turn_on() {
		$this->sent_without_portal = null;
		parent::turn_on();
		$this->keep_owed_for_the_portal( true );
	}

	/**
	 * While the triggers are on, the list just sent left the target out: a live trigger waited for the portal's id
	 * (the connection list had not brought `external_user_id`). The connection list is read again and the work stays
	 * owed on the shared ladder, so a list with the target is sent.
	 *
	 * @param bool $enabled Whether the list just sent was the triggers' on list.
	 *
	 * @return void
	 */
	private function keep_owed_for_the_portal( $enabled ) {
		if ( ! $enabled || true !== $this->sent_without_portal || null === $this->connection() ) {
			return;
		}

		( $this->sync )();
		if ( ! $this->owed()->is_owed() ) {
			$this->owed()->failed();
		}
	}

	/**
	 * @return HubSpot_App_Helpers
	 */
	protected function new_helpers() {
		return new HubSpot_App_Helpers( HubSpot_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'hubspot';
	}

	/**
	 * Whether the connection HubSpot uses was refused, as the route reads it: the default row may be another login.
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
		return HubSpot_App_Helpers::TRIGGERS_OPTION;
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'hubspot_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_hubspot_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_hubspot_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_hubspot_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_hubspot_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_hubspot_capabilities_checked';
	}

	/**
	 * @return string
	 */
	protected function adopted_hook() {
		return 'automator_hubspot_adopted';
	}

	/**
	 * The connection HubSpot's actions use: the take-over's while the `/v2` sign-in is kept, else the platform
	 * sign-in.
	 *
	 * @return \Uncanny_Automator\App\Infrastructure\Connections\Connection|null
	 */
	public function default_connection() {
		return ( new HubSpot_Route(
			function () {
				return $this->adoption()->connection();
			}
		) )->connection();
	}

	/**
	 * @return array[]
	 */
	public function collect_targets() {
		return ( new HubSpot_Trigger_Targets() )->collect();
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

		return '' !== $refusal ? $refusal : esc_html_x( "HubSpot triggers aren't available right now. Please try again shortly.", 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * @param string $outcome    The outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new HubSpot_Watch_Status() )->sync_refusal( $outcome, $error_type );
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
	 * @return HubSpot_Account_Adoption
	 */
	private function adoption() {
		if ( null === $this->adoption ) {
			$this->adoption = new HubSpot_Account_Adoption();
		}

		return $this->adoption;
	}
}
