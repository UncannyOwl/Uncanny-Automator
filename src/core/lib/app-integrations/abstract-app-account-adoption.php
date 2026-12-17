<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Events\Dtos\Adoption_Open;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure_Message;
use Uncanny_Automator\App\Infrastructure\Connections\Account_Adoption_Workflow;
use Uncanny_Automator\App\Infrastructure\Connections\Adopt_Result;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Connection_Registry;
use Uncanny_Automator\App\Infrastructure\Connections\External_User;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Account;
use Uncanny_Automator\App\Infrastructure\Connections\Owed_Work;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Connections_Api;
use Uncanny_Automator\App\Infrastructure\Database\Database;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Account_Adoption_Store;
use InvalidArgumentException;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;
use function Uncanny_Automator\App\Infrastructure\automator_connection_sync;
use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;
use function Uncanny_Automator\App\Infrastructure\automator_vendor_field_labels;

/**
 * Class App_Account_Adoption
 *
 * The take-over of an app's existing `/v2` grant: the site hands the platform the grant's credentials and the
 * platform binds the site to that account as a `/v3` connection for the triggers, so an existing customer never signs
 * in again. The `/v2` grant stays where it is, for the actions.
 *
 * On the shared journal, workflow and owed work (Account_Adoption_Store, Account_Adoption_Workflow, Owed_Work,
 * Platform_Connections_Api), every app reads the platform's answer by the same rules:
 * - 409 SITE_IS_LOCAL stops the operation with the local-site sentence, never a sign-in;
 * - 400 VALIDATION_ERROR is the site's own malformed request: logged, and tried again under the same operation on the
 *   ladder, never a sign-in;
 * - a refusal of the credential (422, 403, 409 CONFLICT) and a reconnect (409 IDENTITY_REVOKED) stop it; the app says
 *   which of those reasons ask for a new sign-in ({@see sign_in_needed()});
 * - every other answer is a wait, and a 424 never asks for a sign-in. Its `error.reason` says what for: the take-over
 *   not open for the license, or the integration off (`adoption_not_open`, `integration_off`), parks it until the
 *   listing reads open; a grant of another OAuth client (`credential_of_another_client`) is retried on the ladder and
 *   nothing is said of it; any other reason, or none, waits the answer's own wait or the ladder's rung.
 * The platform's listing (`GET /app/v1/integrations`, {@see Capability_Discovery::adoption_state()}) gates every
 * attempt: only a take-over listed open is attempted; closed, no take-over (`null`) or a listing not read yet attempts
 * nothing, owes nothing and says nothing. Each capability
 * refresh that reads it open ({@see on_adoption_open()}) owes a parked take-over again and makes an untried one due.
 * An update or a first use owes the attempt after 1 to 60 seconds of jitter; an owner waiting in a save gets it at
 * once (Owed_Work::hurry()), bounded like a sign-in's, with the adopted connection synced in that request.
 *
 * A sign-in while the app's default connection is revoked (the owner removed the app's access at the vendor) leaves
 * the old take-over alone: the platform reads a cancellation after a completed take-over as the customer's disconnect,
 * which ends what restores the account when the same user authorizes again. After the validated sign-in, the same
 * account's new grant is taken over at once as a new operation, and the platform restores the revoked account's
 * connections; another account, or one the site can't tell, cancels the old take-over first, as a healthy sign-in's
 * start does ({@see after_reconnect()}). A grant a sign-in gave that the platform refuses says the triggers aren't
 * available yet, never to sign in again ({@see refusal()}).
 *
 * An app names its slug, the literal names of its owed work, cron hook, status option, wait option, sign-in option,
 * adopted hook, its context reader (App_Account_Adoption_Context) and its sentences.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class App_Account_Adoption {

	/**
	 * Seconds the sign-in's own attempt, or an owner's save, may wait on the platform.
	 */
	private const SIGN_IN_TIMEOUT = 5;

	/**
	 * How many refreshes whose rebind did not land are kept ({@see owe_rebind()}).
	 */
	private const OWED_REBIND_PAIRS = 5;

	/**
	 * @var Account_Adoption_Store
	 */
	private $state;

	/**
	 * @var Platform_Connections_Api
	 */
	private $api;

	/**
	 * @var Account_Adoption_Workflow
	 */
	private $workflow;

	/**
	 * @var Owed_Work
	 */
	private $owed;

	/**
	 * @var App_Account_Adoption_Context
	 */
	private $context;

	/**
	 * @var callable(bool): ?array
	 */
	private $read;

	/**
	 * Whether the context comes from the constructor's reader, which {@see strict_confirmed_connection_id()} then asks
	 * as it is.
	 *
	 * @var bool
	 */
	private $custom_read;

	/**
	 * @var callable(): void
	 */
	private $sync;

	/**
	 * @var callable(): void
	 */
	private $sync_now;

	/**
	 * @var callable(): string
	 */
	private $listing;

	/**
	 * Explicit seams keep tests on a real journal without contacting the platform.
	 *
	 * @param Account_Adoption_Store|null   $state    The journal.
	 * @param Platform_Connections_Api|null $api      The platform's connection routes.
	 * @param callable|null                 $read     Reads the context ({@see App_Account_Adoption_Context::read()}).
	 * @param callable|null                 $sync     Owes a connection sync.
	 * @param callable|null                 $sync_now Runs an owed connection sync in this request.
	 * @param callable|null                 $listing  How the platform lists the take-over for this site's license: a
	 *                                                Capability_Discovery::ADOPTION_* state.
	 */
	public function __construct( ?Account_Adoption_Store $state = null, ?Platform_Connections_Api $api = null, ?callable $read = null, ?callable $sync = null, ?callable $sync_now = null, ?callable $listing = null ) {
		$this->state       = $state ?? Database::get_account_adoption_store();
		$this->api         = $api ?? new Platform_Connections_Api();
		$this->workflow    = new Account_Adoption_Workflow(
			$this->state,
			$this->api,
			function ( Adopt_Result $result ): ?string {
				return $this->stop_reason( $result );
			}
		);
		$this->owed        = new Owed_Work( $this->owed_work_name(), $this->cron_hook() );
		$this->context     = $this->new_context();
		$this->read        = $read ?? array( $this->context, 'read' );
		$this->custom_read = null !== $read;
		$this->sync        = $sync ?? static function (): void {
			$sync = automator_connection_sync();
			if ( null === $sync ) {
				throw new \RuntimeException( 'Connection sync is not available.' );
			}
			$sync->request();
		};
		$this->sync_now    = $sync_now ?? static function (): void {
			$sync = automator_connection_sync();
			if ( null === $sync ) {
				throw new \RuntimeException( 'Connection sync is not available.' );
			}
			$sync->run_owed();
		};
		$this->listing     = $listing ?? function (): string {
			return ( new Capability_Discovery() )->adoption_state( $this->slug() );
		};
	}

	//
	// What each app names.
	//

	/**
	 * @return string The app's platform slug, the take-over's `integration`.
	 */
	abstract protected function slug();

	/**
	 * @return string The app's name, for the log.
	 */
	abstract protected function app_name();

	/**
	 * @return string The owed work's name.
	 */
	abstract protected function owed_work_name();

	/**
	 * @return string The cron hook that runs owed work.
	 */
	abstract protected function cron_hook();

	/**
	 * @return string The display-only status option.
	 */
	abstract protected function status_option();

	/**
	 * The option that keeps what the platform's last 424 said the take-over waits for: 'listing' (parked until the
	 * listing reads open), 'lapsed' (parked the same, until a renewed license opens it) or 'silent' (on the ladder,
	 * with nothing said); absent for any other wait.
	 *
	 * @return string
	 */
	abstract protected function wait_option();

	/**
	 * The option that keeps which grant the last validated sign-in stored (its fingerprint), and, while that sign-in
	 * waits for the platform to acknowledge the old take-over's cancellation, the old operation: what lets the ladder
	 * take that grant over once it is acknowledged, and what says a refusal of it is no reason to sign in again.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	abstract protected function sign_in_option();

	/**
	 * @return App_Account_Adoption_Context What authorizes the app's take-over.
	 */
	abstract protected function new_context();

	/**
	 * A fresh take-over confirmed the connection: fire the app's adopted hook, by its literal name, so the trigger
	 * intent reads the platform before its next write.
	 *
	 * @return void
	 */
	abstract protected function announce_adopted();

	/**
	 * The stop reasons (the platform's answer) after which only a new sign-in can help, so refusal() asks for one.
	 *
	 * @return string[] Adopt_Result OUTCOME_* constants.
	 */
	abstract protected function sign_in_needed();

	/**
	 * @return string The sentence that asks for a new sign-in, escaped for HTML.
	 */
	abstract protected function sign_in_again();

	/**
	 * @return string The sentence of a Reconnect or new consent the platform could not confirm the cancellation of.
	 */
	abstract protected function disconnect_unfinished();

	/**
	 * What the page says once the quick rungs are used up, '' for an app that says nothing then.
	 *
	 * @return string Escaped for HTML.
	 */
	protected function still_preparing() {
		return '';
	}

	//
	// The shared behaviour.
	//

	/**
	 * Register only scheduling hooks. Construction and ordinary front-end requests make no request to the platform.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( $this->cron_hook(), array( $this, 'run' ) );
		add_action( 'admin_init', array( $this, 'on_admin' ) );
		add_action( 'automator_event_adoption_open', array( $this, 'on_adoption_open' ) );
	}

	/**
	 * A capability refresh read this app's take-over open ({@see Capability_Discovery::adoption_state()}): a take-over
	 * the platform parked is owed again, and one not yet tried is due at once, so it runs at the next chance (WP-Cron,
	 * an administrator's page, an owner's save). A failed attempt's wait stands. Every refresh that reads it open says
	 * so, and when nothing waits nothing changes. No request to the platform here.
	 *
	 * @param mixed $open The `adoption_open` event.
	 *
	 * @return void
	 */
	public function on_adoption_open( $open ): void {
		if ( ! $open instanceof Adoption_Open || $this->slug() !== $open->integration() ) {
			return;
		}
		try {
			if ( $this->is_parked() ) {
				$this->wait_for( '' );
			}
			$this->request();
			$this->owed->hurry();
		} catch ( \Throwable $error ) {
			// The next refresh that reads it open tries again; never the exception text, which can name storage internals.
			return;
		}
	}

	/**
	 * The take-over is on and the site holds a grant it can hand over.
	 *
	 * @return bool
	 */
	public function adoptable(): bool {
		return $this->has_credentials();
	}

	/**
	 * An update or a first use owes the work, after 1 to 60 seconds of jitter; repeated visits keep an existing
	 * backoff. Nothing is owed while the platform may not be asked ({@see may_attempt()}).
	 *
	 * @return void
	 */
	public function request(): void {
		if ( ! $this->has_credentials() ) {
			return;
		}
		$context = ( $this->read )( true );
		if ( null !== $context && null !== $this->state->connection( $this->slug(), $context['fingerprint'] ) ) {
			return;
		}
		if ( $this->may_attempt() ) {
			$this->owed->owe( wp_rand( 1, 60 ) );
		}
	}

	/**
	 * The app's own token refresh stored `$after` in place of `$before` (the same account's, possibly with a new refresh
	 * token): the validated sign-in's memory follows it, a take-over still pending is rebound to it under a new
	 * operation, and the take-over is owed. Both grants are the ones the refresh read and wrote, never what is on file
	 * now: a sign-in that stored another account's grant meanwhile is not this refresh's to carry anything to. Only an
	 * app's refresh path calls this.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $before The grant the refresh replaced.
	 * @param mixed $after  The grant the refresh stored.
	 *
	 * @return void
	 */
	public function after_refresh( $before, $after ): void {
		$pair = array(
			'sign_in'     => array(
				'from' => $this->context->sign_in_key_for( $before ),
				'to'   => $this->context->sign_in_key_for( $after ),
			),
			'fingerprint' => array(
				'from' => $this->context->fingerprint_for( $before ),
				'to'   => $this->context->fingerprint_for( $after ),
			),
		);
		// Refreshes are followed in the order they happened: while an earlier one is still owed, this one is owed after it.
		if ( ! $this->retry_owed_rebinds() || ! $this->follow_refresh( $pair ) ) {
			$this->owe_rebind( $pair );
		}
		$this->request();
	}

	/**
	 * Carry the sign-in and rebind the pending take-over from one refresh's old grant to its new one.
	 *
	 * @param array $pair The refresh's keys: `sign_in` and `fingerprint`, each with `from` and `to` (null when the grant names none).
	 *
	 * @return bool Whether both landed; false when the journal could not be written, so the pair is owed.
	 */
	private function follow_refresh( array $pair ): bool {
		try {
			$this->carry_sign_in( $pair['sign_in']['from'], $pair['sign_in']['to'] );
			$this->rebind_pending_operation( $pair['fingerprint']['from'], $pair['fingerprint']['to'] );
		} catch ( \RuntimeException $error ) {
			// The journal is unchanged; the pair is kept and tried again ({@see retry_owed_rebinds()}).
			unset( $error );
			return false;
		}
		return true;
	}

	/**
	 * The option that keeps the refreshes whose rebind did not land: the old and new grant's keys of each (hashes,
	 * never a token), so the take-over can still be matched to the grant it was started with.
	 *
	 * @return string
	 */
	private function owed_rebind_option() {
		return $this->sign_in_option() . '_owed_rebind';
	}

	/**
	 * Keep a refresh's old-to-new pair until its rebind lands: without it the pending take-over of the old grant can
	 * never match the new one, and the adoption stops on a fingerprint mismatch. Kept newest last, at most
	 * {@see self::OWED_REBIND_PAIRS} of them.
	 *
	 * @param array $pair The refresh's keys.
	 *
	 * @return void
	 */
	private function owe_rebind( array $pair ): void {
		try {
			( new Locked_Option_Change() )->change(
				$this->owed_rebind_option(),
				static function ( $owed ) use ( $pair ): array {
					$owed   = is_array( $owed ) ? $owed : array();
					$owed[] = $pair;
					return array_slice( array_values( $owed ), -self::OWED_REBIND_PAIRS );
				},
				array()
			);
		} catch ( \RuntimeException $error ) {
			// Nothing was written; the next refresh of this grant owes it again.
			unset( $error );
		}
	}

	/**
	 * Try the refreshes whose rebind did not land again, oldest first, before the take-over is attempted: it stops on
	 * a fingerprint the journal no longer knows. A pair that lands is forgotten. The first that fails again ends the
	 * attempt and stays with every later one: a later refresh's rebind starts from the grant an earlier one stored, so
	 * it cannot land before it.
	 *
	 * @return bool Whether nothing is owed now; false when a pair stays, or the pairs could not be read.
	 */
	private function retry_owed_rebinds(): bool {
		try {
			$owed = automator_options()->get_option_strictly( $this->owed_rebind_option(), array() );
		} catch ( \RuntimeException $error ) {
			// Whether anything is owed is not known: nothing is followed past it.
			unset( $error );
			return false;
		}
		if ( ! is_array( $owed ) || array() === $owed ) {
			return true;
		}
		$landed = array();
		foreach ( $owed as $pair ) {
			if ( is_array( $pair ) && ( ! is_array( $pair['sign_in'] ?? null ) || ! is_array( $pair['fingerprint'] ?? null ) || ! $this->follow_refresh( $pair ) ) ) {
				break;
			}
			$landed[] = $pair;
		}
		if ( array() === $landed ) {
			return false;
		}
		try {
			( new Locked_Option_Change() )->change(
				$this->owed_rebind_option(),
				static function ( $stored ) use ( $landed ): array {
					return array_values( array_filter( is_array( $stored ) ? $stored : array(), static fn ( $pair ) => ! in_array( $pair, $landed, true ) ) );
				},
				array()
			);
		} catch ( \RuntimeException $error ) {
			// The pairs stay; landing them again changes nothing.
			unset( $error );
			return false;
		}
		return count( $landed ) === count( $owed );
	}

	/**
	 * The validated sign-in's record follows its grant when the key it is remembered by changed with a refresh (the
	 * refresh token rotated, or the account was learned): its time and the cancellation it waits for are kept.
	 *
	 * @param string|null $from The key of the grant the refresh replaced.
	 * @param string|null $to   The key of the grant the refresh stored.
	 *
	 * @return void
	 */
	private function carry_sign_in( ?string $from, ?string $to ): void {
		if ( null === $from || null === $to || hash_equals( $from, $to ) ) {
			return;
		}
		// A read the database did not answer, a lock that stays held and a write that is not kept each throw: the pair is owed.
		( new Locked_Option_Change() )->change(
			$this->sign_in_option(),
			static function ( $record ) use ( $from, $to ) {
				if ( is_array( $record ) && is_string( $record['fingerprint'] ?? null ) && is_string( $record['after'] ?? null ) && hash_equals( $record['fingerprint'], $from ) ) {
					$record['fingerprint'] = $to;
				}
				return $record;
			},
			array(),
			false,
			false
		);
	}

	/**
	 * A pending take-over names the grant it was started with, and the platform keys it on that grant's refresh token
	 * (the same operation with another refresh token is 409 CONFLICT, or stale after ten minutes). When the refresh
	 * rotated that token, the operation can't be answered for the new one, so it is replaced under a new operation id
	 * (the platform kept nothing for a grant it was not sent, so nothing is cancelled). Only a pending operation of
	 * `$before` is replaced, whether or not the site's registration has settled: a confirmed, cancelling or cancelled
	 * one, and any other grant's, are left as they are.
	 *
	 * @param string|null $old The fingerprint of the grant the refresh replaced.
	 * @param string|null $replacement The fingerprint of the grant the refresh stored.
	 *
	 * @return void
	 */
	private function rebind_pending_operation( ?string $old, ?string $replacement ): void {
		if ( null === $old || null === $replacement || hash_equals( $old, $replacement ) ) {
			return;
		}
		$live = $this->state->live_operation( $this->slug() );
		if ( null !== $live && null !== $this->state->operation( $this->slug(), $old ) && null === $this->state->connection( $this->slug(), $old ) ) {
			$this->state->supersede( $this->slug(), $live, $replacement );
		}
	}

	/**
	 * A site whose WP-Cron never runs gets the same bounded, due attempt on an administrator's page.
	 *
	 * @return void
	 */
	public function on_admin(): void {
		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$this->request();
		$this->run();
	}

	/**
	 * A site owner is waiting on the take-over (turning Enable triggers on): an attempt only its jitter holds back runs
	 * in this request, bounded like a sign-in's, and a connection it adopted is synced in, so the same save can use
	 * it. A failed attempt's wait stands.
	 *
	 * @return void
	 */
	public function attempt_now(): void {
		if ( null !== $this->connection() ) {
			return;
		}
		$this->request();
		$this->owed->hurry();
		$this->attempt_due( self::SIGN_IN_TIMEOUT );
		$this->sync_adopted_now();
	}

	/**
	 * One bounded attempt, when due. The journal, not the cron option, authorizes it.
	 *
	 * @return void
	 */
	public function run(): void {
		$this->attempt_due( null );
	}

	/**
	 * Fence before any local credential removal, validation cleanup included. No request to the platform here.
	 *
	 * @return void
	 */
	public function before_credentials_removed(): void {
		// The grant a sign-in stored is going: nothing it asked for is owed any more.
		automator_delete_option( $this->sign_in_option() );
		automator_delete_option( $this->owed_rebind_option() );
		$this->state->cancel( $this->slug() );
		if ( null !== $this->state->cancellation( $this->slug() ) ) {
			$this->owed->owe();
		}
	}

	/**
	 * Explicit disconnect. The local fence is set first, so no take-over can start for the credential being removed:
	 * the journal gives no operation to a cancelling or cancelled intent, the scheduler only retries the cancellation,
	 * and only a validated OAuth completion restarts it. One remote attempt follows. When the platform does not
	 * acknowledge it, the disconnect still goes through and the cancellation stays owed on the ladder: the retry needs
	 * only the site's registration, never the credential, and the platform keeps a cancellation whether it arrives
	 * before or after the take-over completed. Once it is acknowledged nothing is owed.
	 *
	 * @return void
	 */
	public function before_disconnect(): void {
		$this->before_credentials_removed();
		if ( null !== $this->state->cancellation( $this->slug() ) && ! $this->finish_cancellation() ) {
			$this->owed->failed();
			return;
		}
		$this->owed->settle();
	}

	/**
	 * The start of a new OAuth flow: the fresh consent can restart the take-over only after the old operation's
	 * cancellation is acknowledged, so the flow waits for it. While the app's default connection is revoked it leaves
	 * the old take-over alone, cancelling and disconnecting nothing: the platform restores that account's connections
	 * when the same user authorizes again, and a cancellation now would end them for good. The validated sign-in
	 * decides what happens to it ({@see after_reconnect()}).
	 *
	 * @return void
	 * @throws \RuntimeException When the platform has not acknowledged the old cancellation yet.
	 */
	public function before_new_consent(): void {
		if ( null !== $this->revoked_connection() ) {
			return;
		}
		$this->before_disconnect();
		$this->require_cancelled();
	}

	/**
	 * Reconnect, before anything local changes: the old take-over's cancellation is settled first, and when the
	 * platform cannot settle it now, Reconnect stops here and the sign-in, its actions, its triggers and the take-over
	 * stay as they were. An owed cancellation is tried once. A pending or confirmed operation needs a registered site
	 * and a platform that answers the signed connection list (the cancel route sits behind the same license and site
	 * checks); its cancellation is then sent, and an answer that applied nothing lifts the fence again, so nothing is
	 * owed ({@see Account_Adoption_Workflow::cancel_or_keep()}). An answer that the site's registration changed has the
	 * site re-register and keeps the cancellation owed; any other answer may have been applied: it stays owed on the
	 * ladder ({@see \Uncanny_Automator\App\Infrastructure\Connections\Adoption_Cancel_Result}). Reconnect stops.
	 *
	 * @return void
	 * @throws \RuntimeException When the platform cannot confirm the cancellation now.
	 */
	public function before_reconnect(): void {
		if ( null !== $this->state->cancellation( $this->slug() ) ) {
			$confirmable = $this->finish_cancellation();
		} elseif ( null === $this->state->live_operation( $this->slug() ) ) {
			$confirmable = true;
		} else {
			$confirmable = null !== ( $this->read )( false ) && $this->api->list_connections()->is_ok()
				&& $this->workflow->cancel_or_keep( $this->slug(), $this->settle_connection() );
		}
		if ( $confirmable ) {
			return;
		}
		if ( null !== $this->state->cancellation( $this->slug() ) ) {
			$this->owed->failed();
		}
		throw new \RuntimeException( esc_html( $this->disconnect_unfinished() ) );
	}

	/**
	 * A new consent can restart the take-over only after the old operation's cancellation is acknowledged.
	 *
	 * @return void
	 * @throws \RuntimeException When the platform has not acknowledged the old cancellation yet.
	 */
	public function require_cancelled(): void {
		if ( null !== $this->state->cancellation( $this->slug() ) ) {
			throw new \RuntimeException( esc_html( $this->disconnect_unfinished() ) );
		}
	}

	/**
	 * Called only after a validated OAuth completion, never by token refresh or the scheduler. The sign-in's own
	 * request makes the first attempt, through the same path as every later one, bounded by SIGN_IN_TIMEOUT: an
	 * adopted grant is ready when the settings page loads. An attempt that did not settle stays owed on the ladder,
	 * or until the wait the answer named.
	 *
	 * The new grant gets a new operation. A cancelled old one is restarted. An old one the sign-in's start left alone
	 * on a revoked connection ({@see before_new_consent()}) is superseded with no cancellation when the sign-in is the
	 * same account's, so the platform restores the revoked account's connections; for another account, or one the site
	 * can't tell, it is cancelled first, then restarted. A cancellation the platform doesn't acknowledge now stays owed
	 * on the ladder, and the new grant is taken over once it is ({@see attempt_due()}).
	 *
	 * @param callable|null $signed_in_address Returns the address of the account the sign-in is for, as the site
	 *                                         stores it, '' when it can't tell; asked only when the old take-over was
	 *                                         left alone on a revoked connection. Compared, never logged or sent.
	 *
	 * @return void
	 */
	public function after_reconnect( ?callable $signed_in_address = null ): void {
		$context = ( $this->read )( true );
		if ( null === $context ) {
			// Registration is still pending: the take-over waits, but the validated grant and its time are kept, so
			// a default row revoked before this sign-in no longer decides the route once registration settles.
			if ( ! $this->remember_validated_grant() ) {
				// Without the record the take-over could not restart a cancelled operation: the owner signs in again
				// rather than the site scheduling an adoption it could never finish.
				$this->status( 'reconnect_required' );
				return;
			}
			$this->request();
			return;
		}
		$old    = $this->state->operation_id( $this->slug() );
		$opened = null === $old ? 'open' : $this->open_for_sign_in( $old, $context['fingerprint'], $signed_in_address );
		if ( 'stopped' === $opened ) {
			$this->status( 'reconnect_required' );
			return;
		}
		$this->remember_sign_in( self::sign_in_key( $context ), 'cancelling' === $opened ? (string) $old : '' );
		$this->status( 'pending' );
		// A new operation owes nothing to the old one's retries or park: its first attempt is now, not on their rung.
		$this->wait_for( '' );
		if ( 'cancelling' === $opened ) {
			// The ladder retries the cancellation, then takes the new grant over.
			return;
		}
		$this->owed->settle();
		$this->owed->owe();
		$this->attempt_due( self::SIGN_IN_TIMEOUT );
	}

	/**
	 * Replace the old operation with one for the validated sign-in's grant.
	 *
	 * @param string        $old               The old operation.
	 * @param string        $fingerprint       The new grant's context.
	 * @param callable|null $signed_in_address Returns the address the sign-in is for ({@see after_reconnect()}).
	 *
	 * @return string 'open' once an operation for the new grant can be attempted; 'cancelling' while the old operation's
	 *                cancellation waits for the platform's acknowledgement; 'stopped' when the journal changed meanwhile.
	 */
	private function open_for_sign_in( string $old, string $fingerprint, ?callable $signed_in_address ): string {
		if ( null !== $this->state->restart( $this->slug(), $old, $fingerprint ) ) {
			return 'open';
		}
		if ( $old === $this->state->live_operation( $this->slug() ) && $this->is_revoked_account( $signed_in_address ) ) {
			return null !== $this->state->supersede( $this->slug(), $old, $fingerprint ) ? 'open' : 'stopped';
		}
		// Another account, or one the site can't tell: cancelled first, as on a healthy sign-in's start.
		$this->before_disconnect();
		if ( null !== $this->state->cancellation( $this->slug() ) ) {
			return 'cancelling';
		}
		return null !== $this->state->restart( $this->slug(), $old, $fingerprint ) ? 'open' : 'stopped';
	}

	/**
	 * The app's default connection, when its account was revoked; null otherwise, and when the registry can't say.
	 *
	 * @return Connection|null
	 */
	private function revoked_connection(): ?Connection {
		$registry = automator_connection_registry();
		return null === $registry ? null : $registry->lookup_default( $this->slug() )->revoked_connection();
	}

	/**
	 * Whether the sign-in is for the Google account of the app's revoked default connection: the address the sign-in
	 * stored against the address the site keeps for that connection's identity, by the account's email key
	 * ({@see Google_Account::email_key()}). False whenever either side is not known.
	 *
	 * @param callable|null $signed_in_address Returns the address the sign-in is for.
	 *
	 * @return bool
	 */
	private function is_revoked_account( ?callable $signed_in_address ): bool {
		$revoked = $this->revoked_connection();
		if ( null === $revoked || null === $signed_in_address ) {
			return false;
		}
		$kept = External_User::from_fields( $revoked->metadata() )->label();
		try {
			$account   = Google_Account::for_identity( (string) $revoked->identity_id(), '' !== $kept ? $kept : (string) $revoked->label() );
			$signed_in = Google_Account::for_email( (string) $signed_in_address() );
		} catch ( InvalidArgumentException $unknown ) {
			return false;
		} catch ( \Throwable $unreadable ) {
			// An address the site can't read is one it can't tell: the old take-over is cancelled first.
			return false;
		}
		return '' !== $account->email_key() && hash_equals( $account->email_key(), $signed_in->email_key() );
	}

	/**
	 * Keep the grant on file as the one a validated sign-in stored, by its own digest, while no context can be
	 * proven: what an earlier sign-in of the same grant waits for is kept. A first one waits for the operation the
	 * sign-in's start fenced ({@see before_new_consent()}), so the take-over restarts once registration settles.
	 *
	 * @since 8.3.0
	 *
	 * @return bool False when the record could not be read or saved.
	 */
	private function remember_validated_grant(): bool {
		$fingerprint = $this->context->grant_fingerprint();
		if ( null === $fingerprint ) {
			return true;
		}
		try {
			// Read before the lock: nothing inside the change may touch another option through the lock.
			$fenced = $this->fenced_operation();
			// What an earlier sign-in waits for is read from the database under the lock, so a read that did not
			// answer never blanks it, and a refresh's carry meanwhile is not written over.
			( new Locked_Option_Change() )->change(
				$this->sign_in_option(),
				static function ( $record ) use ( $fingerprint, $fenced ): array {
					$earlier = is_array( $record ) && is_string( $record['fingerprint'] ?? null ) && is_string( $record['after'] ?? null ) && hash_equals( $record['fingerprint'], $fingerprint ) ? $record : null;
					return array(
						'fingerprint' => $fingerprint,
						'after'       => null === $earlier ? $fenced : $earlier['after'],
						'at'          => time(),
					);
				},
				array()
			);
		} catch ( \RuntimeException $error ) {
			// Nothing was written; the caller says so.
			unset( $error );
			return false;
		}

		return true;
	}

	/**
	 * The app's operation while it is cancelling or cancelled, '' while it is live or there is none.
	 *
	 * @return string
	 */
	private function fenced_operation(): string {
		$operation = $this->state->operation_id( $this->slug() );
		return null === $operation || null !== $this->state->live_operation( $this->slug() ) ? '' : $operation;
	}

	/**
	 * Keep which grant the validated sign-in stored, and the old operation whose acknowledged cancellation it waits for.
	 *
	 * @param string $fingerprint The grant's context.
	 * @param string $after       The old operation, '' when nothing is waited for.
	 *
	 * @return void
	 */
	private function remember_sign_in( string $fingerprint, string $after ): void {
		automator_update_option(
			$this->sign_in_option(),
			array(
				'fingerprint' => $fingerprint,
				'after'       => $after,
				'at'          => time(),
			),
			false
		);
	}

	/**
	 * What the validated sign-in's memory is keyed by in a context: the account's when the app names it
	 * ({@see App_Account_Adoption_Context::sign_in_identity()}), else the grant's fingerprint.
	 *
	 * @param array $context A context.
	 *
	 * @return string
	 */
	private static function sign_in_key( array $context ): string {
		return is_string( $context['sign_in'] ?? null ) ? $context['sign_in'] : $context['fingerprint'];
	}

	/**
	 * When a validated sign-in stored the grant the site holds now, as a unix time; 0 when no sign-in the site
	 * remembers stored it (a grant from before this was kept, or one a removal forgot). The route compares it with
	 * when the app's default connection was revoked ({@see App_Platform_Route::is_revoked()}): a grant signed in
	 * after the revocation is not the grant the vendor refused.
	 *
	 * @since 8.3.0
	 *
	 * @return int
	 */
	public function signed_in_at(): int {
		try {
			$context     = ( $this->read )( true );
			$fingerprint = null === $context ? $this->context->grant_fingerprint() : self::sign_in_key( $context );
		} catch ( \Throwable $error ) {
			return 0;
		}
		$sign_in = null === $fingerprint ? null : $this->sign_in_for( $fingerprint );
		return null !== $sign_in && is_int( $sign_in['at'] ?? null ) ? $sign_in['at'] : 0;
	}

	/**
	 * What the last validated sign-in stored, while its grant is the context's.
	 *
	 * @param string $fingerprint The current context.
	 *
	 * @return array{fingerprint: string, after: string}|null
	 */
	private function sign_in_for( string $fingerprint ): ?array {
		$sign_in = automator_get_option( $this->sign_in_option(), array() );
		if ( ! is_array( $sign_in ) || ! is_string( $sign_in['fingerprint'] ?? null ) || ! is_string( $sign_in['after'] ?? null ) ) {
			return null;
		}
		return hash_equals( $sign_in['fingerprint'], $fingerprint ) ? $sign_in : null;
	}

	/**
	 * A validated sign-in that waited for the old take-over's cancellation takes its grant over once the platform
	 * acknowledged it: the sign-in asked for exactly this grant, after exactly that operation, so it restarts once.
	 *
	 * @param array $context The current context.
	 *
	 * @return void
	 */
	private function restart_for_sign_in( array $context ): void {
		$sign_in = $this->sign_in_for( self::sign_in_key( $context ) );
		if ( null !== $sign_in && '' !== $sign_in['after'] ) {
			$this->state->restart( $this->slug(), $sign_in['after'], $context['fingerprint'] );
		}
	}

	/**
	 * Why the triggers cannot use the connected account, as the sentence the site owner reads; '' while nothing the
	 * platform decided rules it out: the local-site sentence after 409 SITE_IS_LOCAL; for a grant a validated sign-in
	 * gave, that the triggers aren't available yet after any other stop; otherwise a new sign-in after a stop the app
	 * says only that can help. A wait says nothing. Read from the journal for the current credential, never
	 * from the display status, which the next attempt rewrites; a journal that cannot be read decides nothing.
	 *
	 * @return string Escaped for HTML.
	 */
	public function refusal(): string {
		try {
			$context = ( $this->read )( true );
			$reason  = null === $context ? null : $this->state->stop_reason( $this->slug(), $context['fingerprint'] );
		} catch ( \RuntimeException $error ) {
			return '';
		}
		if ( 'site_is_local' === $reason ) {
			return Platform_Failure_Message::local_site()->text();
		}
		if ( null !== $reason && null !== $this->sign_in_for( self::sign_in_key( $context ) ) ) {
			// The owner just signed in to give this grant: asking again would loop.
			return $this->not_available();
		}
		if ( ! in_array( $reason, $this->sign_in_needed(), true ) ) {
			return '';
		}
		return $this->sign_in_again();
	}

	/**
	 * What the page says while the take-over still waits: once the quick rungs (1, 5, 15 minutes) are used up, that the
	 * account is still being prepared, never a sign-in. '' on the quick rungs, once settled, after a final answer, while
	 * the take-over is off, while nothing is owed (the listing closed, or the take-over parked until it reads open), and
	 * while the platform's last 424 was for another OAuth client's grant, which time never fixes, or for the vendor
	 * refusing the platform's address, which the app's page tells ({@see waits_for_vendor_address()}).
	 *
	 * @return string Escaped for HTML.
	 */
	public function waiting(): string {
		if ( ! $this->owed->is_overdue() || in_array( $this->waits_for(), array( 'silent', 'address' ), true ) || '' !== $this->refusal() ) {
			return '';
		}
		return $this->still_preparing();
	}

	/**
	 * What turning triggers on says while the platform hasn't opened the take-over for this license: the listing reads
	 * it closed or lists no take-over, or the platform's last 424 parked it until the listing reads open or named
	 * another OAuth client's grant; or the take-over is off on this site, or the site holds no grant with a refresh
	 * token to take over. Nothing the owner does helps and the site can't know when it opens, so neither "try again
	 * in a few minutes" nor "sign in again" would be true. A lapsed license says to renew. '' otherwise.
	 *
	 * @since 8.3.0
	 *
	 * @return string Escaped for HTML.
	 */
	public function not_open(): string {
		if ( ! $this->has_credentials() ) {
			// No grant with a refresh token to take over: a new sign-in doesn't change that (the lead, 2026-11-21:
			// nobody is asked to sign in again).
			return $this->not_available();
		}
		if ( 'lapsed' === $this->waits_for() ) {
			return sprintf(
				/* translators: %s: The app's name, such as Google Sheets. */
				esc_html_x( "Your license isn't active. Renew it to turn on %s triggers.", 'Account take-over', 'uncanny-automator' ),
				esc_html( $this->app_name() )
			);
		}
		$listing = ( $this->listing )();
		if ( Capability_Discovery::ADOPTION_CLOSED !== $listing && Capability_Discovery::ADOPTION_NONE !== $listing && '' === $this->waits_for() ) {
			return '';
		}

		return $this->not_available();
	}

	/**
	 * Triggers can't be turned on here yet, and nothing the owner does changes that.
	 *
	 * @since 8.3.0
	 *
	 * @return string Escaped for HTML.
	 */
	private function not_available(): string {
		return sprintf(
			/* translators: %1$s: The app's name, such as Google Sheets. */
			esc_html_x( "%1\$s triggers aren't available right now, but your %1\$s actions keep working. Please try again shortly.", 'Account take-over', 'uncanny-automator' ),
			esc_html( $this->app_name() )
		);
	}

	/**
	 * Whether a take-over's cancellation is still owed: the connection it adopted is on its way out, and no sign-in
	 * may use it.
	 *
	 * @return bool
	 */
	public function is_cancelling(): bool {
		return null !== $this->state->cancellation( $this->slug() );
	}

	/**
	 * The platform's own sign-in gave the app its connection on a site that holds the `/v2` grant (the sign-in a
	 * refused take-over offers, seen live on gso-s2, 2026-11-21): that connection is the take-over's from now on, as
	 * an adopted one is, so the route sends the app's calls to `/v3`, the page stops saying to sign in again, and the
	 * old token retires by its own rule. An owed cancellation of the refused operation is finished first; a record
	 * that can't take it changes nothing.
	 *
	 * @since 8.3.0
	 *
	 * @param string $connection_id The connection the sign-in gave.
	 *
	 * @return bool Whether the take-over now holds it.
	 */
	public function after_platform_sign_in( string $connection_id ): bool {
		if ( '' === $connection_id ) {
			return false;
		}
		$context = ( $this->read )( true );
		if ( null === $context ) {
			return false;
		}
		if ( null !== $this->state->cancellation( $this->slug() ) && ! $this->finish_cancellation() ) {
			return false;
		}
		$fingerprint = $context['fingerprint'];
		$operation   = $this->state->operation( $this->slug(), $fingerprint );
		if ( null === $operation ) {
			$current   = $this->state->operation_id( $this->slug() );
			$operation = null === $current ? null : $this->state->restart( $this->slug(), $current, $fingerprint );
		}
		if ( null === $operation || ! $this->state->confirm( $this->slug(), $operation, $fingerprint, $connection_id ) ) {
			return false;
		}
		$this->wait_for( '' );
		$this->status( 'adopted' );
		$this->owed->settle();
		$this->bind_field_labels( $connection_id );
		$this->announce_adopted();
		return true;
	}

	/**
	 * Give the confirmed connection the field names the site's reads kept before it held one: the same account.
	 * A binding the database refused leaves those names where they are; the connection's own reads name its fields.
	 *
	 * @param string $connection_id The confirmed connection.
	 *
	 * @return void
	 */
	private function bind_field_labels( string $connection_id ): void {
		if ( '' === $connection_id ) {
			return;
		}
		automator_vendor_field_labels()->adopt( $this->slug(), $connection_id );
	}

	/**
	 * The id of the connection the take-over confirmed, '' when it confirmed none. Known from the moment the
	 * platform answers, before the connection sync stores the connection's row, so {@see announce_adopted()} can
	 * read it where {@see connection()} still finds no row.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function confirmed_connection_id(): string {
		$context = ( $this->read )( true );
		$id      = null === $context ? null : $this->state->connection( $this->slug(), $context['fingerprint'] );

		return null === $id ? '' : $id;
	}

	/**
	 * {@see confirmed_connection_id()}, for a caller that must not take an unreadable store for no take-over: a
	 * disconnect, which removes the site's credentials after it.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 *
	 * @throws \RuntimeException When the site's stored state or the take-over's state can't be read.
	 */
	public function strict_confirmed_connection_id(): string {
		$context = $this->custom_read ? ( $this->read )( true ) : $this->context->read_strictly( true );
		$id      = null === $context ? null : $this->state->connection( $this->slug(), $context['fingerprint'] );

		return null === $id ? '' : $id;
	}

	/**
	 * The confirmed take-over's connection: active, signed, `/v3` and filed under the app's slug. Never an unrelated
	 * default row.
	 *
	 * @return Connection|null
	 */
	public function connection(): ?Connection {
		$context  = ( $this->read )( true );
		$id       = null === $context ? null : $this->state->connection( $this->slug(), $context['fingerprint'] );
		$registry = automator_connection_registry();
		$row      = null === $id || null === $registry ? null : $registry->get_by_connection_id( $id );
		return null !== $row && $this->slug() === $row->integration() && $row->is_active()
			&& Connection::PLATFORM_VERSION_V3 === $row->platform_version() && ! empty( $row->identity_id() ) && ! empty( $row->connection_signature() ) ? $row : null;
	}

	/**
	 * The reason an answer stops the operation with; null keeps it going. Given to the workflow, so the journal and
	 * this class read an answer the same way.
	 *
	 * @param Adopt_Result $result The answer.
	 *
	 * @return string|null
	 */
	protected function stop_reason( Adopt_Result $result ): ?string {
		if ( 409 === $result->http_status() && 'SITE_IS_LOCAL' === $result->error_type() ) {
			return 'site_is_local';
		}
		if ( $this->is_malformed( $result ) ) {
			return null;
		}
		return $result->is_refusal() || Adopt_Result::OUTCOME_RECONNECT_REQUIRED === $result->outcome() ? $result->outcome() : null;
	}

	/**
	 * The attempt, when it is due.
	 *
	 * @param int|null $timeout_seconds Seconds the request may take; null takes the transport's default.
	 *
	 * @return void
	 */
	private function attempt_due( ?int $timeout_seconds ): void {
		if ( ! $this->owed->is_due() ) {
			return;
		}
		try {
			if ( null !== $this->state->cancellation( $this->slug() ) && ! $this->finish_cancellation() ) {
				$this->owed->failed();
				return;
			}
			if ( ! $this->has_credentials() ) {
				$this->owed->settle();
				return;
			}
			// The take-over stops on a fingerprint the journal does not know: never run it past a rebind that did not finish.
			if ( ! $this->retry_owed_rebinds() ) {
				$this->owed->failed();
				return;
			}
			$context = ( $this->read )( true );
			if ( null !== $context && null !== $this->state->connection( $this->slug(), $context['fingerprint'] ) ) {
				( $this->sync )();
				$this->status( 'adopted' );
				$this->owed->settle();
				return;
			}
			if ( ! $this->may_attempt() ) {
				// Nothing is owed until a capability refresh reads the take-over open ({@see on_adoption_open()}).
				$this->owed->settle();
				return;
			}
			if ( null === $context ) {
				$this->status( 'waiting_for_connection' );
				$this->owed->failed();
				return;
			}
			$this->restart_for_sign_in( $context );
			$this->settle_answer( $this->adopt( $context, $timeout_seconds ), self::sign_in_key( $context ) );
		} catch ( \Throwable $error ) {
			// Neither exception text nor credentials belong in a log or a status option.
			$this->status( 'pending' );
			$this->owed->failed();
		}
	}

	/**
	 * Send the take-over for this context, while it stays this site's current one.
	 *
	 * @param array    $context         The context it was read with.
	 * @param int|null $timeout_seconds Seconds the request may take.
	 *
	 * @return Adopt_Result
	 */
	private function adopt( array $context, ?int $timeout_seconds ): Adopt_Result {
		return $this->workflow->attempt(
			$this->slug(),
			$context['credentials'],
			$context['fingerprint'],
			'',
			function () use ( $context ): bool {
				$current = ( $this->read )( true );
				return null !== $current && hash_equals( $context['fingerprint'], $current['fingerprint'] );
			},
			$timeout_seconds
		);
	}

	/**
	 * What the answer leaves owed: nothing once adopted or stopped (but the stop's cancellation), nothing while parked
	 * until the listing reads open, the next rung or the answer's own wait otherwise.
	 *
	 * @param Adopt_Result $result      The answer.
	 * @param string       $fingerprint The context it answers.
	 *
	 * @return void
	 * @throws \Throwable When the sync cannot be asked for; the caller keeps the work owed.
	 */
	private function settle_answer( Adopt_Result $result, string $fingerprint ): void {
		if ( Adopt_Result::OUTCOME_ADOPTED === $result->outcome() ) {
			$this->wait_for( '' );
			( $this->sync )();
			$this->status( 'adopted' );
			$this->owed->settle();
			$this->bind_field_labels( $this->confirmed_connection_id() );
			$this->announce_adopted();
			return;
		}
		$reason = $this->stop_reason( $result );
		if ( null !== $reason ) {
			$this->wait_for( '' );
			$this->status( $this->stopped_status( $reason, $fingerprint ) );
			$this->owed->settle();
			if ( null !== $this->state->cancellation( $this->slug() ) ) {
				$this->owed->owe();
			}
			return;
		}
		if ( $result->waits_for_listing() ) {
			// Time changes nothing: parked, with nothing owed or scheduled, until a capability refresh reads the
			// take-over open ({@see on_adoption_open()}).
			$this->wait_for( $result->is_license_lapsed() ? 'lapsed' : 'listing' );
			$this->status( 'pending' );
			$this->owed->settle();
			return;
		}
		if ( $this->is_malformed( $result ) ) {
			// The site's own bug, never the customer's grant; never the body, which holds the credential.
			automator_log( $this->app_name() . ': the platform refused the take-over request as malformed (400 VALIDATION_ERROR). It is tried again on the retry ladder.', $this->app_name(), true );
		}
		// Every other answer is a wait, a 424 always: the ladder's rung, or the wait the answer named. Another OAuth
		// client's grant is never fixed by time, yet stays a 424 on purpose: retried the same, with nothing said. A
		// vendor refusing the platform's address is retried the same while the app's page says what the owner does.
		$this->wait_for( $this->wait_of( $result ) );
		$this->status( 'pending' );
		$this->owed->failed( $result->retry_after() );
	}

	/**
	 * What a 424 on the ladder waits for ({@see wait_option()}).
	 *
	 * @since 8.3.0
	 *
	 * @param Adopt_Result $result The answer.
	 *
	 * @return string 'silent', 'address', or '' for time.
	 */
	private function wait_of( Adopt_Result $result ): string {
		if ( $result->is_another_clients_credential() ) {
			return 'silent';
		}

		return $result->is_vendor_address_refused() ? 'address' : '';
	}

	/**
	 * Whether the platform's last answer to the take-over was the vendor refusing the platform's address: the app's page
	 * tells the owner to allow the platform's addresses at the vendor, or to turn the blocking off.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function waits_for_vendor_address(): bool {
		return 'address' === $this->waits_for();
	}

	/**
	 * The display status of a stop: a local site; not available, for a grant a validated sign-in gave, so no notice
	 * asks to sign in again; otherwise reconnect required.
	 *
	 * @param string $reason      The stop's reason.
	 * @param string $fingerprint The context it stopped.
	 *
	 * @return string
	 */
	private function stopped_status( string $reason, string $fingerprint ): string {
		if ( 'site_is_local' === $reason ) {
			return 'site_is_local';
		}
		return null !== $this->sign_in_for( $fingerprint ) ? 'not_available' : 'reconnect_required';
	}

	/**
	 * Whether the platform may be asked for the take-over: its listing reads the take-over open, and no 424 parked it
	 * until the listing reads open. Closed, no take-over for the app (`null`), or a listing not read yet asks nothing.
	 *
	 * @return bool
	 */
	private function may_attempt(): bool {
		$listing = ( $this->listing )();
		return Capability_Discovery::ADOPTION_OPEN === $listing && ! $this->is_parked();
	}

	/**
	 * What the platform's last 424 said the take-over waits for ({@see wait_option()}).
	 *
	 * @return string 'listing', 'lapsed', 'silent', 'address', or '' for any other wait.
	 */
	private function waits_for(): string {
		$wait = automator_get_option( $this->wait_option(), '' );
		return in_array( $wait, array( 'listing', 'lapsed', 'silent', 'address' ), true ) ? $wait : '';
	}

	/**
	 * Whether the take-over is parked until the listing reads it open.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	private function is_parked(): bool {
		return in_array( $this->waits_for(), array( 'listing', 'lapsed' ), true );
	}

	/**
	 * Keep what the take-over waits for; '' forgets it.
	 *
	 * @param string $wait 'listing', 'lapsed', 'silent', 'address' or ''.
	 *
	 * @return void
	 */
	private function wait_for( string $wait ): void {
		if ( '' === $wait ) {
			automator_delete_option( $this->wait_option() );
			return;
		}
		automator_update_option( $this->wait_option(), $wait, false );
	}

	/**
	 * A 400 VALIDATION_ERROR: the request was malformed, which is the site's bug and says nothing of the grant.
	 *
	 * @param Adopt_Result $result The answer.
	 *
	 * @return bool
	 */
	private function is_malformed( Adopt_Result $result ): bool {
		return 400 === $result->http_status() && 'VALIDATION_ERROR' === $result->error_type();
	}

	/**
	 * A take-over this request confirmed has no row until connection sync runs, which it otherwise does on its own
	 * event: run it now. A sync that fails stays owed and runs then.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	protected function sync_adopted_now(): void {
		try {
			$context = ( $this->read )( true );
			if ( null === $context || null === $this->state->connection( $this->slug(), $context['fingerprint'] ) || null !== $this->connection() ) {
				return;
			}
			( $this->sync_now )();
		} catch ( \Throwable $error ) {
			// The owed sync runs on its own event; nothing here names the account.
			return;
		}
	}

	/**
	 * One remote attempt at the owed cancellation, on a registered site. It is settled only once the platform fenced
	 * the operation and the connection that operation confirmed is no longer attached to this site, or active here
	 * once the platform detached it.
	 *
	 * @return bool
	 */
	private function finish_cancellation(): bool {
		return null !== ( $this->read )( false ) && $this->workflow->retry_cancellation( $this->slug(), $this->settle_connection() );
	}

	/**
	 * The site's side of an acknowledged cancellation, for the connection the fenced operation confirmed and no other
	 * ({@see Account_Adoption_Workflow::retry_cancellation()}): never the app's default, which can be another Google
	 * login's, or a connection a newer sign-in made.
	 *
	 * @return callable( bool, string ): bool
	 */
	private function settle_connection(): callable {
		return function ( bool $detached, string $connection_id ): bool {
			return $detached ? $this->retire_detached_connection( $connection_id ) : $this->end_fenced_connection( $connection_id );
		};
	}

	/**
	 * The platform detached the adopted connection: retire its local row the way connection sync retires a row the
	 * platform no longer holds ({@see Connection_Registry::mark_not_on_platform()}), so it stops resolving and tells
	 * the site owner to connect again. A later sync that lists the connection active again brings the row back. An
	 * operation whose answer the site never confirmed names no row: the platform's list says which row is its
	 * connection, so a connection sync is owed.
	 *
	 * @param string $connection_id The connection the fenced intent had confirmed, '' when none.
	 *
	 * @return bool True when no active row is left for it; false, and the cancellation stays owed, when the registry
	 *              could not be read.
	 */
	private function retire_detached_connection( string $connection_id ): bool {
		try {
			if ( '' === $connection_id ) {
				( $this->sync )();
				return true;
			}
			$registry = automator_connection_registry();
			$row      = null === $registry ? null : $registry->read_by_connection_id( $connection_id );
		} catch ( \Throwable $error ) {
			// An unreadable registry, or a sync that can't be owed, decides nothing: the cancellation stays owed.
			return false;
		}
		return null === $row || ! $row->is_active() || $registry->mark_not_on_platform( $row->id() );
	}

	/**
	 * The platform left the connection the fenced operation confirmed attached: end exactly that connection the way
	 * every `/v3` connection ends, `DELETE /app/v1/connections/{id}`, with the local row removed once the platform
	 * confirms. An operation that confirmed none (the take-over never completed here, or the platform refused it) has
	 * nothing of this site's to end: a default row is never assumed to be the take-over's. A row this copy inherited
	 * is only removed here ({@see Disconnect_Service::disconnect()}).
	 *
	 * @param string $connection_id The connection the fenced intent had confirmed, '' when none.
	 *
	 * @return bool True when that connection is no longer attached.
	 */
	private function end_fenced_connection( string $connection_id ): bool {
		if ( '' === $connection_id ) {
			return true;
		}
		try {
			$service = automator_disconnect_service();
			$result  = null === $service ? null : $service->disconnect( $connection_id );
		} catch ( \Throwable $error ) {
			// An unreadable registry decides nothing: the cancellation stays owed.
			return false;
		}
		return null !== $result && ! $result->is_failure();
	}

	/**
	 * Display only; never read for a decision.
	 *
	 * @param string $value The status.
	 *
	 * @return void
	 */
	private function status( string $value ): void {
		automator_update_option( $this->status_option(), $value, false );
	}

	/**
	 * A disconnected site, or a grant the take-over route cannot take, owes no take-over; an existing cancellation is
	 * still processed first.
	 *
	 * @return bool
	 */
	private function has_credentials(): bool {
		return array() !== $this->context->credentials( automator_get_option( $this->context->grant_option(), array(), true ) );
	}
}
