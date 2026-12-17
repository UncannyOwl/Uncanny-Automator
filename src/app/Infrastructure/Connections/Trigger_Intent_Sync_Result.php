<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * What one Trigger_Intent_Runner::sync() did with a connection's desired intent.
 *
 *  | Outcome         | Meaning                                                                 | Work owed afterwards |
 *  |-----------------|-------------------------------------------------------------------------|----------------------|
 *  | settled         | The platform accepted exactly the desired set                           | no                   |
 *  | current         | The journal already holds the desired set, settled; no request was made | no                   |
 *  | waiting         | The owed retry is not due yet, or another request won the journal       | yes                  |
 *  | unreachable     | No answer, 401, 429, 5xx, or a first read without a known answer        | yes                  |
 *  | unavailable     | 409 TRIGGER_INTENT_UNAVAILABLE: the app takes no trigger intent yet     | yes                  |
 *  | refused         | 409 TARGET_CONFLICT or 422 VALIDATION_ERROR                             | yes                  |
 *  | local_site      | 409 SITE_IS_LOCAL: the platform registered this site as local, and      | yes, but final: not  |
 *  |                 | watches nothing for it (the dispatch guard's answer, or the platform's) | retried, sent at the |
 *  |                 |                                                                         | next sync, unpaced   |
 *  | rebased         | The connection's generation moved; the journal now holds the intent as  | yes, sent next run   |
 *  |                 | the first operation of the new one                                      |                      |
 *  | needs_attention | A sequence the journal cannot reconcile, or a known state that does     | yes                  |
 *  |                 | not settle; logged                                                      |                      |
 *  | unbound         | No platform site UUID, or the connection cannot carry a journal         | nothing journaled    |
 *  | invalid         | The desired set breaks the protocol's bounds; nothing was sent          | nothing journaled    |
 *
 * A refusal of the SITE is not a refusal of the set: `refused` says this set
 * was not taken, and the owner retries it on its ladder; `local_site` says no
 * set can be taken until the site's address changes, so nothing retries it
 * ({@see self::should_retry()}).
 *
 * @since 8.3.0
 */
final class Trigger_Intent_Sync_Result {

	public const OUTCOME_SETTLED         = 'settled';
	public const OUTCOME_CURRENT         = 'current';
	public const OUTCOME_WAITING         = 'waiting';
	public const OUTCOME_UNREACHABLE     = 'unreachable';
	public const OUTCOME_UNAVAILABLE     = 'unavailable';
	public const OUTCOME_REFUSED         = 'refused';
	public const OUTCOME_LOCAL_SITE      = 'local_site';
	public const OUTCOME_REBASED         = 'rebased';
	public const OUTCOME_NEEDS_ATTENTION = 'needs_attention';
	public const OUTCOME_UNBOUND         = 'unbound';
	public const OUTCOME_INVALID         = 'invalid';

	/** @var string */
	private $outcome;

	/** @var string */
	private $error_type;

	/** @var int */
	private $http_status;

	/**
	 * @param string $outcome     One of the OUTCOME_* constants.
	 * @param string $error_type  The platform's error.type, '' when none.
	 * @param int    $http_status The answer's status, 0 when none was sent or received.
	 */
	private function __construct( string $outcome, string $error_type, int $http_status ) {
		$this->outcome     = $outcome;
		$this->error_type  = $error_type;
		$this->http_status = $http_status;
	}

	/**
	 * @param string $outcome One of the OUTCOME_* constants.
	 * @return self
	 */
	public static function of( string $outcome ): self {
		return new self( $outcome, '', 0 );
	}

	/**
	 * The refusal the journal kept for the same work, asked for again before its retry is due: the platform's answer
	 * is the one it gave that send.
	 *
	 * @since 8.3.0
	 *
	 * @param string $outcome     The outcome of that answer: OUTCOME_REFUSED or OUTCOME_UNAVAILABLE.
	 * @param string $error_type  The platform's error.type.
	 * @param int    $http_status The answer's status.
	 * @return self
	 */
	public static function answered_again( string $outcome, string $error_type, int $http_status ): self {
		return new self( $outcome, $error_type, $http_status );
	}

	/**
	 * @param string                $outcome One of the OUTCOME_* constants.
	 * @param Trigger_Intent_Result $answer  The platform's answer it was decided by.
	 * @return self
	 */
	public static function from_answer( string $outcome, Trigger_Intent_Result $answer ): self {
		return new self( $outcome, $answer->error_type(), $answer->http_status() );
	}

	/** @return string One of the OUTCOME_* constants. */
	public function outcome(): string {
		return $this->outcome;
	}

	/** @return string The platform's error.type, for display only. */
	public function error_type(): string {
		return $this->error_type;
	}

	/** @return int The answer's status, 0 when none. */
	public function http_status(): int {
		return $this->http_status;
	}

	/** @return bool Whether nothing is owed: the platform holds the desired set. */
	public function is_settled(): bool {
		return self::OUTCOME_SETTLED === $this->outcome || self::OUTCOME_CURRENT === $this->outcome;
	}

	/**
	 * Whether the owner should try this sync again on its own ladder: not once
	 * it settled, and not for a local site, which no retry changes until its
	 * address does. The intent of a local site stays owed on the journal, and
	 * the next sync after the address changes (a heartbeat, a recipe change,
	 * the switch) sends it at once.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function should_retry(): bool {
		return ! $this->is_settled() && self::OUTCOME_LOCAL_SITE !== $this->outcome;
	}
}
