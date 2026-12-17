<?php
/** Reconcile one durable account adoption with the platform. @package Uncanny_Automator */
declare(strict_types=1);

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration\Reverification_Ledger;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Account_Adoption_Store;

/**
 * One bounded HTTP attempt. Scheduling, current-context reads and connection
 * sync belong to the integration caller; this class never changes credentials.
 *
 * @since 8.3.0
 */
final class Account_Adoption_Workflow {

	private Account_Adoption_Store $state;
	private Platform_Connections_Api $api;

	/** @var callable( Adopt_Result ): ?string */
	private $stop_reason;

	/** @var callable(): void */
	private $registration_changed;

	/**
	 * Dependencies are explicit: no network or persistence happens during construction.
	 *
	 * @param Account_Adoption_Store   $state       The journal.
	 * @param Platform_Connections_Api $api         The platform's connection routes.
	 * @param callable|null            $stop_reason Given an answer, the reason it stops the operation with, or null to keep the operation going;
	 *                                              for an app whose contract reads an answer differently. Default: a refusal or reconnect_required stops it, with its outcome.
	 * @param callable|null            $registration_changed Asks the site to re-register when a cancel answered that its registration changed
	 *                                                       ({@see Adoption_Cancel_Result::is_registration_changed()}). Default: the
	 *                                                       re-verification ledger's request, which the next registration check acts on.
	 */
	public function __construct( Account_Adoption_Store $state, Platform_Connections_Api $api, ?callable $stop_reason = null, ?callable $registration_changed = null ) {
		$this->state                = $state;
		$this->api                  = $api;
		$this->stop_reason          = $stop_reason ?? static function ( Adopt_Result $result ): ?string {
			return $result->is_refusal() || Adopt_Result::OUTCOME_RECONNECT_REQUIRED === $result->outcome() ? $result->outcome() : null;
		};
		$this->registration_changed = $registration_changed ?? static function (): void {
			( new Reverification_Ledger() )->request_reverification( 'CONFLICT' );
		};
	}

	/**
	 * Attempt the original operation while the site's current context still matches.
	 *
	 * The predicate must reread the current site, license, credential and local
	 * intent. A captured boolean cannot detect a change while HTTP is in flight.
	 * An adopted answer is durably confirmed before it is returned; the caller
	 * then requests the existing connection sync rather than creating registry rows.
	 * A terminal answer, as the stop rule reads it, stops the operation and the
	 * stop keeps the rule's reason, by default the answer's outcome
	 * ({@see Account_Adoption_Store::stop_reason()}), so the caller can say
	 * why; a context that changed meanwhile stops it with no reason.
	 * A stale answer renews the operation, so the caller's next attempt sends a
	 * new UUID and a new Idempotency-Key. A caller with a deadline (a request
	 * that must answer soon) bounds the HTTP attempt; a lost answer is retried
	 * under the same operation.
	 *
	 * @param int|null $timeout_seconds Seconds the adoption request may take; null takes the transport's default.
	 */
	public function attempt( string $app, array $credentials, string $fingerprint, string $label, callable $is_current, ?int $timeout_seconds = null ): Adopt_Result {
		if ( true !== $is_current() ) {
			return $this->stopped();
		}
		$operation = $this->state->operation( $app, $fingerprint );
		if ( null === $operation ) {
			return $this->stopped();
		}
		$result = $this->api->adopt( $app, $credentials, $label, 'account-adopt-' . $operation, $operation, $timeout_seconds );
		if ( true !== $is_current() ) {
			$this->state->stop( $app, $operation, $fingerprint );
			return $this->stopped();
		}
		$reason = ( $this->stop_reason )( $result );
		if ( null !== $reason ) {
			$this->state->stop( $app, $operation, $fingerprint, $reason );
			return $result;
		}
		if ( Adopt_Result::OUTCOME_STALE === $result->outcome() ) {
			$this->state->renew( $app, $operation, $fingerprint );
			return $result;
		}
		$connection = $result->connection();
		if ( null !== $connection && ! $this->state->confirm( $app, $operation, $fingerprint, $connection->connection_id() ) ) {
			return $this->stopped();
		}
		return $result;
	}

	/**
	 * Persist the disconnect fence first. A lost answer stays owed in the journal.
	 *
	 * @param string                         $app        The app.
	 * @param callable( bool, string ): bool $connection Settles the site's side of the adoption's connection ({@see retry_cancellation()}).
	 */
	public function cancel( string $app, callable $connection ): bool {
		$this->state->cancel( $app );
		return $this->retry_cancellation( $app, $connection );
	}

	/**
	 * Cancel for a caller that must change nothing when the platform does not cancel (a Reconnect, which stops then):
	 * the fence is persisted first and the cancellation sent, as {@see cancel()} does. When the platform answers that
	 * it applied nothing ({@see Adoption_Cancel_Result::is_refused()}), nothing needs the fence, so the fence this
	 * call set is lifted and nothing is owed, but only once every request sent for the operation was refused: a
	 * refusal says nothing of another request (a second Reconnect) the platform did not answer, which may have
	 * applied it. When it answers that the site's registration changed
	 * ({@see Adoption_Cancel_Result::is_registration_changed()}) the earlier state is not restored: the site
	 * re-registers and the cancellation stays owed. With any other answer the platform may have applied it, so it
	 * stays owed, and so does a cancellation owed before this call.
	 *
	 * @since 8.3.0
	 *
	 * @param string                         $app        The app.
	 * @param callable( bool, string ): bool $connection Settles the site's side of the adoption's connection ({@see retry_cancellation()}).
	 *
	 * @return bool True once the cancellation is acknowledged and settled.
	 */
	public function cancel_or_keep( string $app, callable $connection ): bool {
		// A cancellation owed before this call may have been applied by an attempt nobody answered: never lifted here.
		$fences_now = null !== $this->state->live_operation( $app );
		$this->state->cancel( $app );
		$answer = $this->send_cancellation( $app, $connection, $fences_now );
		return true === $answer;
	}

	/**
	 * A scheduler may retry cancellation; it may never start a fresh adoption.
	 *
	 * The platform's acknowledgement fences the operation; whether it detached
	 * the connection the adoption produced is a separate fact. Once it is
	 * acknowledged, `$connection` brings the site's side in line with that
	 * fact, for the connection the fenced operation had confirmed, read before
	 * the request goes out ('' when it confirmed none): given `true`, it
	 * retires that local row; given `false` (the adoption never completed, or
	 * the platform left the connection attached), it ends that connection and
	 * no other. The local fence settles only once it returns true, so a step
	 * that could not finish keeps the cancellation owed and the next retry asks
	 * the platform again: a repeated cancel reaches the operation's current
	 * fence and never detaches twice.
	 *
	 * An answer that arrives once the operation is no longer the one owed (another
	 * request settled it, and a new sign-in may have started a newer operation and
	 * connection since) settles nothing here and touches no connection: it is a
	 * late answer about an operation already closed.
	 *
	 * @param string                         $app        The app.
	 * @param callable( bool, string ): bool $connection Receives whether the platform detached the connection, and the connection the fenced intent had confirmed; true once nothing of it is left attached or active here.
	 */
	public function retry_cancellation( string $app, callable $connection ): bool {
		return true === $this->send_cancellation( $app, $connection );
	}

	/**
	 * One cancellation request for the operation owed, settled only while it is still the one owed.
	 *
	 * @param string                         $app               The app.
	 * @param callable( bool, string ): bool $connection        Settles the site's side ({@see retry_cancellation()}).
	 * @param bool                           $reopen_on_refusal Whether a refusal may lift the fence ({@see cancel_or_keep()}).
	 *
	 * @return true|Adoption_Cancel_Result True once nothing is owed for the operation; else the answer that left it owed.
	 */
	private function send_cancellation( string $app, callable $connection, bool $reopen_on_refusal = false ) {
		$operation = $this->state->cancellation( $app );
		if ( null === $operation ) {
			return true;
		}
		$fenced = (string) $this->state->fenced_connection( $app );
		$this->state->note_cancel_sent( $app, $operation );
		$answer = $this->api->cancel_adoption( $app, $operation );
		if ( $answer->is_refused() ) {
			// This request wrote nothing; another request for the same operation may have. The operation reopens only
			// for a caller that set the fence now, once every request sent for it was refused.
			$this->state->note_cancel_refused( $app, $operation, $reopen_on_refusal );
		}
		if ( $answer->is_registration_changed() ) {
			// The operation belongs to the registration the platform no longer holds for this site: once the site
			// re-registered, the cancellation still owed is sent again.
			( $this->registration_changed )();
		}
		if ( ! $answer->is_acknowledged() ) {
			return $answer;
		}
		if ( $operation !== $this->state->cancellation( $app ) ) {
			// A late answer: the operation was settled meanwhile. Only a newer cancellation can be owed now.
			return null === $this->state->cancellation( $app ) ? true : $answer;
		}
		if ( true !== $connection( $answer->connection_detached(), $fenced ) ) {
			return $answer;
		}
		return $this->state->acknowledge_cancel( $app, $operation ) ? true : $answer;
	}

	/** The local intent ended; this is not a verdict that the vendor credential is invalid. */
	private function stopped(): Adopt_Result {
		return Adopt_Result::not_adopted( Adopt_Result::OUTCOME_RECONNECT_REQUIRED, 0 );
	}
}
