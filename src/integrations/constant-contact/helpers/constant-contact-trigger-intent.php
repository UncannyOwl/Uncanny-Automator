<?php
/**
 * Constant Contact Trigger Intent
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Trigger_Intent_Api;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Runner;
use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;

use function Uncanny_Automator\App\Infrastructure\automator_connection_sync;

/**
 * Keeps the platform's list of watched Constant Contact accounts equal to the live
 * trigger while Enable triggers is on (trigger intent version 2, configured
 * targets; Automator-Platform `app/Integrations/ConstantContact/README.md`).
 *
 * The target names the account by the connection's `external_user_id`, which
 * connection sync brings after the take-over. While it is not known the list
 * is sent without the target, the connection list is read again, and the work
 * stays owed until a list with it is sent. Whether it is owed is decided by the
 * list that was sent, never by reading the id again after the send: an id that
 * lands during the send is in no list the platform holds yet.
 *
 * Core runs the owed work on every request (`Owed_Work_Runners`): the cron request that sends the empty
 * list after the last live Constant Contact recipe is gone may load no Constant Contact at all.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Constant_Contact_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/**
	 * Asks connection sync to run.
	 *
	 * @var callable
	 */
	private $sync;

	/**
	 * Whether the list `$targets` just returned left the target out for want of the account's id.
	 *
	 * @var callable
	 */
	private $account_left_out;

	/**
	 * Whether the list this run sent left the account's target out; null while none was sent.
	 *
	 * @var bool|null
	 */
	private $sent_without_account = null;

	/**
	 * The take-over of the `/v2` tokens.
	 *
	 * @var Constant_Contact_Account_Adoption|null
	 */
	private $adoption;

	/**
	 * @param Trigger_Intent_Runner|null       $runner           Drives the platform's intent.
	 * @param callable|null                    $connection       Returns the site's `constant-contact` connection, or null.
	 * @param callable|null                    $targets          Returns the complete target list.
	 * @param Capability_Discovery|null        $capabilities     Whether the platform takes Constant Contact's intent.
	 * @param Platform_Trigger_Intent_Api|null $api              Reads what the platform says about each target.
	 * @param callable|null                    $sync             Asks for a connection sync.
	 * @param Constant_Contact_Account_Adoption|null      $adoption         The take-over.
	 * @param callable|null                    $account_left_out Whether the list `$targets` just returned left the target out for want of the account's id.
	 */
	public function __construct( $runner = null, $connection = null, $targets = null, $capabilities = null, $api = null, $sync = null, $adoption = null, $account_left_out = null ) {
		if ( null === $targets ) {
			$collector        = new Constant_Contact_Trigger_Targets();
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
		$this->sync     = $sync ?? static function () {
			$sync = automator_connection_sync();
			if ( null !== $sync ) {
				$sync->request();
			}
		};
		$this->adoption = $adoption;
	}

	/**
	 * Owed work, sent when due; it stays owed while the account's target waits for its id.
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
	 * Enable triggers turned on; the work stays owed while the account's target waits for its id.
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
	 * While the triggers are on, the list just sent left the target out: a live trigger waited for the account's id
	 * (the connection list had not brought `external_user_id` when the list was made). The connection list is read
	 * again and the work stays owed on the shared ladder, so a list with the target is sent.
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
	 * @return Constant_Contact_App_Helpers
	 */
	protected function new_helpers() {
		return new Constant_Contact_App_Helpers( Constant_Contact_Integration::get_config() );
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'constant-contact';
	}

	/**
	 * Whether the account of the connection Constant Contact uses was refused, as the route reads it.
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
		return Constant_Contact_App_Helpers::TRIGGERS_OPTION;
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'constant_contact_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_constant_contact_trigger_intent';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_constant_contact_trigger_intent_status';
	}

	/**
	 * @return string
	 */
	protected function verify_option() {
		return 'automator_constant_contact_trigger_intent_verify';
	}

	/**
	 * @return string
	 */
	protected function statuses_transient() {
		return 'automator_constant_contact_target_statuses';
	}

	/**
	 * @return string
	 */
	protected function capabilities_checked_transient() {
		return 'automator_constant_contact_capabilities_checked';
	}

	/**
	 * @return string
	 */
	protected function adopted_hook() {
		return 'automator_constant-contact_adopted';
	}

	/**
	 * The connection Constant Contact's actions use: the take-over's while the `/v2` tokens are kept, else the site's `constant-contact` row.
	 *
	 * @return Connection|null
	 */
	public function default_connection() {
		return ( new Constant_Contact_Route(
			function () {
				return $this->adoption()->connection();
			}
		) )->connection();
	}

	/**
	 * @return array[]
	 */
	public function collect_targets() {
		return ( new Constant_Contact_Trigger_Targets() )->collect();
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

		return '' !== $refusal ? $refusal : esc_html_x( "Constant Contact triggers aren't available right now. Please try again shortly.", 'Constant Contact', 'uncanny-automator' );
	}

	/**
	 * @param string $outcome    The outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return ( new Constant_Contact_Watch_Status() )->sync_refusal( $outcome, $error_type );
	}

	/**
	 * A sign-in was stored: sync, then read the platform's intent before the next write.
	 *
	 * @return void
	 */
	public function on_connected() {
		( $this->sync )();
		$this->request_verify();
	}

	/**
	 * @return Constant_Contact_Account_Adoption
	 */
	private function adoption() {
		if ( null === $this->adoption ) {
			$this->adoption = new Constant_Contact_Account_Adoption();
		}

		return $this->adoption;
	}
}
