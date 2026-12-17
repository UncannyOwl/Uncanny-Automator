<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration;

use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration_Challenge;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration_Status;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Site_Credentials_Store;

/**
 * Redeems a registration attempt the platform accepted with a 202. Polls
 * register/complete on the attempt's ladder and reads the answer: the secret (stored
 * before the attempt is cleared), a refusal that ends the attempt, an attempt the
 * platform superseded, or one that was never proven.
 *
 * @internal Collaborator of {@see \Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Site_Registration::__construct()}; not part of the plugin's API.
 *
 * @since 8.0.0
 */
final class Completion_Poll {

	/**
	 * @var Site_Credentials_Store
	 */
	private $store;

	/**
	 * Typed as object so any collaborator with a matching `post()` method can be
	 * injected for tests.
	 *
	 * @var object
	 */
	private $http;

	/**
	 * @var Registration_Challenge
	 */
	private $challenge;

	/**
	 * @var Registration_Wire
	 */
	private $wire;

	/**
	 * @var Registration_Recorder
	 */
	private $recorder;

	/**
	 * @var Registration_Backoff
	 */
	private $backoff;

	/**
	 * @var Registration_Outcomes
	 */
	private $outcomes;

	/**
	 * @var Reverification_Ledger
	 */
	private $ledger;

	/**
	 * @var Completion_Schedule
	 */
	private $schedule;

	/**
	 * Which door the next attempt gives the platform, chosen when one ends
	 * unproven ({@see abandon_attempt()}).
	 *
	 * @var Registration_Door
	 */
	private $door;

	/**
	 * @param Site_Credentials_Store $store     Holds the secret the redeemed attempt stores.
	 * @param object                 $http      Collaborator with a `post(string, array, array): array` shape.
	 * @param Registration_Challenge $challenge The attempt on file and its proofs.
	 * @param Registration_Wire      $wire      Where the completion goes and what it says.
	 * @param Registration_Recorder  $recorder  Accepts the registration the completion answers with.
	 * @param Registration_Backoff   $backoff   The pause between attempts.
	 * @param Registration_Outcomes  $outcomes  How attempts ended.
	 * @param Reverification_Ledger  $ledger    Marks a superseded attempt.
	 * @param Completion_Schedule    $schedule  The cron event that finishes a pending attempt.
	 * @param Registration_Door|null $door      Which door the platform reaches this site through; the wire's addresses are of it.
	 */
	public function __construct(
		Site_Credentials_Store $store,
		object $http,
		Registration_Challenge $challenge,
		Registration_Wire $wire,
		Registration_Recorder $recorder,
		Registration_Backoff $backoff,
		Registration_Outcomes $outcomes,
		Reverification_Ledger $ledger,
		Completion_Schedule $schedule,
		?Registration_Door $door = null
	) {

		$this->store     = $store;
		$this->http      = $http;
		$this->challenge = $challenge;
		$this->wire      = $wire;
		$this->recorder  = $recorder;
		$this->backoff   = $backoff;
		$this->outcomes  = $outcomes;
		$this->ledger    = $ledger;
		$this->schedule  = $schedule;
		$this->door      = $door ?? new Registration_Door( $store );
	}

	/**
	 * C1 — redeem a proven attempt (a first registration or a recovery) for the
	 * winning signing secret. Runs on the register_if_needed tick AFTER the
	 * register answered 202: signs the domain-separated completion proof with
	 * the stored attempt secret and POSTs it to /sites/register/complete.
	 * Classified on (statusCode, error.type) — wire contract W3:
	 *
	 *  - 200 → store the secret + clear the attempt (registered). A recovery
	 *          (`recovered: true`) or a move (`migrated: true`, L199) carries
	 *          the existing site_uuid and a new secret that replaces the one
	 *          on file.
	 *  - 401 VERIFICATION_ERROR / 404 → the completion proof failed, or the
	 *          attempt is unknown, expired or bound elsewhere. Can never become
	 *          a 200 — abandon the attempt on the ten-minute window
	 *          ({@see abandon_attempt()}). A 404 after an earlier completion
	 *          for the same attempt also owes a recovery register
	 *          ({@see Reverification_Ledger::mark_recovery_owed()}): that
	 *          completion may have landed and its secret was never received.
	 *  - 410 → the secret this attempt set out to replace changed, or a row
	 *          appeared this attempt did not create. Can never become a 200,
	 *          but a fresh register now turns into a recovery — retire the
	 *          attempt and mark it superseded: the first supersession
	 *          re-registers after the short window, a repeat with no
	 *          registration succeeding in between after the ten-minute one, and
	 *          neither shortens a window that already stands
	 *          ({@see retire_superseded_attempt()}).
	 *  - anything else → transient: 425 (not yet proven), the license
	 *          middleware's 401 (a license problem or its throttle, with
	 *          Retry-After), 429, 5xx, a transport error or a non-envelope
	 *          body (status 0). Keep the attempt — the recovery credential —
	 *          and poll again when the ladder and Retry-After allow; the
	 *          attempt's own expiry still bounds it.
	 *
	 * @param array{attempt_id: string, attempt_secret: string} $attempt Pending attempt.
	 *
	 * @return bool True when the secret was redeemed, false while pending / abandoned.
	 */
	public function complete_challenge( array $attempt ): bool {

		$completed = $this->poll_completion( $attempt );

		// Whichever exit the poll took — redeemed, abandoned, or pushed to the
		// next ladder rung — the self-driving cron follows the attempt from
		// this one seam, so no branch can forget it.
		$this->schedule->sync();

		return $completed;
	}

	/**
	 * The completion poll itself. Split from {@see complete_challenge()} only so
	 * the cron bookkeeping has a single seam.
	 *
	 * @param array{attempt_id: string, attempt_secret: string} $attempt Pending attempt.
	 *
	 * @return bool True when the secret was redeemed, false while pending / abandoned.
	 */
	private function poll_completion( array $attempt ): bool {

		$nonce   = bin2hex( random_bytes( 16 ) );
		$headers = $this->wire->headers();

		$headers['X-Automator-Signature'] = 'v1=' . $this->challenge->sign_completion(
			$attempt['attempt_secret'],
			$attempt['attempt_id'],
			$nonce
		);

		// From here the platform may complete the attempt whatever we read
		// back; a move must not be cancelled until an answer says it did not
		// ({@see \Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Site_Registration::can_cancel_move()}).
		$sent_before = false;
		if ( ! $this->challenge->mark_completion_sent( $attempt['attempt_id'], $sent_before ) ) {
			// Nothing would show the completion may have gone out: it is not sent, and the next tick tries again.
			return false;
		}

		$response = (array) $this->http->post(
			$this->wire->complete_url(),
			array(
				'attempt_id'       => $attempt['attempt_id'],
				'completion_nonce' => $nonce,
			),
			$headers
		);

		$answer  = new Register_Answer( $response );
		$status  = $answer->status();
		$payload = $answer->data();

		if ( 200 === $status ) {

			// A 200 is a completion ONLY if it actually carries the winning
			// secret. A non-empty-but-secretless payload is NOT success — the
			// old `array() !== $payload` test would clear the attempt and persist
			// an empty secret, destroying the recovery credential. Keep the
			// attempt and poll again (the platform's completion window is
			// idempotent, so the next tick redeems the same winner).
			$secret = isset( $payload['signing_secret'] ) ? (string) $payload['signing_secret'] : '';
			if ( '' === $secret ) {
				$this->challenge->record_poll( $attempt['attempt_id'] );
				return false;
			}

			// No clear_backoff() here: the register that started this attempt
			// already ended the wait on its 202 — except a re-verification,
			// whose ten-minute window must outlive a successful recovery
			// ({@see \Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Site_Registration::reverify()}).
			// The registration settles, so the refusal ladder starts again.

			// Persist FIRST, before anything else, and then read it back: the platform cleared its previous
			// secret when it issued this one, so every signature the site makes from here is checked against it
			// alone. The attempt is the ONLY thing that lets us repeat /complete (same answer, same secret, while
			// the attempt lives), so it must survive until the secret is durably stored. This holds for an answer
			// to an attempt that has since been replaced too: the secret is the platform's, whichever attempt won.
			$this->recorder->persist_registration( $payload, $this->wire->callback_url() );

			if ( $secret !== (string) $this->store->signing_secret() ) {
				// The write did not stick — keep the attempt so the next tick can
				// re-redeem the (idempotent) winner within the completion window.
				// Compared against the redeemed secret, not emptiness: a copy still
				// holds the secret it inherited until this write lands.
				$this->challenge->record_poll( $attempt['attempt_id'] );
				return false;
			}

			$this->backoff->forget_refusals();
			// Only the attempt this completion was sent for: a newer attempt that replaced it stays.
			$this->challenge->end_attempt( $attempt['attempt_id'] );
			return true;
		}

		if ( 410 === $status ) {
			$this->retire_superseded_attempt( $attempt['attempt_id'] );
			return false;
		}

		$type = $answer->type();
		if ( ( 400 === $status && 'VALIDATION_ERROR' === $type ) || ( 409 === $status && 'SITE_IS_LOCAL' === $type ) ) {
			if ( $answer->is_unresolved_host() && ! $this->challenge->is_move() ) {
				$this->retry_unresolved_host( $answer, $status, $attempt['attempt_id'] );
				return false;
			}

			$this->refuse_host( $answer, $status, $type, $attempt['attempt_id'] );
			return false;
		}

		// Move contract §10.4 — every other 409 is final for the attempt: for a
		// move without the secret, the old address is still a live site
		// (SITE_STILL_LIVE) or never answered clearly (OLD_ADDRESS_UNDETERMINED).
		if ( 409 === $status ) {
			$this->refuse_completion( $answer, $type, $attempt['attempt_id'] );
			return false;
		}

		if ( 404 === $status || ( 401 === $status && 'VERIFICATION_ERROR' === $answer->type() ) ) {
			// A 404 after an earlier completion for this attempt: that one may have landed with its answer lost, and
			// the platform cannot hand the secret out again. The site may hold none for a row that has one, so a
			// recovery register (a new attempt id) is owed. Owed whether or not this attempt is still on file: the
			// earlier completion landed, or it did not, whichever attempt now stands. A 404 with none sent before
			// only ends the attempt.
			// Saved and read back BEFORE the attempt ends: the attempt is the only other trace of the debt. When the
			// write does not stick the attempt stays, and the next poll finds out again.
			if ( 404 === $status && $sent_before && ! $this->ledger->mark_recovery_owed() ) {
				$this->challenge->record_poll( $attempt['attempt_id'] );
				return false;
			}

			// 404: the platform no longer knows the attempt, which expired on its side: told like an attempt that
			// aged out here.
			if ( 404 === $status ) {
				$this->abandon_unproven( $attempt['attempt_id'], '404', 404 );
				return false;
			}

			$this->abandon_attempt( $attempt['attempt_id'], (string) $status, $status );
			return false;
		}

		// The challenge of this site's own address is over without proving it:
		// no answer that follows can become a 200, so the attempt ends now
		// instead of polling until it expires.
		$progress = $answer->challenge_progress();
		if ( null !== $progress && $progress->is_over() ) {
			$this->abandon_attempt( $attempt['attempt_id'], '' !== $progress->last_outcome() ? $progress->last_outcome() : 'expired', $progress->last_http_status(), $progress );
			return false;
		}

		// 425 (not yet proven), 429, the license middleware's 401, a 5xx or no answer: the request that got it
		// wrote nothing, or nobody knows, and none of them says anything about another request: a completion
		// of this attempt can still land. The attempt stays, with its completion flag, and is repeated.
		$this->challenge->record_poll( $attempt['attempt_id'], $answer->retry_after(), $progress );

		return false;
	}

	/**
	 * L286 — register/complete answered the challenge job's refusal of this
	 * site's host. The registration's refused state: the attempt ends (it can
	 * never become a 200), and the refusal is kept with the platform's
	 * description until the site's address changes or an admin re-checks. It is
	 * the one record of a refused move too: the registration notice tells it
	 * and offers the re-check, and the site-address question waits for it — a
	 * second, generic "the move was refused" ending would only repeat it. A
	 * move's new address that does not resolve yet is held here as well; any
	 * other attempt's is retried ({@see retry_unresolved_host()}).
	 *
	 * @param Register_Answer $answer The completion answer.
	 * @param int             $status Its status.
	 * @param string          $type   Its `error.type`.
	 *
	 * @return void
	 */
	private function refuse_host( Register_Answer $answer, int $status, string $type, string $attempt_id ): void {

		if ( null === $this->challenge->end_attempt( $attempt_id ) ) {
			return;
		}

		$this->outcomes->record_host_refusal( $status, $type, $answer->description(), $answer->reason() );

		Dispatcher::action( 'automator_platform_site_register_host_refused', $answer->to_array() );
		automator_log( 'The Automator platform refused this site\'s address when it confirmed it (' . $status . ' ' . $type . '): ' . $answer->description() . ' Registration waits until the site\'s address changes.', 'Platform_Site_Registration', true );
	}

	/**
	 * register/complete answered that this site's host still had no
	 * address at the challenge's last try (`error.reason`
	 * host_does_not_resolve). A domain that just changed reaches the platform's
	 * resolver minutes later, so unlike the other host refusals this one can
	 * pass by itself: the attempt ends and the site registers again on the
	 * refusal ladder, the platform's Retry-After lengthening a rung. A move is
	 * the exception ({@see refuse_host()}): it is the admin's answer and never
	 * runs again on its own.
	 *
	 * @since 8.0.0
	 *
	 * @param Register_Answer $answer The completion answer.
	 * @param int             $status Its status.
	 *
	 * @return void
	 */
	private function retry_unresolved_host( Register_Answer $answer, int $status, string $attempt_id ): void {

		if ( null === $this->challenge->end_attempt( $attempt_id ) ) {
			return;
		}

		$this->backoff->stamp_refusal_backoff( $answer->retry_after() );
		$this->outcomes->record_unresolved_host( $answer, $this->wire->challenge_url() );

		Dispatcher::action( 'automator_platform_site_register_failed', $answer->to_array() );
		automator_log( 'The Automator platform found no address for this site\'s host at the challenge\'s last try (' . $status . ' ' . $answer->type() . ', ' . $answer->reason() . '): ' . $answer->description() . ' Registration is tried again in ' . ( $this->backoff->backoff_ends_at() - time() ) . ' seconds.', 'Platform_Site_Registration', true );
	}

	/**
	 * register/complete refused the attempt for good (a 409 other than the host
	 * refusal). The attempt ends — its id is never sent again — and a move ends
	 * with why; nothing moved. The next rung of the refusal ladder keeps any
	 * non-move register from looping; in production a move goes back to the
	 * site-address notice, whose next answer clears it.
	 *
	 * @since 8.0.0
	 *
	 * @param Register_Answer $answer The completion answer.
	 * @param string          $type   Its `error.type`.
	 *
	 * @return void
	 */
	private function refuse_completion( Register_Answer $answer, string $type, string $attempt_id ): void {

		if ( null === $this->drop_attempt( $attempt_id, $this->outcomes->move_refusal( $type ), $answer->message() ) ) {
			return;
		}

		$this->backoff->stamp_refusal_backoff( $answer->retry_after() );
		$this->outcomes->record_failure( Registration_Status::REFUSED, $answer, 409 );

		Dispatcher::action( 'automator_platform_site_register_failed', $answer->to_array() );
		automator_log( 'The Automator platform refused to complete this site\'s registration (409 ' . $type . '). Nothing was changed.', 'Platform_Site_Registration', true );
	}

	/**
	 * Give up on the in-flight attempt when it aged out UNPROVEN.
	 *
	 * An attempt that aged out unproven is a failure, not a clean slate: the
	 * platform could not reach this site's challenge endpoint for the whole
	 * attempt lifetime. Back off like any other failed registration —
	 * re-registering on the very next tick just starts another unprovable
	 * handshake, forever.
	 *
	 * @since 8.0.0
	 *
	 * @return bool Whether an expired attempt is still on file: its recovery debt could not be saved, or a
	 *              completion was sent for it meanwhile. The tick must not register over it; the next tick tries again.
	 */
	public function abandon_if_expired(): bool {

		$expired = $this->challenge->expired_attempt_id();
		if ( null === $expired ) {
			return false;
		}

		$this->abandon_unproven( $expired, 'expired', 0, true );

		return null !== $this->challenge->expired_attempt_id();
	}

	/**
	 * Give up on an attempt that expired, here or on the platform's side (a
	 * completion answered 404), without proving. What the platform last said
	 * its check of this site's address got is why the attempt never proved:
	 * the admin is told that, with who blocked it, and `$reason` only when no
	 * check of this site's address failed.
	 *
	 * @since 8.3.0
	 *
	 * @param string $attempt_id            The attempt the answer, or the expiry, is about.
	 * @param string $reason                'expired', or the completion status ('404').
	 * @param int    $status                The completion status; 0 when none.
	 * @param bool   $owes_recovery_if_sent Whether a completion already sent for the attempt owes a recovery register.
	 *
	 * @return void
	 */
	private function abandon_unproven( string $attempt_id, string $reason, int $status, bool $owes_recovery_if_sent = false ): void {

		$last_check = $this->challenge->last_progress();
		if ( null !== $last_check && $last_check->has_failed_check() ) {
			$this->abandon_attempt( $attempt_id, $last_check->last_outcome(), $last_check->last_http_status(), $last_check, $owes_recovery_if_sent );
			return;
		}

		$this->abandon_attempt( $attempt_id, $reason, $status, null, $owes_recovery_if_sent );
	}

	/**
	 * Give up on an in-flight C1 attempt that could not be proven or redeemed
	 * (it expired, its completion proof failed, or the platform no longer
	 * knows it) and back off before registering again.
	 *
	 * Without the backoff an unprovable site loops forever: abandon → re-register
	 * on the next tick → fresh 202 → poll out another attempt lifetime → abandon.
	 * That is the steady state for any site whose challenge endpoint the platform
	 * cannot reach (a REST-blocking security plugin, bot protection, staging
	 * basic-auth, an IP allowlist), so it walks the refusal ladder — ten
	 * minutes three times, then longer — and a license-status flip or an admin
	 * answer clears it.
	 *
	 * An abandoned move moved nothing, and is never retried on its own: in
	 * production the drift gate hands the site back to the notice, which asks
	 * again and says why ('unconfirmed').
	 *
	 * The record and the log name the address this attempt gave the platform.
	 * Then the next attempt's door is chosen from what the platform last said
	 * of its check of this site's address ({@see Registration_Door::after_unproven()}),
	 * and a change is logged with the two addresses the next register gives.
	 *
	 * @param string                  $attempt_id The attempt the answer, or the expiry, is about.
	 * @param string                  $reason   'expired'; the completion status ('401' / '404');
	 *                                          or what the challenge's last try came to, when the
	 *                                          platform said no try is coming
	 *                                          ({@see Challenge_Progress::is_over()}) or the attempt
	 *                                          expired, here or on the platform's side, after a
	 *                                          failed check of this site's address
	 *                                          ({@see abandon_unproven()}).
	 * @param int                     $status   The completion status, or the last try's HTTP
	 *                                          status; 0 when none.
	 * @param Challenge_Progress|null $progress The check `$reason` is read from (the answer that
	 *                                          said no try is coming, or the last failed check of
	 *                                          an attempt that aged out), whose blocker and
	 *                                          redirect target are recorded with it; null when
	 *                                          the reason is not a check's, and the last poll's
	 *                                          progress is read for the door alone.
	 * @param bool                    $owes_recovery_if_sent Whether a completion already sent for the attempt owes a recovery register.
	 *
	 * @return void
	 */
	private function abandon_attempt( string $attempt_id, string $reason, int $status = 0, ?Challenge_Progress $progress = null, bool $owes_recovery_if_sent = false ): void {

		// Read before the attempt that kept it is dropped.
		$last_check = $progress ?? $this->challenge->last_progress();
		$tried_at   = '' !== $this->challenge->challenge_url() ? $this->challenge->challenge_url() : $this->wire->challenge_url();
		$blocker    = null !== $progress ? $progress->last_blocked_by() : null;
		$target     = null !== $progress ? $progress->last_redirect_to() : null;

		// A completion was sent and the attempt aged out without an answer: it may have landed, its answer lost, and
		// the platform's own window closes at about the same time. The debt is saved and read back BEFORE the attempt
		// ends; when it does not stick the attempt stays, and the next tick tries again. An attempt with no completion
		// sent is ended only while that is still so: a poll that stamps one first keeps it for the next tick.
		$sent = $owes_recovery_if_sent && $this->challenge->completion_sent_for( $attempt_id );
		if ( $sent && ! $this->ledger->mark_recovery_owed() ) {
			return;
		}

		// An attempt that is no longer on file (replaced, or ended by another answer) is not backed off.
		if ( null === $this->drop_attempt( $attempt_id, 'unconfirmed', '', $owes_recovery_if_sent && ! $sent ) ) {
			return;
		}
		$this->schedule->sync();
		$this->backoff->stamp_refusal_backoff();
		$this->outcomes->note_unproven( $this->challenge->now() );
		$this->outcomes->record_failure(
			Registration_Status::UNREACHABLE,
			new Register_Answer(),
			$status,
			array(
				'challenge_url' => $tried_at,
				'reason'        => $reason,
				'blocked_by'    => null !== $blocker ? $blocker->code() : '',
				'redirect_to'   => null !== $target ? $target->url() : '',
			)
		);

		Dispatcher::action( 'automator_platform_site_register_unproven', $reason );
		automator_log(
			'Platform site registration could not be confirmed (' . $reason . '). The platform must be able to reach ' . $tried_at . ' to confirm this site; registration will be retried later.',
			'Platform_Site_Registration',
			true
		);

		if ( $this->door->after_unproven( $last_check ) ) {
			automator_log(
				'The next registration gives the platform ' . $this->wire->challenge_url() . ' to confirm this site and ' . $this->wire->callback_url() . ' for its callbacks.',
				'Platform_Site_Registration',
				true
			);
		}
	}

	/**
	 * W3 410 — the platform will never redeem this attempt: the secret it set
	 * out to replace changed (another recovery or a rotation won the race), or
	 * a row appeared that this first registration did not create. Unlike an
	 * unprovable attempt this is not the site's fault, and the next register
	 * is exactly what fixes it — the platform turns it into a recovery. So
	 * drop the attempt and mark it superseded ({@see Reverification_Ledger::OPTION_SUPERSEDED_AT}):
	 * until a registration succeeds a register is owed, so a site holding a
	 * secret re-registers instead of short-circuiting as "already registered"
	 * ({@see Reverification_Ledger::is_register_owed()}).
	 *
	 * The first supersession holds the short window; a repeat — the marker is
	 * still set, so no registration has succeeded since — is a refusal that
	 * stands and holds the next rung of the refusal ladder. The window held
	 * here paces every register path, the drift and copy paths included, whose
	 * registers end the wait on their 202: without the ladder, a platform that
	 * keeps answering 410 (two installs answering on one address supersede each
	 * other) would drive one register and one poll a minute. Neither shortens a
	 * window that already stands ({@see Registration_Backoff::hold_backoff()},
	 * {@see Registration_Backoff::hold_refusal_backoff()}).
	 *
	 * A superseded move (the source row changed after the 202, or another row
	 * took the new address) moved nothing. It is not re-registered either: in
	 * production the drift gate runs ahead of {@see Reverification_Ledger::is_register_owed()}, so
	 * the notice asks again and says why ('superseded').
	 *
	 * @since 8.0.0
	 *
	 * @return void
	 */
	private function retire_superseded_attempt( string $attempt_id ): void {

		if ( null === $this->drop_attempt( $attempt_id, 'superseded' ) ) {
			return;
		}

		if ( $this->ledger->is_attempt_superseded() ) {
			$this->backoff->hold_refusal_backoff();
		} else {
			$this->backoff->hold_backoff( Registration_Backoff::BACKOFF_SECONDS );
		}

		$this->ledger->mark_superseded();
		$this->outcomes->record_failure( Registration_Status::RETRYING, new Register_Answer(), 410 );

		automator_log( 'The platform superseded this site\'s registration attempt (410). The next registration waits ' . ( $this->backoff->backoff_ends_at() - time() ) . ' seconds.', 'Platform_Site_Registration', false );
	}

	/**
	 * Drop the attempt on file; when it was a move, record why the move ended.
	 *
	 * @since 8.0.0
	 *
	 * Ends only the attempt the answer is about; one that replaced it is left as it is.
	 *
	 * @param string $attempt_id   The attempt the answer is about.
	 * @param string $move_failure The reason, should the attempt be a move.
	 * @param string $description  The platform's description of it, if any.
	 * @param bool   $unless_sent  Keep the attempt when a completion was sent for it.
	 *
	 * @return array<string, mixed>|null The record that was ended. Null: that attempt was not on file, and nothing else about the answer applies.
	 */
	private function drop_attempt( string $attempt_id, string $move_failure, string $description = '', bool $unless_sent = false ): ?array {

		$ended = $this->challenge->end_attempt( $attempt_id, $unless_sent );
		if ( null === $ended ) {
			return null;
		}

		if ( true === ( $ended['move'] ?? false ) ) {
			$this->outcomes->fail_move( $move_failure, $description );
		}

		return $ended;
	}
}
