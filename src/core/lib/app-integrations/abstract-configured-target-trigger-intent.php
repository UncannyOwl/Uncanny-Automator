<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Trigger_Intent_Api;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Runner;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Sync_Result;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;

/**
 * Class Configured_Target_Trigger_Intent
 *
 * The trigger intent of an app that watches configured targets (a sheet, a form, a calendar, a file or folder): the
 * complete target list from the live triggers, and what the platform
 * says about each watched target, for the settings page only (target_statuses(), last_outcome()).
 *
 * What the platform said is kept for a minute once every target is settled, and a few seconds while one is still
 * settling (starting, waiting, or nothing reported yet), so its next state shows on the next load; every run of the
 * intent forgets it.
 *
 * An app names, beyond App_Trigger_Intent's, its target collector and the transient its statuses are kept in. Each
 * target's configuration is the shape the app registers in Trigger_Target_Shape_Registry.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class Configured_Target_Trigger_Intent extends App_Trigger_Intent {

	/**
	 * How long a settling status is kept: the next page load asks again.
	 */
	private const SETTLING_CACHE_SECONDS = 5;

	/**
	 * @var callable(): array
	 */
	private $targets;

	/**
	 * @var Platform_Trigger_Intent_Api
	 */
	private $api;

	/**
	 * @param Trigger_Intent_Runner|null       $runner       Drives the platform's intent.
	 * @param callable|null                    $connection   Returns the connection the intent goes on, or null.
	 * @param callable|null                    $targets      Returns the complete target list ({@see collect_targets()}).
	 * @param Capability_Discovery|null        $capabilities Whether the platform takes the app's configured targets.
	 * @param Platform_Trigger_Intent_Api|null $api          Reads what the platform says about each target.
	 */
	public function __construct( $runner = null, $connection = null, $targets = null, $capabilities = null, $api = null ) {
		parent::__construct( $runner, $connection, $capabilities );
		$this->targets = $targets ?? array( $this, 'collect_targets' );
		$this->api     = $api ?? new Platform_Trigger_Intent_Api();
	}

	/**
	 * The complete target list from the live triggers, when the constructor was given no collector.
	 *
	 * @return array
	 */
	abstract public function collect_targets();

	/**
	 * @return string The transient what the platform said about each target is kept in.
	 */
	abstract protected function statuses_transient();

	/**
	 * Send the complete target list while on, and an empty one while off.
	 *
	 * @param Connection $connection The connection.
	 * @param bool       $enabled    Whether the triggers are on.
	 * @param bool       $verify     Read the platform's state first.
	 *
	 * @return Trigger_Intent_Sync_Result
	 */
	protected function send( Connection $connection, $enabled, $verify ) {
		return $this->runner()->sync( $connection, $enabled, $enabled ? ( $this->targets )() : array(), $verify );
	}

	/**
	 * Forget what the platform said about each target.
	 *
	 * @return void
	 */
	protected function forget_statuses() {
		delete_transient( $this->statuses_transient() );
	}

	/**
	 * What the platform says about each watched target, by client_target_key, for display only: nothing while the
	 * switch is off, without a connection, when the platform does not answer, or while it sends no status. Read once a
	 * minute at most, and every few seconds while one is settling; every run of the intent forgets it.
	 *
	 * @return array<string, Trigger_Target_Status>
	 */
	public function target_statuses() {
		if ( ! $this->switch_on() ) {
			return array();
		}

		$wire = get_transient( $this->statuses_transient() );
		if ( ! is_array( $wire ) ) {
			$wire       = array();
			$connection = $this->connection();
			if ( null !== $connection ) {
				foreach ( $this->api->read( $connection, true )->target_states() as $key => $status ) {
					$wire[ $key ] = $status->to_array();
				}
			}
			set_transient( $this->statuses_transient(), $wire, $this->status_cache_seconds( $wire ) );
		}

		$statuses = array();
		foreach ( $wire as $key => $value ) {
			$status = Trigger_Target_Status::from_wire( $value );
			if ( null !== $status ) {
				$statuses[ (string) $key ] = $status;
			}
		}

		return $statuses;
	}

	/**
	 * How long the page keeps what the platform said: a minute once every line is settled, a few seconds while one is
	 * still settling (starting, waiting, or nothing reported yet), so its next state shows on the next load.
	 *
	 * @param array<string, array<string, mixed>> $wire The statuses as read.
	 *
	 * @return int
	 */
	private function status_cache_seconds( array $wire ) {
		if ( array() === $wire ) {
			return self::SETTLING_CACHE_SECONDS;
		}
		foreach ( $wire as $status ) {
			if ( in_array( $status['state'] ?? '', array( Trigger_Target_Status::STATE_STARTING, Trigger_Target_Status::STATE_WAITING ), true ) ) {
				return self::SETTLING_CACHE_SECONDS;
			}
		}

		return MINUTE_IN_SECONDS;
	}
}
