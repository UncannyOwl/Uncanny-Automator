<?php
/**
 * Slack Trigger Intent
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Trigger_Intent_Api;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Runner;
use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;

use function Uncanny_Automator\App\Infrastructure\automator_connection_sync;

/**
 * Keeps the platform's list of what this site watches in Slack equal to its
 * live Slack triggers and its listening switches while Enable triggers is on,
 * and empty while it is off ({@see Configured_Target_Trigger_Intent};
 * `POST /app/v1/connections/{connection}/trigger-intent`).
 *
 * The list goes on the site's `slack` row, the one the platform's own Slack
 * sign-in stored ({@see Slack_Route}); a site still on its `/v2` sign-in has
 * none, and its Enable triggers starts that sign-in instead. A sign-in asks for
 * a connection sync, which brings the workspace's id the workspace target
 * names, and owes a run that reads the platform first. While a live new
 * person trigger waits for that id, the list is sent without the workspace
 * target, the connection list is read again, and the work stays owed until
 * a list with it is sent. Whether it is owed is decided by the list that was
 * sent, never by reading the id again after the send: an id that lands
 * during the send is in no list the platform holds yet.
 *
 * Core runs the owed work on every request (`Owed_Work_Runners`): the
 * cron request that sends the empty list after the last live Slack recipe is
 * gone may load no Slack at all.
 *
 * @since 8.3.0
 */
final class Slack_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/** @var callable(): void */
	private $sync;

	/** @var callable(): bool */
	private $workspace_left_out;

	/** @var bool|null Whether the list this run sent left the workspace target out; null while none was sent. */
	private $sent_without_workspace = null;

	/**
	 * @param Trigger_Intent_Runner|null       $runner       Drives the platform's intent.
	 * @param callable|null                    $connection   Returns the site's `slack` connection, or null.
	 * @param callable|null                    $targets      Returns the complete target list.
	 * @param Capability_Discovery|null        $capabilities Whether the platform takes Slack's intent.
	 * @param Platform_Trigger_Intent_Api|null $api          Reads what the platform says about each target.
	 * @param callable|null                    $sync         Asks for a connection sync.
	 * @param callable|null                    $workspace_left_out Whether the list `$targets` just returned left the workspace target out for want of its id.
	 */
	public function __construct( $runner = null, $connection = null, $targets = null, $capabilities = null, $api = null, $sync = null, $workspace_left_out = null ) {
		if ( null === $targets ) {
			$collector          = new Slack_Trigger_Targets();
			$targets            = array( $collector, 'collect' );
			$workspace_left_out = $workspace_left_out ?? array( $collector, 'left_out_the_workspace' );
		}
		$this->workspace_left_out = $workspace_left_out ?? static function () {
			return false;
		};

		parent::__construct(
			$runner,
			$connection,
			function () use ( $targets ) {
				$list = $targets();
				// Read with the list, from the build that made it: what is sent is what decides.
				$this->sent_without_workspace = true === ( $this->workspace_left_out )();

				return $list;
			},
			$capabilities,
			$api
		);
		$this->sync = $sync ?? static function () {
			$sync = automator_connection_sync();
			if ( null !== $sync ) {
				$sync->request();
			}
		};
	}

	/**
	 * Owed work, sent when due; it stays owed while the workspace target waits for its id.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function run() {
		$due = $this->owed()->is_due();

		$this->sent_without_workspace = null;
		parent::run();

		if ( $due ) {
			$this->keep_owed_for_the_workspace( $this->switch_on() );
		}
	}

	/**
	 * Enable triggers turned on; the work stays owed while the workspace target waits for its id.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 * @throws \Exception When the platform refuses.
	 */
	public function turn_on() {
		$this->sent_without_workspace = null;
		parent::turn_on();
		$this->keep_owed_for_the_workspace( true );
	}

	/**
	 * While the triggers are on, the list just sent left team_join out: a live
	 * new person trigger waited for the workspace's id (the connection list had
	 * not brought `external_user_id` when the list was made). The connection
	 * list is read again and the work stays owed on the shared ladder, so a
	 * list with the workspace target is sent: decided by the list sent, so an
	 * id that landed during the send still gets its list.
	 *
	 * @param bool $enabled Whether the list just sent was the triggers' on list.
	 *
	 * @return void
	 */
	private function keep_owed_for_the_workspace( $enabled ) {
		if ( ! $enabled || true !== $this->sent_without_workspace || null === $this->connection() ) {
			return;
		}

		( $this->sync )();
		if ( ! $this->owed()->is_owed() ) {
			$this->owed()->failed();
		}
	}

	/**
	 * @return Slack_App_Helpers
	 */
	protected function new_helpers() {
		return new Slack_App_Helpers( Slack_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'slack';
	}

	/**
	 * @return string
	 */
	protected function switch_option() {
		return 'automator_slack_triggers_enabled';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'slack_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_slack_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_slack_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_slack_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_slack_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_slack_capabilities_checked';
	}

	/**
	 * The site's `slack` row the platform's sign-in stored, when it is usable.
	 *
	 * @return Connection|null
	 */
	public function default_connection() {
		return ( new Slack_Route() )->connection();
	}

	/**
	 * The live triggers' channels and workspace. The constructor collects them
	 * with the build that also says whether it left the workspace target out.
	 *
	 * @return array
	 */
	public function collect_targets() {
		return ( new Slack_Trigger_Targets() )->collect();
	}

	/**
	 * A site with no `slack` row signs in again through the platform's Slack
	 * sign-in, which Enable triggers on the settings page starts. A connection
	 * sync is asked for, so a row the platform holds is there on the next try.
	 *
	 * @return string
	 */
	protected function no_connection_refusal() {
		( $this->sync )();

		return esc_html_x( 'Sign in to Slack again from the Slack settings page to use triggers. Your Slack actions keep working.', 'Slack', 'uncanny-automator' );
	}

	/**
	 * @param string $outcome    The sync's outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new Slack_Watch_Status() )->sync_refusal( $outcome, $error_type );
	}

	/**
	 * A Slack sign-in on the platform completed. Connection sync is asked for
	 * at once, so the workspace's name and id are on the row when the settings
	 * page loads, and the intent is brought to the switch, reading the platform
	 * first.
	 *
	 * @return void
	 */
	public function on_connected() {
		( $this->sync )();
		$this->request_verify();
	}
}
