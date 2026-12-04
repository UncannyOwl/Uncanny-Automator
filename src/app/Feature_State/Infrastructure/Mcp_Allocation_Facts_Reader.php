<?php
/**
 * Cache-only MCP allocation-facts reader.
 *
 * @package Uncanny_Automator
 * @since 7.5.1.1
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Feature_State\Infrastructure;

use Uncanny_Automator\App\Feature_State\Domain\Allocation_Facts;
use Uncanny_Automator\App\Feature_State\Domain\Pending_First_Use_Allocation;
use Uncanny_Automator\App\Feature_State\Ports\Allocation_Observation_Port;
use Uncanny_Automator\App\Infrastructure\License\License_Manager;

/**
 * Reads allocation facts that the MCP refresh service stored locally.
 */
final class Mcp_Allocation_Facts_Reader implements Allocation_Observation_Port {

	public const TRANSIENT      = 'automator_llm_allocation_facts';
	public const SCHEMA_VERSION = 3;

	private License_Manager $licenses;

	/**
	 * @param License_Manager $licenses Automator license manager.
	 */
	public function __construct( License_Manager $licenses ) {
		$this->licenses = $licenses;
	}

	/**
	 * Read facts without an HTTP request.
	 *
	 * The key hash binds the cached response to the selected local license. This
	 * check also protects sites when another plugin writes the transient directly.
	 *
	 * @return Allocation_Facts
	 */
	public function read(): Allocation_Facts {
		return $this->facts_from( $this->stored_for_selected_license() );
	}

	/**
	 * Get the age of the observation the policy can read for the selected license.
	 *
	 * The age comes from this site's clock at the moment it stored the response.
	 * A stored time this site cannot trust counts as no observation, so the site
	 * asks again instead of treating the response as fresh.
	 *
	 * @since 8.1.2
	 *
	 * @return int|null
	 */
	public function age_in_seconds(): ?int {
		try {
			// One read supplies the license check, the facts and the stored time.
			// Another request can replace the transient between two reads.
			$cached = $this->stored_for_selected_license();
			$this->facts_from( $cached );
		} catch ( \Throwable $error ) {
			unset( $error );

			return null;
		}

		$fetched_at = $cached['fetched_at'] ?? null;
		$now        = time();

		if ( ! is_int( $fetched_at ) || $fetched_at > $now ) {
			return null;
		}

		return $now - $fetched_at;
	}

	/**
	 * Read the stored response once and accept it only for the selected license.
	 *
	 * @return array<string,mixed>
	 */
	private function stored_for_selected_license(): array {
		$license_key = trim( $this->licenses->get_key() );
		$cached      = get_transient( self::TRANSIENT );

		if ( '' === $license_key || ! is_array( $cached ) ) {
			throw new \UnexpectedValueException( 'The MCP allocation facts are not cached.' );
		}

		$cached_hash = $cached['license_key_hash'] ?? null;

		if (
			self::SCHEMA_VERSION !== ( $cached['schema_version'] ?? null )
			|| ! is_string( $cached_hash )
			|| ! hash_equals( hash( 'sha256', $license_key ), $cached_hash )
		) {
			throw new \UnexpectedValueException( 'The cached MCP allocation identity does not match the selected license.' );
		}

		return $cached;
	}

	/**
	 * Translate one accepted stored response into Domain facts.
	 *
	 * @param array<string,mixed> $cached Stored response accepted for the selected license.
	 *
	 * @return Allocation_Facts
	 */
	private function facts_from( array $cached ): Allocation_Facts {
		$response = Mcp_Allocation_Facts_Response::from_array( $cached['facts'] ?? null );
		$pending  = $response->pending_first_use_allocation();

		if ( Pending_First_Use_Allocation::PHASE_1_LITE === $pending ) {
			$pending_fact = Pending_First_Use_Allocation::phase_1_lite();
		} elseif ( Pending_First_Use_Allocation::LEGACY_HEAD_START === $pending ) {
			$pending_fact = Pending_First_Use_Allocation::legacy_head_start();
		} else {
			$pending_fact = Pending_First_Use_Allocation::none();
		}

		return Allocation_Facts::observed(
			$response->active_allocations(),
			$response->used_allocations(),
			$response->expired_allocations(),
			$pending_fact,
			$response->phase_1_lite_enrolled()
		);
	}
}
