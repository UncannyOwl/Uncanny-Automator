<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * The answer to `POST /app/v1/connections/adopt` — the site hands the
 * platform a vendor credential it already holds, and the platform proves it
 * and binds this site to the account it names (Facebook Lead Ads signed
 * delivery design, §6.1 and §8). Classified by status and `error.type`:
 *
 *  | Answer                              | Outcome       | A refusal of the credential? |
 *  |-------------------------------------|---------------|------------------------------|
 *  | 200 with an id and a signature      | adopted       | no                           |
 *  | 404 RESOURCE_NOT_FOUND              | not_supported | no                           |
 *  | 422 VALIDATION_ERROR                | invalid       | yes                          |
 *  | 403 INSUFFICIENT_PRIVILEGES         | not_permitted | yes                          |
 *  | everything else                     | unavailable   | no                           |
 *
 * `not_supported` is a platform without an adopter for the integration (one
 * older than the adopter). `invalid` is the credential itself: the token is
 * not for the account it names, or it no longer works. `not_permitted` is a
 * credential that works but lacks a permission the integration needs. Those
 * two are about the credential the site sent, so sending it again cannot
 * succeed: only a new credential (the user connecting again) can.
 *
 * "Everything else" is a transport failure, a 5xx, the vendor being down
 * (424 FAILED_DEPENDENCY), a throttle, the license or site-signature layer
 * (401: it says nothing about the credential), a 200 that is not usable, and
 * any status without the platform's typed envelope — a firewall's 403 page is
 * not the platform saying "no permission".
 *
 * Account adoption also classifies 400 VALIDATION_ERROR as invalid,
 * 409 CONFLICT as withdrawn, and 409 IDENTITY_REVOKED or SITE_IS_LOCAL as
 * reconnect_required. `withdrawn` is the platform declining to bring back a
 * binding that was taken down (the site's disconnect, an operator, an erasure
 * or a revocation): the credential may still work, but the platform will not
 * bind it again, so it is a refusal of the credential like `invalid`, and only
 * a new sign-in can succeed. `reconnect_required` ends automatic migration
 * without claiming anything about the credential: a local site needs explicit
 * consent. 409 ADOPTION_STALE is stale: the platform decided nothing, because
 * the attempt ran out of time or its intent marker is gone. The caller opens a
 * fresh operation and tries again; it is neither a refusal nor a reconnect.
 * The platform also answers 409 CONFLICT for an operation it superseded (a
 * re-registered site, a recovery); it names both with the same type, and an
 * answer is classified by type, never by description, so both read as
 * withdrawn.
 *
 * The adopt route's 424 carries `error.reason` ({@see reason()}), which says
 * what the take-over waits for; the outcome stays unavailable and none of
 * them is a refusal or asks for a new sign-in:
 *
 *  | 424 reason                                                    | Waits for                                 |
 *  |---------------------------------------------------------------|-------------------------------------------|
 *  | adoption_not_open, integration_off                            | the listing to read open (waits_for_listing()) |
 *  | credential_of_another_client                                  | nothing time fixes (is_another_clients_credential()) |
 *  | vendor_address_refused                                        | the owner to allow the platform's addresses at the vendor (is_vendor_address_refused()) |
 *  | sign_in_in_progress (with its Retry-After), restore_in_progress, vendor_unavailable, proof_timed_out, verification_unavailable, any other, none | time |
 *
 * @since 8.0.0
 */
final class Adopt_Result {

	public const OUTCOME_ADOPTED       = 'adopted';
	public const OUTCOME_NOT_SUPPORTED = 'not_supported';
	public const OUTCOME_INVALID       = 'invalid';
	public const OUTCOME_NOT_PERMITTED = 'not_permitted';
	public const OUTCOME_UNAVAILABLE   = 'unavailable';

	/** Account adoption lost its intent or requires explicit local-site consent. */
	public const OUTCOME_RECONNECT_REQUIRED = 'reconnect_required';

	/**
	 * Account adoption's binding was taken down, and the platform will not bring
	 * it back for this credential.
	 *
	 * @since 8.3.0
	 */
	public const OUTCOME_WITHDRAWN = 'withdrawn';

	/**
	 * Account adoption's attempt is out of date; a fresh operation may succeed.
	 *
	 * @since 8.3.0
	 */
	public const OUTCOME_STALE = 'stale';

	/**
	 * @var string
	 */
	private $outcome;

	/**
	 * @var Platform_Connection|null
	 */
	private $connection;

	/**
	 * @var int
	 */
	private $http_status;

	/**
	 * @var int
	 */
	private $retry_after;

	/**
	 * @var string
	 */
	private $error_type;

	/**
	 * @var string
	 */
	private $reason;

	/**
	 * @param string                   $outcome     One of the OUTCOME_* constants.
	 * @param Platform_Connection|null $connection  The adopted connection, when adopted.
	 * @param int                      $http_status The answer's status, 0 when none.
	 * @param int                      $retry_after Seconds the answer said to wait, 0 when none.
	 * @param string                   $error_type  The answer's `error.type`, '' when none.
	 * @param string                   $reason      The answer's `error.reason`, '' when none.
	 */
	private function __construct( string $outcome, ?Platform_Connection $connection, int $http_status, int $retry_after = 0, string $error_type = '', string $reason = '' ) {

		$this->outcome     = $outcome;
		$this->connection  = $connection;
		$this->http_status = $http_status;
		$this->retry_after = max( 0, $retry_after );
		$this->error_type  = $error_type;
		$this->reason      = $reason;
	}

	/**
	 * @param Platform_Connection $connection This site's connection to the adopted account.
	 *
	 * @return self
	 */
	public static function adopted( Platform_Connection $connection ): self {

		return new self( self::OUTCOME_ADOPTED, $connection, 200 );
	}

	/**
	 * @param string $outcome     Any OUTCOME_* but adopted.
	 * @param int    $http_status The answer's status, 0 when none.
	 * @param int    $retry_after Seconds the answer said to wait (its `Retry-After`), 0 when none.
	 * @param string $error_type  The answer's `error.type`, '' when none.
	 * @param string $reason      The answer's `error.reason`, '' when none.
	 *
	 * @return self
	 */
	public static function not_adopted( string $outcome, int $http_status, int $retry_after = 0, string $error_type = '', string $reason = '' ): self {

		return new self( $outcome, null, $http_status, $retry_after, $error_type, $reason );
	}

	/**
	 * @return string One of the OUTCOME_* constants.
	 */
	public function outcome(): string {
		return $this->outcome;
	}

	/**
	 * @return Platform_Connection|null The adopted connection, only when adopted.
	 */
	public function connection(): ?Platform_Connection {
		return $this->connection;
	}

	/**
	 * @return int
	 */
	public function http_status(): int {
		return $this->http_status;
	}

	/**
	 * When the answer said to try again, in seconds: the platform's sign-in
	 * hold (424 FAILED_DEPENDENCY) and a throttle name one. The caller owns
	 * scheduling.
	 *
	 * @since 8.3.0
	 *
	 * @return int 0 when the answer named none.
	 */
	public function retry_after(): int {
		return $this->retry_after;
	}

	/**
	 * The answer's `error.type`, for a caller whose contract tells apart the
	 * answers one outcome groups (409 SITE_IS_LOCAL and IDENTITY_REVOKED are
	 * both reconnect_required). The outcome stays what every caller reads.
	 *
	 * @since 8.3.0
	 *
	 * @return string '' when the answer carried none.
	 */
	public function error_type(): string {
		return $this->error_type;
	}

	/**
	 * The answer's `error.reason`: a code from a set the platform fixes, the
	 * member `/app/v1` names its registration and license refusals with. The
	 * adopt route's 424 names what the take-over waits for
	 * ({@see waits_for_listing()}, {@see is_another_clients_credential()}).
	 *
	 * @since 8.3.0
	 *
	 * @return string '' when the answer carried none.
	 */
	public function reason(): string {
		return $this->reason;
	}

	/**
	 * Whether the answer is a 424 the platform's listing settles, not time:
	 * the take-over is not open for this site's license (`adoption_not_open`),
	 * the integration is off on the platform (`integration_off`), or the
	 * license is past its grace (`license_lapsed`). Trying again changes
	 * nothing until `GET /app/v1/integrations` lists the take-over open.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function waits_for_listing(): bool {
		return 424 === $this->http_status && in_array( $this->reason, array( 'adoption_not_open', 'integration_off', 'license_lapsed' ), true );
	}

	/**
	 * Whether the take-over waits for the license to be renewed: renewing
	 * opens the listing again, a new sign-in never helps.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function is_license_lapsed(): bool {
		return 424 === $this->http_status && 'license_lapsed' === $this->reason;
	}

	/**
	 * Whether the answer is a 424 for a credential another OAuth client issued
	 * (`credential_of_another_client`): time never fixes it, yet the platform
	 * keeps it a 424 on purpose, so it is neither a refusal of the credential
	 * nor a reason to ask for a new sign-in.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function is_another_clients_credential(): bool {
		return 424 === $this->http_status && 'credential_of_another_client' === $this->reason;
	}

	/**
	 * Whether the answer is a 424 for the vendor refusing the platform's own
	 * address (`vendor_address_refused`, Brevo's blocking of unknown IP
	 * addresses): the credential is fine, and the take-over waits for the owner
	 * to allow the platform's addresses at the vendor, or to turn the blocking off.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function is_vendor_address_refused(): bool {
		return 424 === $this->http_status && 'vendor_address_refused' === $this->reason;
	}

	/**
	 * Whether the platform refused the credential itself — invalid, not
	 * permitted, or withdrawn. Sending the same credential again cannot change
	 * the answer.
	 *
	 * @return bool
	 */
	public function is_refusal(): bool {
		return in_array( $this->outcome, array( self::OUTCOME_INVALID, self::OUTCOME_NOT_PERMITTED, self::OUTCOME_WITHDRAWN ), true );
	}
}
