<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * The answer to `POST /app/v1/connections/adoption/{operation_id}/cancel`.
 *
 * Two separate facts when the platform acknowledges, and three ways it does not
 * (the platform's cancel contract, platform issue #1545):
 *
 *  | Answer                                                     | acknowledged | connection_detached | refused | registration_changed |
 *  |------------------------------------------------------------|--------------|---------------------|---------|----------------------|
 *  | 200, the same `operation_id`, `cancelled: true`,           | yes          | yes                 |         |                      |
 *  | `connection_detached: true`                                |              |                     |         |                      |
 *  | the same, `connection_detached` anything but `true`        | yes          | no                  |         |                      |
 *  | typed 400 VALIDATION_ERROR, 401 SITE_NOT_REGISTERED,       | no           | no                  | yes     | no                   |
 *  | 404 RESOURCE_NOT_FOUND, or 503 FAILED_DEPENDENCY           |              |                     |         |                      |
 *  | typed 409 CONFLICT                                         | no           | no                  | no      | yes                  |
 *  | anything else (an untyped or other 5xx, a 500 that names   | no           | no                  | no      | no                   |
 *  | its request included; a proxy's 502, 503 or 504; another   |              |                     |         |                      |
 *  | 4xx; no answer; an answer for another operation)           |              |                     |         |                      |
 *
 * Acknowledged is the operation's fence: the platform will not complete
 * that adoption. Detached says whether the connection the adoption produced
 * is detached from this site (by this call, an earlier one, or gone). Not
 * detached covers an adoption that never completed and a connection the
 * platform left attached (a newer registration or restore); the caller ends
 * only the connection the fenced operation confirmed, never another one
 * ({@see Account_Adoption_Workflow::retry_cancellation()}). A cancel never
 * implies the other fact.
 *
 * Refused is the platform's own answer that it applied nothing, so the
 * operation is exactly as it was: a typed 4xx refuses the request (sending the
 * same request again gets the same answer), and a typed 503 FAILED_DEPENDENCY
 * is a dependency that was away (sending it again later may succeed).
 * Registration changed (a typed 409 CONFLICT) applied nothing either, but the
 * site's registration is no longer the one the operation belongs to: the site
 * re-registers, and the cancellation stays owed rather than the earlier state
 * being restored as if nothing happened. Any other answer can't say whether
 * the cancel committed (a 500 can name its request after the commit landed):
 * the cancellation stays owed and is sent again. Sending it again is always
 * safe: the cancel is durable and repeatable, and only a completed operation
 * ever detaches.
 *
 * @since 8.3.0
 */
final class Adoption_Cancel_Result {

	/**
	 * @var bool
	 */
	private $acknowledged;

	/**
	 * @var bool
	 */
	private $connection_detached;

	/**
	 * @var bool
	 */
	private $refused;

	/**
	 * @var bool
	 */
	private $registration_changed;

	/**
	 * @param bool $acknowledged         Whether the platform fenced the operation.
	 * @param bool $connection_detached  Whether it reported the adoption's connection detached.
	 * @param bool $refused              Whether the platform answered that it applied nothing.
	 * @param bool $registration_changed Whether it answered that the site's registration changed.
	 */
	private function __construct( bool $acknowledged, bool $connection_detached, bool $refused = false, bool $registration_changed = false ) {

		$this->acknowledged         = $acknowledged;
		$this->connection_detached  = $acknowledged && $connection_detached;
		$this->refused              = ! $acknowledged && $refused;
		$this->registration_changed = ! $acknowledged && ! $refused && $registration_changed;
	}

	/**
	 * The platform fenced the operation.
	 *
	 * @param bool $connection_detached Whether it also reported the adoption's connection detached.
	 *
	 * @return self
	 */
	public static function acknowledged( bool $connection_detached ): self {

		return new self( true, $connection_detached );
	}

	/**
	 * An answer that can't say whether the cancel committed: no answer, one that does not acknowledge this exact
	 * operation, or an error the platform's contract does not name as applying nothing.
	 *
	 * @return self
	 */
	public static function not_acknowledged(): self {

		return new self( false, false );
	}

	/**
	 * The platform answered that it applied nothing (a typed 400, 401, 404 or 503 of its contract): the operation is
	 * as it was.
	 *
	 * @since 8.3.0
	 *
	 * @return self
	 */
	public static function refused(): self {

		return new self( false, false, true );
	}

	/**
	 * The platform answered a typed 409 CONFLICT: it applied nothing, and the site's registration changed, so the site
	 * re-registers before the cancellation is sent again.
	 *
	 * @since 8.3.0
	 *
	 * @return self
	 */
	public static function registration_changed(): self {

		return new self( false, false, false, true );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return bool Whether the platform answered that the site's registration changed. Never true when acknowledged or refused.
	 */
	public function is_registration_changed(): bool {

		return $this->registration_changed;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return bool Whether the platform answered that it applied nothing, the operation as it was. Never true when acknowledged.
	 */
	public function is_refused(): bool {

		return $this->refused;
	}

	/**
	 * @return bool Whether the platform fenced this operation.
	 */
	public function is_acknowledged(): bool {

		return $this->acknowledged;
	}

	/**
	 * @return bool Whether the platform reported the adoption's connection detached from this site. Never true when not acknowledged.
	 */
	public function connection_detached(): bool {

		return $this->connection_detached;
	}
}
