<?php
/**
 * AWeber Trigger Intent
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Trigger_Intent_Api;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Runner;
use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;

use function Uncanny_Automator\App\Infrastructure\automator_connection_sync;

/**
 * Keeps the platform's list of watched AWeber accounts equal to the live
 * trigger while Enable triggers is on, and empty while it is off
 * ({@see Configured_Target_Trigger_Intent}; `POST /app/v1/connections/{connection}/trigger-intent`;
 * Automator-Platform `app/Integrations/AWeber/README.md`, "The trigger").
 *
 * The list goes on the site's `aweber` row, the one the platform's own AWeber
 * sign-in stored ({@see Aweber_Route}); a site still on its `/v2` sign-in has
 * none, and its Enable triggers starts that sign-in instead. A sign-in asks for
 * a connection sync, which brings the account's uuid the targets name, and
 * owes a run that reads the platform first. While the uuid is not known the
 * list is sent without the targets, the connection list is read again, and
 * the work stays owed until a list with them is sent. Whether it is owed is
 * decided by the list that was sent, never by reading the uuid again after the
 * send: a uuid that lands during the send is in no list the platform holds yet.
 *
 * Core runs the owed work on every request (`Owed_Work_Runners`): the cron
 * request that sends the empty list after the last live AWeber recipe is gone
 * may load no AWeber at all.
 *
 * @since 8.3.0
 */
final class Aweber_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/** @var callable(): void */
	private $sync;

	/** @var callable(): bool */
	private $account_left_out;

	/** @var bool|null Whether the list this run sent left the account's targets out; null while none was sent. */
	private $sent_without_account = null;

	/**
	 * @param Trigger_Intent_Runner|null       $runner       Drives the platform's intent.
	 * @param callable|null                    $connection   Returns the site's `aweber` connection, or null.
	 * @param callable|null                    $targets      Returns the complete target list.
	 * @param Capability_Discovery|null        $capabilities Whether the platform takes AWeber's intent.
	 * @param Platform_Trigger_Intent_Api|null $api          Reads what the platform says about each target.
	 * @param callable|null                    $sync         Asks for a connection sync.
	 * @param callable|null                    $account_left_out Whether the list `$targets` just returned left the targets out for want of the account's uuid.
	 */
	public function __construct( $runner = null, $connection = null, $targets = null, $capabilities = null, $api = null, $sync = null, $account_left_out = null ) {
		if ( null === $targets ) {
			$collector        = new Aweber_Trigger_Targets();
			$targets          = array( $collector, 'collect' );
			$account_left_out = $account_left_out ?? array( $collector, 'left_out_the_account' );
		}
		$this->account_left_out = $account_left_out ?? static function () {
			return false;
		};

		parent::__construct(
			$runner,
			$connection,
			function () use ( $targets ) {
				$list = $targets();
				// Read with the list, from the build that made it: what is sent is what decides.
				$this->sent_without_account = true === ( $this->account_left_out )();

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
	 * Owed work, sent when due; it stays owed while the targets wait for the account's uuid.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function run() {
		$due = $this->owed()->is_due();

		$this->sent_without_account = null;
		parent::run();

		if ( $due ) {
			$this->keep_owed_for_the_account( $this->switch_on() );
		}
	}

	/**
	 * Enable triggers turned on; the work stays owed while the targets wait for the account's uuid.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 * @throws \Exception When the platform refuses.
	 */
	public function turn_on() {
		$this->sent_without_account = null;
		parent::turn_on();
		$this->keep_owed_for_the_account( true );
	}

	/**
	 * While the triggers are on, the list just sent left the targets out: a
	 * live trigger waited for the account's uuid (the connection list had not
	 * brought `external_user_id` when the list was made). The connection list
	 * is read again and the work stays owed on the shared ladder, so a list
	 * with the targets is sent: decided by the list sent, so a uuid that landed
	 * during the send still gets its list.
	 *
	 * @param bool $enabled Whether the list just sent was the triggers' on list.
	 *
	 * @return void
	 */
	private function keep_owed_for_the_account( $enabled ) {
		if ( ! $enabled || true !== $this->sent_without_account || null === $this->connection() ) {
			return;
		}

		( $this->sync )();
		if ( ! $this->owed()->is_owed() ) {
			$this->owed()->failed();
		}
	}

	/**
	 * @return Aweber_App_Helpers
	 */
	protected function new_helpers() {
		return new Aweber_App_Helpers( Aweber_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'aweber';
	}

	/**
	 * @return string
	 */
	protected function switch_option() {
		return 'automator_aweber_triggers_enabled';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'aweber_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_aweber_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_aweber_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_aweber_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_aweber_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_aweber_capabilities_checked';
	}

	/**
	 * The site's `aweber` row the platform's sign-in stored, when it is usable.
	 *
	 * @return Connection|null
	 */
	public function default_connection() {
		return ( new Aweber_Route() )->connection();
	}

	/**
	 * The live trigger's targets. The constructor collects them with the
	 * build that also says whether it left them out.
	 *
	 * @return array
	 */
	public function collect_targets() {
		return ( new Aweber_Trigger_Targets() )->collect();
	}

	/**
	 * A site with no `aweber` row signs in again through the platform's AWeber
	 * sign-in, which Enable triggers on the settings page starts. A connection
	 * sync is asked for, so a row the platform holds is there on the next try.
	 *
	 * @return string
	 */
	protected function no_connection_refusal() {
		( $this->sync )();

		return esc_html_x( 'Sign in to AWeber again from the AWeber settings page to use triggers. Your AWeber actions keep working.', 'AWeber', 'uncanny-automator' );
	}

	/**
	 * @param string $outcome    The sync's outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new Aweber_Watch_Status() )->sync_refusal( $outcome, $error_type );
	}

	/**
	 * An AWeber sign-in on the platform completed. Connection sync is asked for
	 * at once, so the account's name and uuid are on the row when the settings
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
