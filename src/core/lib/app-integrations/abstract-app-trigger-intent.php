<?php

namespace Uncanny_Automator\App_Integrations;

use Exception;
use Throwable;
use Uncanny_Automator\App\Events\Dtos\Connection_Rebound;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\Connection_List_Applier;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Owed_Work;
use Uncanny_Automator\App\Infrastructure\Connections\Owed_Work_Runner;
use Uncanny_Automator\App\Infrastructure\Connections\Owed_Work_Runners;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Runner;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Sync_Result;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Subscriptions;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;

/**
 * Class App_Trigger_Intent
 *
 * Keeps the platform's trigger intent for an app's connection equal to what the app's live triggers wait for while
 * Enable triggers is on, and empty while it is off. Every app with platform triggers extends it: an app that watches
 * configured targets through Configured_Target_Trigger_Intent, an app that subscribes to events in one scope (Google
 * Meet) directly, with send() over subscription tuples.
 *
 * Turning the switch on registers the intent in the same request and refuses the save when the platform refuses it.
 * Every later change to a recipe or trigger owes the work; a WP-Cron event (or an administrator's page, when due)
 * sends it through Trigger_Intent_Runner, which sends nothing when the intent did not change. A rebound connection, a
 * site move, a fresh take-over and each heartbeat owe a run that reads the platform first, because the connection's
 * generation can move with no recipe change.
 *
 * The owed work is run on every request by core, whether the app's integration is loaded or not: a cron request that
 * sends the empty intent after the app's last live recipe is gone loads no integration. While the work is owed the
 * intent enrolls its class with {@see Owed_Work_Runners}, which registers the cron hook and the administrator's page
 * run ({@see run()}, {@see on_admin()}) on every request. An app registers neither and adds no file of its own.
 *
 * An app names its slug, the literal names of its cron hook, options and transients, its helpers and its sentences,
 * and may say how a connection is found and readied ({@see default_connection()}, {@see prepare_connection()}).
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class App_Trigger_Intent implements Owed_Work_Runner {

	/**
	 * @var object The app's helpers.
	 */
	private $helpers;

	/**
	 * @var Trigger_Intent_Runner
	 */
	private $runner;

	/**
	 * @var callable(): ?Connection
	 */
	private $connection;

	/**
	 * @var Capability_Discovery
	 */
	private $capabilities;

	/**
	 * @var Owed_Work
	 */
	private $owed;

	/**
	 * @param Trigger_Intent_Runner|null $runner       Drives the platform's intent.
	 * @param callable|null              $connection   Returns the connection the intent goes on, or null ({@see default_connection()}).
	 * @param Capability_Discovery|null  $capabilities Whether the platform takes the app's intent.
	 */
	public function __construct( $runner = null, $connection = null, $capabilities = null ) {
		$this->helpers      = $this->new_helpers();
		$this->runner       = $runner ?? new Trigger_Intent_Runner();
		$this->connection   = $connection ?? array( $this, 'default_connection' );
		$this->capabilities = $capabilities ?? new Capability_Discovery();
		$this->owed         = new Owed_Work( $this->owed_work_name(), $this->cron_hook(), static::class );
	}

	//
	// What each app names.
	//

	/**
	 * @return object The app's helpers, built as the integration builds them.
	 */
	abstract protected function new_helpers();

	/**
	 * @return string The app's platform slug, the `integration` of its connections.
	 */
	abstract protected function slug();

	/**
	 * @return string The option that holds Enable triggers.
	 */
	abstract protected function switch_option();

	/**
	 * @return string The owed work's name.
	 */
	abstract protected function owed_work_name();

	/**
	 * @return string The cron hook that runs owed work.
	 */
	abstract protected function cron_hook();

	/**
	 * @return string The option the last outcome is kept in, for display.
	 */
	abstract protected function status_option();

	/**
	 * @return string The option that keeps a verifying run owed.
	 */
	abstract protected function verify_option();

	/**
	 * @return string The transient that spaces the page's capability reads.
	 */
	abstract protected function capabilities_checked_transient();

	/**
	 * Send the desired intent: on with what the live triggers wait for, or off with nothing.
	 *
	 * @param Connection $connection The connection.
	 * @param bool       $enabled    Whether the triggers are on.
	 * @param bool       $verify     Read the platform's state first.
	 *
	 * @return Trigger_Intent_Sync_Result
	 */
	abstract protected function send( Connection $connection, $enabled, $verify );

	/**
	 * The sentence of a sync the platform refused, '' for an outcome that is not a refusal: it keeps Enable triggers
	 * off.
	 *
	 * @param string $outcome    One of Trigger_Intent_Sync_Result's OUTCOME_* constants.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	abstract protected function refusal( $outcome, $error_type );

	/**
	 * Why Enable triggers can't be turned on while there is no connection, as the owner reads it. An app may also
	 * ask here for what brings one (a connection sync).
	 *
	 * @return string
	 */
	abstract protected function no_connection_refusal();

	/**
	 * The hook a fresh take-over of the app's account fires, '' for an app with no take-over.
	 *
	 * @return string
	 */
	protected function adopted_hook() {
		return '';
	}

	/**
	 * The connection the intent goes on when the constructor was given none: the app's active default connection.
	 *
	 * @return Connection|null
	 */
	public function default_connection() {
		return automator_connection_registry()->get_default( $this->slug() );
	}

	/**
	 * An owner turning the triggers on with no connection yet: try what may bring one in this request (a take-over
	 * still waiting). Nothing by default.
	 *
	 * @return void
	 */
	protected function prepare_connection() {
	}

	/**
	 * Whether turning the triggers on reads the platform first, as a connection that resumed after a disconnect has a
	 * new generation and this site's journal still holds the old one.
	 *
	 * @return bool
	 */
	protected function verify_on_turn_on() {
		return true;
	}

	/**
	 * What the platform said, forgotten each time a run records an outcome. Nothing by default.
	 *
	 * @return void
	 */
	protected function forget_statuses() {
	}

	//
	// The shared behaviour.
	//

	/**
	 * Register the recipe hooks, the answer to a connection that got a new id, and the checks for a platform
	 * generation that moved. The cron event and the administrator's page that run the owed work are core's, on every
	 * request ({@see Owed_Work_Runners}). No HTTP happens here.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'automator_event_recipe_changed', array( $this, 'on_recipe_changed' ) );
		add_action( 'transition_post_status', array( $this, 'on_post_status' ), 10, 3 );
		add_action( 'after_delete_post', array( $this, 'on_post_deleted' ), 10, 2 );
		add_filter( 'automator_platform_trigger_subscription_restore', array( $this, 'restore' ), 10, 2 );
		add_action( 'automator_event_connection_rebound', array( $this, 'on_rebound' ) );
		add_action( 'automator_platform_site_heartbeat', array( $this, 'on_heartbeat' ), 20 );
		add_action( 'automator_platform_site_migrated', array( $this, 'on_site_migrated' ), 20 );
		if ( '' !== $this->adopted_hook() ) {
			add_action( $this->adopted_hook(), array( $this, 'on_adopted' ) );
		}
	}

	/**
	 * The app's helpers.
	 *
	 * @return object
	 */
	public function helpers() {
		return $this->helpers;
	}

	/**
	 * The runner an app's send() goes through.
	 *
	 * @return Trigger_Intent_Runner
	 */
	protected function runner() {
		return $this->runner;
	}

	/**
	 * The intent's owed work.
	 *
	 * @return Owed_Work
	 */
	protected function owed() {
		return $this->owed;
	}

	/**
	 * The connection the intent goes on, as the constructor was given it.
	 *
	 * @return Connection|null
	 */
	public function connection() {
		return ( $this->connection )();
	}

	/**
	 * Whether a delivery came on the connection the intent goes on: the only connection whose events the app's
	 * triggers watch. An event another connection delivered (one still queued when the site switched accounts, or
	 * left from a connection the site no longer holds) runs nothing. A delivery that names no connection belongs to
	 * none, and with no connection the triggers watch nothing.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $connection_id The connection id the delivery came on.
	 *
	 * @return bool
	 */
	public function delivered_on_connection( $connection_id ) {
		if ( ! is_string( $connection_id ) || '' === $connection_id ) {
			return false;
		}

		$connection = $this->connection();

		return null !== $connection && $connection_id === $connection->connection_id();
	}

	/**
	 * Whether the app's default connection was revoked (its access was removed at the vendor): nothing is watched
	 * until the app is connected again. False when the registry can't say.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function connection_revoked() {
		$registry = automator_connection_registry();

		return null !== $registry && null !== $registry->lookup_default( $this->slug() )->revoked_connection();
	}

	/**
	 * The stored Enable triggers switch.
	 *
	 * @return bool
	 */
	public function switch_on() {
		return filter_var( automator_get_option( $this->switch_option(), false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The platform takes the app's triggers: it reports a trigger intent version above 0 for the app (0 while they
	 * are off on the platform).
	 *
	 * @return bool
	 */
	public function available() {
		return 0 < $this->capabilities->trigger_intent_version( $this->slug() );
	}

	/**
	 * The cached capabilities can be six hours old. While they do not show the platform taking the app's triggers,
	 * read them again, at most once every five minutes for the site, so a page offers the switch soon after the
	 * platform does and never waits on the platform on every load.
	 *
	 * @return void
	 */
	public function refresh_availability() {
		if ( $this->available() || false !== get_transient( $this->capabilities_checked_transient() ) ) {
			return;
		}

		set_transient( $this->capabilities_checked_transient(), time(), 5 * MINUTE_IN_SECONDS );
		$this->capabilities->refresh();
	}

	/**
	 * Owe the work for the connection the intent goes on now; the cron event or an administrator's page sends it, to
	 * that connection only ({@see run()}). The intent is the site's whole desired state, so a later request for another
	 * connection replaces the earlier one.
	 *
	 * @return void
	 */
	public function request() {
		try {
			$connection = $this->connection();
		} catch ( Throwable $error ) {
			$connection = null;
		}
		automator_update_option( $this->owed_connection_option(), null === $connection ? '' : $connection->connection_id() );
		$this->owed->owe();
	}

	/**
	 * The option that names the connection the owed work is for.
	 *
	 * @return string
	 */
	private function owed_connection_option() {
		return 'automator_platform_' . $this->owed_work_name() . '_connection';
	}

	/**
	 * The owed work is done, or dropped: forget it and the connection it was for.
	 *
	 * @return void
	 */
	private function settle_owed() {
		$this->owed->settle();
		automator_delete_option( $this->owed_connection_option() );
	}

	/**
	 * Cron-disabled sites get the same bounded attempt on an administrator page, when due.
	 *
	 * @return void
	 */
	public function on_admin() {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->run();
	}

	/**
	 * Take up a re-send connection sync owed while this intent was not listening: the platform's binding epoch for
	 * the app's connection moved ({@see Connection_List_Applier::TRIGGER_INTENT_RESEND_OWED}). While the switch is
	 * on, the next run verifies the intent; the need is forgotten only once that is owed.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function take_owed_resend() {
		$option = Connection_List_Applier::TRIGGER_INTENT_RESEND_OWED . $this->slug();
		if ( true !== filter_var( automator_get_option( $option, false, true ), FILTER_VALIDATE_BOOLEAN ) ) {
			return;
		}
		if ( $this->switch_on() ) {
			$this->request_verify();
		}
		automator_delete_option( $option );
	}

	/**
	 * Send the desired intent when the owed work is due.
	 *
	 * @return void
	 */
	public function run() {
		$this->take_owed_resend();

		if ( ! $this->owed->is_due() ) {
			return;
		}

		try {
			$connection = $this->connection();
			$owed_for   = automator_get_option( $this->owed_connection_option(), null );
			if ( null === $owed_for && null !== $connection ) {
				// Owed before work named its connection, when a site held one connection of the app: that one.
				$owed_for = $connection->connection_id();
			}
			// Work owed for a connection that is gone, or that the intent no longer goes on, is dropped: sending it would
			// change another login's watches. A request for the connection now in use owes it again.
			if ( null === $connection || (string) $owed_for !== $connection->connection_id() ) {
				automator_delete_option( $this->verify_option() );
				$this->settle_owed();
				return;
			}

			$verify = filter_var( automator_get_option( $this->verify_option(), false ), FILTER_VALIDATE_BOOLEAN );
			$result = $this->sync( $connection, $this->switch_on(), $verify );
			if ( $result->is_settled() ) {
				// The platform holds the intent under its current generation: nothing is left to verify.
				automator_delete_option( $this->verify_option() );
			}
			// Settled, or final on a local site: nothing left for the ladder to retry.
			$result->should_retry() ? $this->owed->failed() : $this->settle_owed();
		} catch ( Throwable $error ) {
			// The message can name storage internals; the status option is shown to people.
			$this->record( 'error', '', 0 );
			$this->owed->failed();
		}
	}

	/**
	 * Off to on, from the settings save: register the intent now, or throw the sentence that keeps the switch off.
	 * Whether the platform takes the app's triggers is its answer to the write (409 TRIGGER_INTENT_UNAVAILABLE, told
	 * by refusal()); the capabilities are refreshed first only so a take-over the listing just opened is attempted in
	 * this save ({@see App_Account_Adoption::on_adoption_open()}).
	 *
	 * @return void
	 * @throws Exception When the platform cannot or will not take the intent.
	 */
	public function turn_on() {
		$this->capabilities->refresh();

		$connection = $this->connection();
		if ( null === $connection ) {
			$this->prepare_connection();
			$connection = $this->connection();
		}
		if ( null === $connection ) {
			throw new Exception( esc_html( $this->no_connection_refusal() ) );
		}

		$verify = $this->verify_on_turn_on();
		$result = $this->sync( $connection, true, $verify );

		if ( $result->is_settled() ) {
			if ( $verify ) {
				automator_delete_option( $this->verify_option() );
			}
			$this->settle_owed();
			return;
		}

		$refusal = $this->refusal( $result->outcome(), $result->error_type() );
		if ( '' !== $refusal ) {
			throw new Exception( esc_html( $refusal ) );
		}

		// Unreachable, waiting, rebased or needing attention: the save goes through and the work stays owed.
		$this->request();
	}

	/**
	 * On to off, from the settings save: withdraw everything. A failure never blocks; the withdrawal stays owed. A
	 * disconnect sends nothing here: the platform ends the connection's triggers in the same step as the disconnect.
	 *
	 * @return void
	 */
	public function turn_off() {
		try {
			$connection = $this->connection();
			if ( null === $connection ) {
				return;
			}
			if ( ! $this->sync( $connection, false, false )->is_settled() ) {
				$this->request();
			}
		} catch ( Throwable $error ) {
			$this->record( 'error', '', 0 );
			$this->request();
		}
	}

	/**
	 * A recipe or its triggers changed: owe the work while the switch is on. An unchanged intent costs no request (the
	 * runner compares first).
	 *
	 * @return void
	 */
	public function on_recipe_changed() {
		if ( $this->switch_on() ) {
			$this->request();
		}
	}

	/**
	 * A recipe or trigger post changed status.
	 *
	 * @param string $new_status New status.
	 * @param string $old_status Old status.
	 * @param mixed  $post       The post.
	 *
	 * @return void
	 */
	public function on_post_status( $new_status, $old_status, $post ) {
		if ( $this->is_recipe_part( $post ) ) {
			$this->on_recipe_changed();
		}
	}

	/**
	 * A recipe or trigger post was deleted.
	 *
	 * @param int   $post_id The post's id.
	 * @param mixed $post    The post.
	 *
	 * @return void
	 */
	public function on_post_deleted( $post_id, $post = null ) {
		if ( $this->is_recipe_part( $post ) ) {
			$this->on_recipe_changed();
		}
	}

	/**
	 * A sign-in stored the app's connection. Its intent is brought to the switch, on or off: a connection the vendor's
	 * verdict took down comes back holding what it watched, one the site disconnected comes back holding nothing, and
	 * a disconnect cleared the switch.
	 *
	 * @return void
	 */
	public function on_connected() {
		$this->request();
	}

	/**
	 * Owe a run that reads the platform's intent first. Its generation can move with no recipe change (the platform
	 * restored the connection), and the journal, which sends nothing for an unchanged intent, learns that only from a
	 * read. The read stays owed until a run settles.
	 *
	 * @return void
	 */
	public function request_verify() {
		automator_update_option( $this->verify_option(), true, false );
		$this->request();
	}

	/**
	 * Connection sync rebound one of the app's rows, to a new id, to another identity or back on: the platform's
	 * generation may have moved with it, so the intent is verified while the switch is on.
	 *
	 * @param mixed $rebound The `connection_rebound` event.
	 *
	 * @return void
	 */
	public function on_rebound( $rebound ) {
		if ( $rebound instanceof Connection_Rebound && $this->slug() === $rebound->integration() && $this->switch_on() ) {
			$this->request_verify();
		}
	}

	/**
	 * Every heartbeat, while the switch is on: a generation can also move with no local sign at all (the platform
	 * disconnected and restored the connection while this site made no call with it).
	 *
	 * @return void
	 */
	public function on_heartbeat() {
		if ( $this->switch_on() ) {
			$this->request_verify();
		}
	}

	/**
	 * The platform moved this site to another license or address, which advanced every connection's generation even
	 * when no connection changed (so no rebound fired). While the switch is on, the next run reads the intent first.
	 *
	 * @return void
	 */
	public function on_site_migrated() {
		if ( $this->switch_on() ) {
			$this->request_verify();
		}
	}

	/**
	 * A fresh take-over resumed or created the app's connection, whose generation is new on the platform: while the
	 * switch is on, the next run reads the intent first, so its first write carries it.
	 *
	 * @return void
	 */
	public function on_adopted() {
		if ( $this->switch_on() ) {
			$this->request_verify();
		}
	}

	/**
	 * A connection of the app that got a new id, or that connection sync just created, registers its intent again.
	 *
	 * @param string $outcome    The answer so far.
	 * @param mixed  $connection The connection.
	 *
	 * @return string One of Trigger_Subscriptions' OUTCOME_* constants.
	 */
	public function restore( $outcome, $connection ) {
		if ( ! $connection instanceof Connection || $this->slug() !== $connection->integration() ) {
			return $outcome;
		}

		if ( ! $this->switch_on() ) {
			return Trigger_Subscriptions::OUTCOME_NOT_NEEDED;
		}

		$this->request();

		return Trigger_Subscriptions::OUTCOME_REGISTERED;
	}

	/**
	 * The last run's outcome and the platform's error type, for display only: '' for each before the first run.
	 *
	 * @return array{outcome: string, error_type: string}
	 */
	public function last_outcome() {
		$status = automator_get_option( $this->status_option(), array() );
		$status = is_array( $status ) ? $status : array();

		return array(
			'outcome'    => is_string( $status['outcome'] ?? null ) ? $status['outcome'] : '',
			'error_type' => is_string( $status['error_type'] ?? null ) ? $status['error_type'] : '',
		);
	}

	/**
	 * One send, with its outcome recorded.
	 *
	 * @param Connection $connection The connection.
	 * @param bool       $enabled    Whether the triggers are on.
	 * @param bool       $verify     Read the platform's state first.
	 *
	 * @return Trigger_Intent_Sync_Result
	 */
	private function sync( Connection $connection, $enabled, $verify ) {
		$result = $this->send( $connection, $enabled, $verify );
		$this->record( $result->outcome(), $result->error_type(), $result->http_status() );

		return $result;
	}

	/**
	 * Display only: the last outcome, never read for a decision. The intent may have changed, so what the page was
	 * told about each target is forgotten.
	 *
	 * @param string $outcome     The outcome.
	 * @param string $error_type  The platform's error type.
	 * @param int    $http_status The answer's status.
	 *
	 * @return void
	 */
	private function record( $outcome, $error_type, $http_status ) {
		$this->forget_statuses();
		automator_update_option(
			$this->status_option(),
			array(
				'outcome'     => $outcome,
				'error_type'  => $error_type,
				'http_status' => $http_status,
				'at'          => time(),
			),
			false
		);
	}

	/**
	 * Whether a post is a recipe or one of its triggers.
	 *
	 * @param mixed $post The post.
	 *
	 * @return bool
	 */
	private function is_recipe_part( $post ) {
		return is_object( $post ) && isset( $post->post_type ) && in_array( $post->post_type, array( 'uo-recipe', 'uo-trigger' ), true );
	}
}
