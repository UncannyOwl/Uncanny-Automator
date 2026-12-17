<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * What one Platform_Background_Read::read() got back.
 *
 *  | Outcome     | Meaning                                                                    |
 *  |-------------|----------------------------------------------------------------------------|
 *  | answered    | The route answered: in the request (200), or its job completed in time     |
 *  | pending     | The platform accepted a job (202) that was still open when the wait ended  |
 *  | failed      | A typed refusal, a missing route, a failed or lost job, or a refused body  |
 *  | unreachable | No answer at all, or a connection that cannot sign a /v3 request          |
 *
 * Only `answered` carries data; the caller decides what each other outcome means.
 *
 * @since 8.3.0
 */
final class Background_Read_Result {

	public const OUTCOME_ANSWERED    = 'answered';
	public const OUTCOME_PENDING     = 'pending';
	public const OUTCOME_FAILED      = 'failed';
	public const OUTCOME_UNREACHABLE = 'unreachable';

	/** @var string */
	private $outcome;

	/** @var array<string, mixed> */
	private $data;

	/** @var int */
	private $http_status;

	/** @var string */
	private $error_type;

	/** @var int */
	private $retry_after;

	/**
	 * @param string               $outcome     One of the OUTCOME_* constants.
	 * @param array<string, mixed> $data        The route's answer, when answered.
	 * @param int                  $http_status The status the outcome was decided by, 0 when none.
	 * @param string               $error_type  The platform's error type, '' when none.
	 * @param int                  $retry_after Seconds the platform asked to wait, 0 when none.
	 */
	private function __construct( string $outcome, array $data, int $http_status, string $error_type, int $retry_after ) {
		$this->outcome     = $outcome;
		$this->data        = $data;
		$this->http_status = $http_status;
		$this->error_type  = $error_type;
		$this->retry_after = $retry_after;
	}

	/**
	 * @param array<string, mixed> $data The route's answer.
	 * @return self
	 */
	public static function answered( array $data ): self {
		return new self( self::OUTCOME_ANSWERED, $data, 200, '', 0 );
	}

	/** @return self A job still open when the wait ended. */
	public static function pending(): self {
		return new self( self::OUTCOME_PENDING, array(), 202, '', 0 );
	}

	/**
	 * @param int    $http_status The answer's status.
	 * @param string $error_type  The platform's error type.
	 * @param int    $retry_after Seconds the platform asked to wait.
	 * @return self
	 */
	public static function failed( int $http_status, string $error_type = '', int $retry_after = 0 ): self {
		return new self( self::OUTCOME_FAILED, array(), $http_status, $error_type, max( 0, $retry_after ) );
	}

	/** @return self No answer at all. */
	public static function unreachable(): self {
		return new self( self::OUTCOME_UNREACHABLE, array(), 0, '', 0 );
	}

	/** @return string One of the OUTCOME_* constants. */
	public function outcome(): string {
		return $this->outcome;
	}

	/** @return bool Whether the route answered. */
	public function is_answered(): bool {
		return self::OUTCOME_ANSWERED === $this->outcome;
	}

	/** @return array<string, mixed> The route's answer; empty unless answered. */
	public function data(): array {
		return $this->data;
	}

	/** @return int The status the outcome was decided by, 0 when none. */
	public function http_status(): int {
		return $this->http_status;
	}

	/** @return string The platform's error type, '' when none. */
	public function error_type(): string {
		return $this->error_type;
	}

	/** @return int Seconds the platform asked to wait, 0 when none. */
	public function retry_after(): int {
		return $this->retry_after;
	}
}
