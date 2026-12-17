<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Value_Objects\Challenge_Blocker;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Value_Objects\Redirect_Target;

/**
 * How the platform's host challenge of an attempt is going, as the `425
 * TOO_EARLY` of register/complete tells it (`error.challenge`, platform
 * flows §4.5): which address the tries contact, how many there were of how
 * many, what the latest came to, and in how many seconds the next starts;
 * since platform #1687, who blocked it when the site's address answered
 * without the plugin ({@see Challenge_Blocker}) and, for a redirect, where it
 * pointed ({@see Redirect_Target}). Both are absent on an older platform and
 * read as none.
 *
 * A value. The outcome is a code from the platform's closed set; one this
 * plugin does not know is read as "not proven yet", never as a reason to
 * stop. Kept on the attempt ({@see to_array()}) so the registration notice
 * can say what the last check got.
 *
 * @since 8.0.0
 */
final class Challenge_Progress {

	/** The tries contact this site's own address. */
	public const CHECKING_THIS_ADDRESS = 'this_address';

	/**
	 * The challenge URL answered a status that is not the plugin's answer,
	 * kept as the last HTTP status.
	 */
	public const OUTCOME_HTTP_STATUS = 'http_status';

	/**
	 * The challenge URL answered 200 with a body that is not the plugin's JSON.
	 *
	 * @since 8.0.4
	 */
	public const OUTCOME_BAD_ANSWER = 'bad_answer';

	/**
	 * @var string
	 */
	private $checking;

	/**
	 * @var int
	 */
	private $tries;

	/**
	 * @var int
	 */
	private $max_tries;

	/**
	 * @var string
	 */
	private $last_outcome;

	/**
	 * @var int
	 */
	private $last_http_status;

	/**
	 * @var int|null
	 */
	private $next_try_in;

	/**
	 * @var Challenge_Blocker|null
	 */
	private $last_blocked_by;

	/**
	 * @var Redirect_Target|null
	 */
	private $last_redirect_to;

	/**
	 * @param string                 $checking         Which address the tries contact.
	 * @param int                    $tries            Tries so far.
	 * @param int                    $max_tries        Tries the attempt has.
	 * @param string                 $last_outcome     What the latest try came to; '' before one ended.
	 * @param int                    $last_http_status Its HTTP status for {@see OUTCOME_HTTP_STATUS}; 0 otherwise.
	 * @param int|null               $next_try_in      Seconds until the next try; null when none is coming.
	 * @param Challenge_Blocker|null $last_blocked_by  Who blocked the latest try; null when none is named.
	 * @param Redirect_Target|null   $last_redirect_to Where a redirect pointed; null unless the blocker is a redirect that names one.
	 */
	private function __construct( string $checking, int $tries, int $max_tries, string $last_outcome, int $last_http_status, ?int $next_try_in, ?Challenge_Blocker $last_blocked_by, ?Redirect_Target $last_redirect_to ) {

		$this->checking         = $checking;
		$this->tries            = $tries;
		$this->max_tries        = $max_tries;
		$this->last_outcome     = $last_outcome;
		$this->last_http_status = $last_http_status;
		$this->next_try_in      = $next_try_in;
		$this->last_blocked_by  = $last_blocked_by;
		$this->last_redirect_to = null !== $last_blocked_by && $last_blocked_by->is_redirect() ? $last_redirect_to : null;
	}

	/**
	 * Read from the platform's `error.challenge` block, or from what
	 * {@see to_array()} kept; null when there is none.
	 *
	 * @param mixed $block The block.
	 *
	 * @return self|null
	 */
	public static function from_block( $block ): ?self {

		if ( ! is_array( $block ) || ! isset( $block['checking'] ) || ! is_string( $block['checking'] ) ) {
			return null;
		}

		return new self(
			$block['checking'],
			(int) ( $block['tries'] ?? 0 ),
			(int) ( $block['max_tries'] ?? 0 ),
			is_string( $block['last_outcome'] ?? null ) ? $block['last_outcome'] : '',
			(int) ( $block['last_http_status'] ?? 0 ),
			isset( $block['next_try_in'] ) ? (int) $block['next_try_in'] : null,
			Challenge_Blocker::from_wire( $block['last_blocked_by'] ?? null ),
			Redirect_Target::from_wire( $block['last_redirect_to'] ?? null )
		);
	}

	/**
	 * Whether the challenge of this site's own address is over without
	 * proving it: no try is coming, so the attempt can never become a 200. A
	 * move's old address is never over here; the platform ends those checks
	 * with an answer of its own.
	 *
	 * @return bool
	 */
	public function is_over(): bool {

		return null === $this->next_try_in && self::CHECKING_THIS_ADDRESS === $this->checking;
	}

	/**
	 * Whether a try of this site's own address ended without proving it.
	 *
	 * @return bool
	 */
	public function has_failed_check(): bool {

		return '' !== $this->last_outcome && self::CHECKING_THIS_ADDRESS === $this->checking;
	}

	/**
	 * Whether the latest try of this site's own address reached it and was
	 * answered by something that is not the plugin: a status that is not its
	 * answer ({@see OUTCOME_HTTP_STATUS}: a REST lock's 401 or 403, a 404
	 * page, a redirect, a 5xx) or a 200 body that is not its JSON
	 * ({@see OUTCOME_BAD_ANSWER}). Something answered at that address in the
	 * plugin's place, so another address on the same host may reach it.
	 *
	 * Every other outcome says nothing about the address: a timeout, a TLS or
	 * connection failure and a host that does not resolve happen before any
	 * address on the host is reached, `unknown_attempt` and `invalid_proof`
	 * are the plugin's own answers, and an outcome this plugin does not know
	 * is not evidence.
	 *
	 * @since 8.0.4
	 *
	 * @return bool
	 */
	public function answered_without_the_plugin(): bool {

		return self::CHECKING_THIS_ADDRESS === $this->checking && self::is_answer_without_the_plugin( $this->last_outcome );
	}

	/**
	 * Whether a try's outcome is an answer by something that is not the
	 * plugin: {@see OUTCOME_HTTP_STATUS} or {@see OUTCOME_BAD_ANSWER}, the one
	 * set {@see answered_without_the_plugin()} reads, and the one a record of
	 * an attempt that ended on it is read by
	 * ({@see Registration_Door::after_recorded_unproven()}).
	 *
	 * @since 8.0.4
	 *
	 * @param string $outcome An outcome code of the platform's closed set.
	 *
	 * @return bool
	 */
	public static function is_answer_without_the_plugin( string $outcome ): bool {

		return in_array( $outcome, array( self::OUTCOME_HTTP_STATUS, self::OUTCOME_BAD_ANSWER ), true );
	}

	/**
	 * @return string What the latest try came to; '' before one ended.
	 */
	public function last_outcome(): string {

		return $this->last_outcome;
	}

	/**
	 * @return int The latest try's HTTP status for {@see OUTCOME_HTTP_STATUS}; 0 otherwise.
	 */
	public function last_http_status(): int {

		return $this->last_http_status;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Challenge_Blocker|null Who blocked the latest try; null when the platform named no one.
	 */
	public function last_blocked_by(): ?Challenge_Blocker {

		return $this->last_blocked_by;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Redirect_Target|null Where the latest try was redirected; null unless it was, to a target the platform named.
	 */
	public function last_redirect_to(): ?Redirect_Target {

		return $this->last_redirect_to;
	}

	/**
	 * The form kept on the attempt; {@see from_block()} reads it back.
	 *
	 * @return array{checking: string, tries: int, max_tries: int, last_outcome: string, last_http_status: int, next_try_in: int|null, last_blocked_by: string|null, last_redirect_to: string|null}
	 */
	public function to_array(): array {

		return array(
			'checking'         => $this->checking,
			'tries'            => $this->tries,
			'max_tries'        => $this->max_tries,
			'last_outcome'     => $this->last_outcome,
			'last_http_status' => $this->last_http_status,
			'next_try_in'      => $this->next_try_in,
			'last_blocked_by'  => null !== $this->last_blocked_by ? $this->last_blocked_by->code() : null,
			'last_redirect_to' => null !== $this->last_redirect_to ? $this->last_redirect_to->url() : null,
		);
	}
}
