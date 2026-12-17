<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Async_Jobs;

/**
 * Mints deterministic idempotency keys for async action dispatch.
 *
 * Same (recipe_log_id, action_id, retry_seq) → same key, every time. The
 * platform's V2AsyncDispatch / V3 async chassis uses (license_id, key) as
 * the 12h dedup tuple per Contract D — non-deterministic keys would burn
 * cache slots without delivering dedup, and retries on the SAME logical
 * step would dispatch as fresh jobs instead of returning the original
 * job_id.
 *
 * Format: `iak_<32-hex>` where the hex is sha256(site_uuid . payload)
 * truncated to 32 chars. The site_uuid prefix scopes keys to this site,
 * preventing accidental cross-site collisions if a key ever leaks into
 * shared storage. The literal `iak_` prefix (idempotent action key) is
 * for log-grep readability — `Idempotency-Key: iak_…` is unambiguous in
 * platform logs.
 *
 * Persisted to wp_uap_async_jobs.idempotency_key alongside the job_id
 * the platform returns, so recovery polling can correlate a stale job_id
 * back to its key for retry-safe resume.
 *
 * Two minters live on this class — `mint()` for v2 / non-upload v3 async
 * dispatch (carries retry_seq + site_uuid), `mint_for_upload()` for
 * upload-class actions whose 24h R6 cache requires bit-for-bit canonical
 * alignment with the platform's file-transfer spec (`<run>:<act>` only,
 * no retry_seq, no site_uuid prefix). The split is deliberate: bumping
 * retry_seq on an upload would mint a different key on a transient
 * network blip, defeat the platform's same-key-same-body cache, and
 * upload the file twice.
 *
 * @since 8.0.0
 */
final class Idempotency_Key_Minter {

	private const PREFIX = 'iak_';

	/**
	 * Mint a deterministic key.
	 *
	 * @param int $recipe_log_id Authoritative run identifier.
	 * @param int $action_id     Recipe-builder action ID (the action step's post ID).
	 * @param int $retry_seq     Retry sequence — bump on intentional re-dispatch
	 *                           (e.g. user-triggered retry of a failed step).
	 *                           Default 0 for first attempt.
	 *
	 * @return string
	 */
	public function mint( int $recipe_log_id, int $action_id, int $retry_seq = 0 ): string {

		$payload = sprintf( '%d:%d:%d', $recipe_log_id, $action_id, $retry_seq );
		$scope   = (string) automator_get_option( 'automator_site_uuid', '' );
		$digest  = hash( 'sha256', $scope . '|' . $payload );

		return self::PREFIX . substr( $digest, 0, 32 );
	}

	/**
	 * Mint an upload-spec-aligned key for upload-class actions.
	 *
	 * Per the platform's file-transfer R6 contract, the upload pathway
	 * uses a canonical string of `"<recipe_log_id>:<action_id>"` (no
	 * retry_seq, no site_uuid prefix) so retries on the same logical
	 * (run, action) hash to the same key. The platform's IdempotencyKey
	 * middleware then replays the cached 202 response on retry instead
	 * of dispatching again — preventing duplicate uploads on transient
	 * network failures.
	 *
	 * site_uuid is omitted because the platform middleware already
	 * scopes by `license_id`, making the prefix redundant. retry_seq is
	 * omitted because user-triggered "retry this step" on an upload
	 * MUST hit the cache; bumping the seq would defeat the dedup and
	 * the file would upload twice.
	 *
	 * Existing `mint()` (with retry_seq + site_uuid) stays in use for
	 * non-upload async dispatch (Slack, CREATE_FOLDER, etc.) — those
	 * flows aren't validated by R6's body-hash matching, so the extra
	 * inputs are harmless.
	 *
	 * @param int $recipe_log_id Authoritative run identifier.
	 * @param int $action_id     Recipe-builder action ID (the action step's post ID).
	 *
	 * @return string `iak_<32-hex>` where the hex is sha256("<run>:<act>") truncated.
	 */
	public function mint_for_upload( int $recipe_log_id, int $action_id ): string {

		$payload = sprintf( '%d:%d', $recipe_log_id, $action_id );
		$digest  = hash( 'sha256', $payload );

		return self::PREFIX . substr( $digest, 0, 32 );
	}

	/**
	 * Mint the upload key of one loop item.
	 *
	 * The loop's items share one recipe run and one action, so `<run>:<act>`
	 * would give every item the same key and the platform would refuse the
	 * second upload as a collision with a different body (422). The key adds
	 * what names the item: the loop, its process, the user and the entity.
	 * The same item sent again carries the same key.
	 *
	 * @since 8.3.0
	 *
	 * @param int    $recipe_log_id Authoritative run identifier.
	 * @param int    $action_id     Recipe-builder action ID.
	 * @param int    $loop_id       The loop item's id.
	 * @param string $process       The loop's process (filter id).
	 * @param int    $user_id       The loop's user.
	 * @param int    $entity_id     The loop's entity.
	 *
	 * @return string `iak_<32-hex>`.
	 */
	public function mint_for_loop_upload( int $recipe_log_id, int $action_id, int $loop_id, string $process, int $user_id, int $entity_id ): string {

		$payload = sprintf( '%d:%d:loop:%d:%s:%d:%d', $recipe_log_id, $action_id, $loop_id, $process, $user_id, $entity_id );

		return self::PREFIX . substr( hash( 'sha256', $payload ), 0, 32 );
	}

	/**
	 * Mint the upload key of a run outside a recipe (one run of an action the
	 * Agent started). The run's own id names it, so a retry inside the run
	 * carries the same key and the next run another.
	 *
	 * @since 8.3.0
	 *
	 * @param string $execution_id The run's id.
	 *
	 * @return string `iak_<32-hex>`.
	 */
	public function mint_for_outside_recipe_upload( string $execution_id ): string {

		$digest = hash( 'sha256', 'upload:outside:' . $execution_id );

		return self::PREFIX . substr( $digest, 0, 32 );
	}

	/**
	 * The run and action numbers a run outside a recipe signs its source link
	 * and source token with.
	 *
	 * The file link and the platform's source token both carry a positive run
	 * and action number, and the link's verifier refuses 0. A run outside a
	 * recipe has neither, so both are derived from its id: positive 28-bit
	 * numbers, the same for the same id, and covered by the link's signature
	 * like any others, so verification is as strict as for a recipe.
	 *
	 * @since 8.3.0
	 *
	 * @param string $execution_id The run's id.
	 *
	 * @return array{run: int, act: int}
	 */
	public function outside_recipe_upload_ids( string $execution_id ): array {

		$run = hexdec( substr( hash( 'sha256', 'upload:run:' . $execution_id ), 0, 7 ) );
		$act = hexdec( substr( hash( 'sha256', 'upload:act:' . $execution_id ), 0, 7 ) );

		return array(
			'run' => 1 + (int) $run,
			'act' => 1 + (int) $act,
		);
	}
}
