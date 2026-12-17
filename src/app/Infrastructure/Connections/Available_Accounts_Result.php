<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * The answer to `GET /app/v1/connections/available?integration=<app>`: the
 * accounts the app can join without a consent screen, classified by status
 * and `error.type`:
 *
 *  | Answer                              | Outcome       | An answer? |
 *  |-------------------------------------|---------------|------------|
 *  | 200 with a list                     | listed        | yes        |
 *  | 409 SITE_IS_LOCAL                   | site_is_local | yes        |
 *  | any other typed 4xx but 401 and 429 | refused       | yes        |
 *  | everything else                     | unavailable   | no         |
 *
 * The list holds the accounts this site holds for another app plus those
 * another site of the license shares, minus the ones already connected to
 * this app; it may be empty. An entry that names no account is dropped.
 *
 * A local site is answered `site_is_local`: it attaches only its own
 * accounts, which it can still do through bind-existing with the
 * `identity_id` from its own connection list.
 *
 * "Everything else" is a transport failure, a 5xx, a throttle, the license
 * or site-signature layer (401), a 200 without a list, and any status
 * without the platform's typed envelope. It says nothing about the accounts,
 * so the caller offers only the consent screen.
 *
 * @since 8.3.0
 */
final class Available_Accounts_Result {

	public const OUTCOME_LISTED        = 'listed';
	public const OUTCOME_SITE_IS_LOCAL = 'site_is_local';
	public const OUTCOME_REFUSED       = 'refused';
	public const OUTCOME_UNAVAILABLE   = 'unavailable';

	/**
	 * @var string
	 */
	private $outcome;

	/**
	 * @var array<int, Available_Account>
	 */
	private $accounts;

	/**
	 * @var int
	 */
	private $http_status;

	/**
	 * @param string                        $outcome     One of the OUTCOME_* constants.
	 * @param array<int, Available_Account> $accounts    The accounts, when listed.
	 * @param int                           $http_status The answer's status, 0 when none.
	 */
	private function __construct( string $outcome, array $accounts, int $http_status ) {

		$this->outcome     = $outcome;
		$this->accounts    = $accounts;
		$this->http_status = $http_status;
	}

	/**
	 * @param array<int, Available_Account> $accounts The accounts the app can join; may be empty.
	 *
	 * @return self
	 */
	public static function listed( array $accounts ): self {

		return new self( self::OUTCOME_LISTED, array_values( $accounts ), 200 );
	}

	/**
	 * @param string $outcome     Any OUTCOME_* but listed.
	 * @param int    $http_status The answer's status, 0 when none.
	 *
	 * @return self
	 */
	public static function not_listed( string $outcome, int $http_status ): self {

		return new self( $outcome, array(), $http_status );
	}

	/**
	 * @return string One of the OUTCOME_* constants.
	 */
	public function outcome(): string {
		return $this->outcome;
	}

	/**
	 * @return array<int, Available_Account> The accounts; empty unless listed.
	 */
	public function accounts(): array {
		return $this->accounts;
	}

	/**
	 * @return int
	 */
	public function http_status(): int {
		return $this->http_status;
	}

	/**
	 * Whether the platform decided — anything but unavailable.
	 *
	 * @return bool
	 */
	public function is_answer(): bool {
		return self::OUTCOME_UNAVAILABLE !== $this->outcome;
	}
}
