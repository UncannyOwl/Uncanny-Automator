<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform\Dispatch;

/**
 * The `Idempotency-Key` of one plain (not background) write an action makes on
 * the Automator App Platform.
 *
 * The platform records the answer to a write under its key for 24 hours, a
 * refusal included, and answers the same key with that record; a request that
 * took the key and never recorded an answer is not run again. So the key names
 * exactly one logical write of one attempt:
 *
 * - the run: its `recipe_log_id`;
 * - the step: the action's `ID`;
 * - the attempt: the action log row the runner made for this execution
 *   (`action_log_id`), or, inside a loop, the loop item, the loop's process and
 *   the entity (an action in a loop has no action log row);
 * - how the write is reached: the run itself, a retry of a write the site
 *   deferred (its job id), or the completion of a background job (its job id);
 * - which write of that execution it is, counted from 0, so a second write
 *   gets its own key.
 *
 * The same write sent again in the same attempt (connection repair, a resumed
 * loop item, a site-job retry) carries the same key and is deduplicated. A new
 * run (a replay makes one), another step, another loop item or entity, or
 * another job gets another key. A manual resend replays the logged request,
 * which keeps no headers, so it never reuses a key: a resend to `/v3` carries
 * a fresh one of its own ({@see \Uncanny_Automator\Resend_Action_Service::resend_action()}).
 *
 * When the action data does not say which run, step and attempt a write
 * belongs to, there is nothing to name it by, and no key is made. A run
 * outside a recipe is named by the id it was started with instead
 * ({@see self::for_write_outside_recipe()}).
 *
 * @internal Collaborator of {@see \Uncanny_Automator\App_Integrations\Automator_Platform\Caller}; not part of the plugin's API.
 *
 * @since 8.3.0
 */
final class Write_Idempotency_Key {

	/**
	 * The write is made by the action's run.
	 */
	public const PHASE_RUN = 'run';

	/**
	 * The write is made by a retry of a write the site deferred ({@see \Uncanny_Automator\Recipe\App_Action::retry_site_job()}).
	 */
	public const PHASE_SITE_JOB = 'site_job';

	/**
	 * The write is made while a background job the platform ran is completed
	 * ({@see \Uncanny_Automator\Recipe\App_Action::complete_job()}).
	 */
	public const PHASE_JOB = 'job';

	private const PREFIX = 'iak_';

	private const PHASES = array( self::PHASE_RUN, self::PHASE_SITE_JOB, self::PHASE_JOB );

	/**
	 * The key of one write, or null when the action data does not name its run,
	 * step and attempt.
	 *
	 * @param array<string, mixed> $action_data The action's data for this execution.
	 * @param string               $phase       One of the PHASE_* constants.
	 * @param int                  $sequence    Which write of the execution, from 0.
	 *
	 * @return string|null `iak_` and 32 hex characters.
	 *
	 * @throws \InvalidArgumentException When the phase is unknown or the sequence is negative.
	 */
	public static function for_write( array $action_data, string $phase, int $sequence ): ?string {

		if ( ! in_array( $phase, self::PHASES, true ) ) {
			throw new \InvalidArgumentException( sprintf( 'Unknown write phase "%s".', esc_html( $phase ) ) );
		}

		if ( $sequence < 0 ) {
			throw new \InvalidArgumentException( 'A write sequence is 0 or more.' );
		}

		$recipe_log_id = self::positive_int( $action_data['recipe_log_id'] ?? null );
		$action_id     = self::positive_int( $action_data['ID'] ?? null );
		$attempt       = self::attempt( $action_data, $phase );

		if ( 0 === $recipe_log_id || 0 === $action_id || null === $attempt ) {
			return null;
		}

		return self::key( sprintf( 'write:%s:%d:%d:%s:%d', $phase, $recipe_log_id, $action_id, $attempt, $sequence ) );
	}

	/**
	 * The key of one write of a run outside a recipe: one run of an action
	 * that no recipe started (one click of the Agent's "run this action",
	 * through {@see \Uncanny_Automator\App\Application\Sub_Tooling\Action_Executor}).
	 * Such a run has no recipe log, step or action log row to be named by, so
	 * whatever starts it gives it an id of its own, once per run: every write
	 * of the run is keyed by that id and which write it is, so a retry inside
	 * the run (a connection repair) carries the same key, and the next run
	 * another. A run outside a recipe has no site job or background job, so
	 * it has only the run's phase.
	 *
	 * @since 8.3.0
	 *
	 * @param string $run_id   The run's id; another for every run.
	 * @param int    $sequence Which write of the run, from 0.
	 *
	 * @return string `iak_` and 32 hex characters.
	 *
	 * @throws \InvalidArgumentException When the run has no id or the sequence is negative.
	 */
	public static function for_write_outside_recipe( string $run_id, int $sequence ): string {

		$run_id = trim( $run_id );

		if ( '' === $run_id ) {
			throw new \InvalidArgumentException( 'A run outside a recipe is named by its id.' );
		}

		if ( $sequence < 0 ) {
			throw new \InvalidArgumentException( 'A write sequence is 0 or more.' );
		}

		return self::key( sprintf( 'write:%s:outside:%s:%d', self::PHASE_RUN, $run_id, $sequence ) );
	}

	/**
	 * The key of a write's payload, scoped to this site.
	 *
	 * @param string $payload What names the write.
	 *
	 * @return string `iak_` and 32 hex characters.
	 */
	private static function key( string $payload ): string {

		$scope = (string) automator_get_option( 'automator_site_uuid', '' );

		return self::PREFIX . substr( hash( 'sha256', $scope . '|' . $payload ), 0, 32 );
	}

	/**
	 * Which attempt of the step the write belongs to, or null when the data does
	 * not say.
	 *
	 * @param array<string, mixed> $action_data The action's data.
	 * @param string               $phase       The phase.
	 *
	 * @return string|null
	 */
	private static function attempt( array $action_data, string $phase ): ?string {

		$execution = isset( $action_data['loop'] )
			? self::loop_item( $action_data['loop'] )
			: self::action_log( $action_data['action_log_id'] ?? null );

		if ( null === $execution || self::PHASE_RUN === $phase ) {
			return $execution;
		}

		$job_id = is_scalar( $action_data['background_job_id'] ?? null ) ? trim( (string) $action_data['background_job_id'] ) : '';

		return '' !== $job_id ? $execution . ':job:' . $job_id : null;
	}

	/**
	 * The execution an action log row names: `log:<id>`.
	 *
	 * @param mixed $action_log_id The row's id.
	 *
	 * @return string|null
	 */
	private static function action_log( $action_log_id ): ?string {

		$id = self::positive_int( $action_log_id );

		return 0 !== $id ? 'log:' . $id : null;
	}

	/**
	 * The execution a loop item names: the loop, its process, the user and the
	 * entity, the values the loop's entry row is found by.
	 *
	 * @param mixed $loop The action data's `loop`: user_id, entity_id, loop_item (id, filter_id, …).
	 *
	 * @return string|null `loop:<loop id>:<process>:<user>:<entity>`.
	 */
	private static function loop_item( $loop ): ?string {

		if ( ! is_array( $loop ) || ! is_array( $loop['loop_item'] ?? null ) ) {
			return null;
		}

		$loop_id = self::positive_int( $loop['loop_item']['id'] ?? null );
		$process = is_scalar( $loop['loop_item']['filter_id'] ?? null ) ? trim( (string) $loop['loop_item']['filter_id'] ) : '';

		if ( 0 === $loop_id || '' === $process || ! is_numeric( $loop['entity_id'] ?? null ) || ! is_numeric( $loop['user_id'] ?? null ) ) {
			return null;
		}

		return sprintf( 'loop:%d:%s:%d:%d', $loop_id, $process, (int) $loop['user_id'], (int) $loop['entity_id'] );
	}

	/**
	 * A positive whole number, else 0.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int
	 */
	private static function positive_int( $value ): int {

		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		return is_string( $value ) && ctype_digit( $value ) ? (int) $value : 0;
	}
}
