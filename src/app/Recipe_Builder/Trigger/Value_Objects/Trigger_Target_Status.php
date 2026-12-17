<?php
/** What the platform says about one watched target. @package Uncanny_Automator */
declare( strict_types=1 );

namespace Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects;

/**
 * The optional `status` of one entry of a configured trigger-intent answer
 * (`GET …/trigger-intent?include_targets=1`): whether the platform is watching
 * the target, and when it is not, why. Shown to a site, never decided on: it
 * enters no journal and changes no intent.
 *
 *     { "state": "starting|watching|waiting|stopped", "reason", "temporary",
 *       "fix": "customer|none|platform", "since", "retry_at", "count", "rows",
 *       "header", "limit", "warnings": [ { reason, count, rows, header } ],
 *       "bound", "unplaced_files", "recheck_seconds", "address" }
 *
 * `bound` and `unplaced_files` are the members a Google file app's status
 * (Drive, Docs, Slides) carries after the core's: which folder limit (`items`,
 * `depth` or `subfolders`) leaves part of a watched folder unwatched, and how
 * many of the account's visible files sit in folders Automator can't see.
 * `recheck_seconds` is on every Google Sheets status, null except with the
 * reason `sheets_change_feed_blind` (Google's change feed can't see the sheet,
 * so the platform reads it at that interval instead). `address` is on every
 * AWeber status: the https address the customer pastes into AWeber's
 * "Webhook URL" box, since AWeber has no API that sets where it posts (null
 * while the platform has no webhooks host).
 *
 * `state` is required and must be one of the four; without it there is no
 * status. Any other field the platform left out, or sent in another shape,
 * reads as empty, so a newer platform's answer never hides what this release
 * can read. `since` and `retry_at` are ISO 8601 times with a zone.
 *
 * @since 8.3.0
 */
final class Trigger_Target_Status {

	public const STATE_STARTING = 'starting';
	public const STATE_WATCHING = 'watching';
	public const STATE_WAITING  = 'waiting';
	public const STATE_STOPPED  = 'stopped';

	/** Who can make a stopped or waiting target watch again. */
	public const FIX_CUSTOMER = 'customer';
	public const FIX_NONE     = 'none';
	public const FIX_PLATFORM = 'platform';

	private const STATES = array( self::STATE_STARTING, self::STATE_WATCHING, self::STATE_WAITING, self::STATE_STOPPED );
	private const FIXES  = array( self::FIX_CUSTOMER, self::FIX_NONE, self::FIX_PLATFORM );

	private string $state;
	private string $reason;
	private bool $temporary;
	private string $fix;
	private ?string $since;
	private ?string $retry_at;
	private ?int $count;

	/** @var list<int> */
	private array $rows;

	private string $header;
	private ?int $limit;

	/** @var list<Trigger_Target_Finding> */
	private array $warnings;

	private string $bound;
	private ?int $unplaced_files;
	private ?int $recheck_seconds;
	private string $address;

	/**
	 * @param array<string, mixed> $value A decoded status whose state is one of the four.
	 */
	private function __construct( array $value ) {
		$this->state     = $value['state'];
		$this->reason    = Trigger_Target_Finding::is_word( $value['reason'] ?? null ) ? $value['reason'] : '';
		$this->temporary = true === ( $value['temporary'] ?? null );
		$this->fix       = in_array( $value['fix'] ?? null, self::FIXES, true ) ? $value['fix'] : '';
		$this->since     = self::time_of( $value['since'] ?? null );
		$this->retry_at  = self::time_of( $value['retry_at'] ?? null );
		$this->count     = Trigger_Target_Finding::count_of( $value['count'] ?? null );
		$this->rows      = Trigger_Target_Finding::rows_of( $value['rows'] ?? null );
		$this->header    = Trigger_Target_Finding::header_of( $value['header'] ?? null );
		$this->limit     = is_int( $value['limit'] ?? null ) && 1 <= $value['limit'] ? $value['limit'] : null;
		$this->warnings  = Trigger_Target_Finding::list_from_wire( $value['warnings'] ?? null );
		$this->bound     = Trigger_Target_Finding::is_word( $value['bound'] ?? null ) ? $value['bound'] : '';
		// Zero is a count: no visible file sits in a folder Automator can't see.
		$this->unplaced_files  = is_int( $value['unplaced_files'] ?? null ) && 0 <= $value['unplaced_files'] ? $value['unplaced_files'] : null;
		$this->recheck_seconds = is_int( $value['recheck_seconds'] ?? null ) && 0 < $value['recheck_seconds'] ? $value['recheck_seconds'] : null;
		$this->address         = self::address_of( $value['address'] ?? null );
	}

	/**
	 * @param mixed $value One target's decoded `status`.
	 * @return self|null Null when it is not an array or its state is not one of the four.
	 */
	public static function from_wire( $value ): ?self {
		if ( ! is_array( $value ) || ! in_array( $value['state'] ?? null, self::STATES, true ) ) {
			return null;
		}

		return new self( $value );
	}

	/** @return string One of the STATE_* constants. */
	public function state(): string {
		return $this->state;
	}

	/** @return string The platform's code for the state, '' when it gave none. */
	public function reason(): string {
		return $this->reason;
	}

	/** @return bool Whether the platform expects the state to clear on its own. */
	public function is_temporary(): bool {
		return $this->temporary;
	}

	/** @return string One of the FIX_* constants, '' when not said. */
	public function fix(): string {
		return $this->fix;
	}

	/** @return string|null When the target entered this state, ISO 8601. */
	public function since(): ?string {
		return $this->since;
	}

	/** @return string|null When the platform tries again, ISO 8601. */
	public function retry_at(): ?string {
		return $this->retry_at;
	}

	/** @return int|null How many rows or cells the reason is about. */
	public function count(): ?int {
		return $this->count;
	}

	/** @return list<int> The first sheet row numbers the reason names. */
	public function rows(): array {
		return $this->rows;
	}

	/** @return string The column the reason names, '' when none. */
	public function header(): string {
		return $this->header;
	}

	/** @return int|null The limit the reason is about (a license's sheets or rows, a sheet's rows). */
	public function limit(): ?int {
		return $this->limit;
	}

	/** @return list<Trigger_Target_Finding> What the last read found while watching. */
	public function warnings(): array {
		return $this->warnings;
	}

	/** @return string The folder limit that leaves part of a watched folder unwatched (`items`, `depth`, `subfolders`), '' when none. */
	public function bound(): string {
		return $this->bound;
	}

	/** @return int|null How many of the account's visible files sit in folders Automator can't see; null when not said. */
	public function unplaced_files(): ?int {
		return $this->unplaced_files;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return int|null How often, in seconds, the platform reads a sheet Google's change feed can't see; null when not said.
	 */
	public function recheck_seconds(): ?int {
		return $this->recheck_seconds;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string The address to paste into AWeber's "Webhook URL" box, '' when not said.
	 */
	public function address(): string {
		return $this->address;
	}

	/** @return array<string, mixed> Every field of the contract, in its order; from_wire() reads it back. */
	public function to_array(): array {
		return array(
			'state'           => $this->state,
			'reason'          => '' === $this->reason ? null : $this->reason,
			'temporary'       => $this->temporary,
			'fix'             => '' === $this->fix ? null : $this->fix,
			'since'           => $this->since,
			'retry_at'        => $this->retry_at,
			'count'           => $this->count,
			'rows'            => $this->rows,
			'header'          => '' === $this->header ? null : $this->header,
			'limit'           => $this->limit,
			'warnings'        => array_map(
				static function ( Trigger_Target_Finding $warning ): array {
					return $warning->to_array();
				},
				$this->warnings
			),
			'bound'           => '' === $this->bound ? null : $this->bound,
			'unplaced_files'  => $this->unplaced_files,
			'recheck_seconds' => $this->recheck_seconds,
			'address'         => '' === $this->address ? null : $this->address,
		);
	}

	/**
	 * @param mixed $value Decoded value.
	 * @return string An https address with a host and no space, else ''.
	 */
	private static function address_of( $value ): string {
		if ( ! is_string( $value ) || 2048 < strlen( $value ) || 1 !== preg_match( '#\Ahttps://[^\s/?\#]+(?:[/?\#]\S*)?\z#', $value ) ) {
			return '';
		}

		return false !== filter_var( $value, FILTER_VALIDATE_URL ) ? $value : '';
	}

	/**
	 * @param mixed $value Decoded value.
	 * @return string|null An ISO 8601 time with a zone, else null.
	 */
	private static function time_of( $value ): ?string {
		return is_string( $value ) && 1 === preg_match( '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/', $value ) ? $value : null;
	}
}
