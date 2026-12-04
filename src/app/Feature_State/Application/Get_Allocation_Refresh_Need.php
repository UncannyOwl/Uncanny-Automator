<?php
/**
 * Ask whether this site needs a new allocation observation now.
 *
 * @package Uncanny_Automator
 * @since 8.1.2
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Feature_State\Application;

use Uncanny_Automator\App\Feature_State\Domain\Allocation_Observation_Lifetime;
use Uncanny_Automator\App\Feature_State\Ports\Allocation_Observation_Port;
use Uncanny_Automator\App\Feature_State\Ports\Allocation_Requirement_Port;
use Uncanny_Automator\App\Feature_State\Ports\Policy_State_Port;

/**
 * Compares the stored observation's age with the lifetime of the site's row.
 *
 * This query makes no request and changes nothing. The caller owns the retry
 * marker, the refresh lease, and the choice of when to send the request.
 */
final class Get_Allocation_Refresh_Need {

	public const NOT_NEEDED = 'not_needed';
	public const FRESH      = 'fresh';

	/**
	 * A new observation is due, and what is stored still resolves the site's
	 * row. A page can be built from it while the new observation is fetched.
	 */
	public const DUE = 'due';

	/**
	 * A new observation is due, and nothing stored resolves the site's row.
	 * A page built now would fall back to the saved feature state, or to
	 * all-hidden when there is none.
	 */
	public const DUE_UNRESOLVED = 'due_unresolved';

	private Allocation_Requirement_Port $requirements;
	private Policy_State_Port $policy_states;
	private Allocation_Observation_Port $observations;

	/**
	 * Store the dependencies without reading site state during construction.
	 *
	 * @param Allocation_Requirement_Port $requirements  Whether this site's license reads an allocation.
	 * @param Policy_State_Port           $policy_states Current policy-row provider.
	 * @param Allocation_Observation_Port $observations  Stored observation age.
	 */
	public function __construct(
		Allocation_Requirement_Port $requirements,
		Policy_State_Port $policy_states,
		Allocation_Observation_Port $observations
	) {
		$this->requirements  = $requirements;
		$this->policy_states = $policy_states;
		$this->observations  = $observations;
	}

	/**
	 * Get the need for a new observation.
	 *
	 * @return string One of NOT_NEEDED, FRESH, DUE, or DUE_UNRESOLVED.
	 */
	public function execute(): string {
		if ( ! $this->license_reads_an_allocation() ) {
			return self::NOT_NEEDED;
		}

		list( $lifetime, $resolved ) = $this->lifetime_for_current_row();

		try {
			$age = $this->observations->age_in_seconds();
		} catch ( \Throwable $error ) {
			unset( $error );
			$age = null;
		}

		if ( null !== $age && $age < $lifetime ) {
			return self::FRESH;
		}

		return $resolved ? self::DUE : self::DUE_UNRESOLVED;
	}

	/**
	 * Get how long one observation answers this site, for a screen that tells
	 * a person when the next check happens.
	 *
	 * @since 8.1.2
	 *
	 * @return int|null Seconds, or null when the license reads no allocation.
	 */
	public function lifetime_in_seconds(): ?int {
		if ( ! $this->license_reads_an_allocation() ) {
			return null;
		}

		return $this->lifetime_for_current_row()[0];
	}

	/**
	 * Check whether what is stored resolves the site's row.
	 *
	 * A fresh observation can still leave the row unresolved, for example when
	 * the service left out a fact the row depends on.
	 *
	 * @since 8.1.2
	 *
	 * @return bool False also for a license that reads no allocation and cannot be read.
	 */
	public function row_is_resolved(): bool {
		return $this->lifetime_for_current_row()[1];
	}

	/**
	 * Get the lifetime for the site's row, and whether the row was resolved.
	 *
	 * @return array{0: int, 1: bool}
	 */
	private function lifetime_for_current_row(): array {
		try {
			return array( Allocation_Observation_Lifetime::for_state( $this->policy_states->get_state() ), true );
		} catch ( \Throwable $error ) {
			// The row cannot be resolved, most often because no observation is stored
			// yet. Keep asking at the short interval until one resolves it.
			unset( $error );

			return array( Allocation_Observation_Lifetime::for_unresolved_state(), false );
		}
	}

	/**
	 * Check whether an answer from execute() asks for a new observation.
	 *
	 * @param string $need Answer from execute().
	 *
	 * @return bool
	 */
	public static function is_due( string $need ): bool {
		return self::DUE === $need || self::DUE_UNRESOLVED === $need;
	}

	/**
	 * Ask the license facts, treating unreadable facts as reading an allocation.
	 *
	 * Unreadable facts leave the row unresolved either way. Asking again is the
	 * behaviour the site had before this query existed, and it ends as soon as
	 * the facts can be read.
	 *
	 * @return bool
	 */
	private function license_reads_an_allocation(): bool {
		try {
			return $this->requirements->reads_allocation();
		} catch ( \Throwable $error ) {
			unset( $error );

			return true;
		}
	}
}
