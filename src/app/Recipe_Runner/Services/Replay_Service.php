<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Recipe_Runner\Services;

use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Infrastructure\Database\Database;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Execution_Log_Store;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Run_Snapshot_Store;
use Uncanny_Automator\App\Recipe_Runner\Background\Background_Actions_Setting;
use Uncanny_Automator\App\Recipe_Runner\Dtos\Pipeline_Result;

/**
 * Prepares a recipe replay from a stored run snapshot.
 *
 * Extracted from Recipe_Runner — handles snapshot loading, log creation,
 * trigger log/meta duplication, replay provenance recording, and the
 * replay's own run context. Returns an execution-ready Pipeline_Result that
 * the Runner feeds into stages 3-5.
 *
 * @package Uncanny_Automator\App\Recipe_Runner\Services
 * @since   7.3
 */
final class Replay_Service {

	/**
	 * Halt code: the run is itself a replay. A replay is never replayed in turn; its original run is.
	 *
	 * @since 8.3.0
	 */
	public const REFUSED_REPLAY_OF_REPLAY = 'replay_of_replay';

	/**
	 * Halt code: the run has no snapshot, or it expired.
	 *
	 * @since 8.3.0
	 */
	public const REFUSED_NO_SNAPSHOT = 'replay_no_snapshot';

	/**
	 * Halt code: the recorded run was deleted, even if its snapshot remains.
	 *
	 * @since 8.3.0
	 */
	public const REFUSED_RUN_DELETED = 'replay_run_deleted';

	/**
	 * Halt code: the snapshot names no recipe.
	 *
	 * @since 8.3.0
	 */
	public const REFUSED_NO_RECIPE = 'replay_no_recipe';

	/**
	 * Halt code: the user has completed the recipe as many times as it allows.
	 *
	 * @since 8.3.0
	 */
	public const REFUSED_COMPLETION_LIMIT = 'replay_completion_limit';

	/**
	 * Meta keys copied from the original recipe log to the replay.
	 * These are recipe-structure metadata that the REST log viewer needs.
	 */
	private const STRUCTURE_META_KEYS = array( 'actions_flow', 'triggers_logic' );

	/**
	 * @var Run_Snapshot_Store
	 */
	private Run_Snapshot_Store $snapshot_store;

	/**
	 * @var Recipe_Log_Manager
	 */
	private Recipe_Log_Manager $log_manager;

	/**
	 * @var Execution_Log_Store
	 */
	private Execution_Log_Store $log_store;

	/**
	 * @param Run_Snapshot_Store|null  $snapshot_store Optional snapshot store.
	 * @param Recipe_Log_Manager|null  $log_manager    Optional log manager.
	 * @param Execution_Log_Store|null $log_store      Optional execution log store.
	 */
	public function __construct(
		?Run_Snapshot_Store $snapshot_store = null,
		?Recipe_Log_Manager $log_manager = null,
		?Execution_Log_Store $log_store = null
	) {
		$this->snapshot_store = $snapshot_store ?? Database::get_run_snapshot_store();
		$this->log_manager    = $log_manager ?? new Recipe_Log_Manager();
		$this->log_store      = $log_store ?? Database::get_execution_log_store();
	}

	/**
	 * Prepare a replay from a snapshot — everything except stage execution.
	 *
	 * Refuses a run that is itself a replay, loads the snapshot, creates a new
	 * recipe log, duplicates trigger logs and meta, records replay provenance,
	 * stores the replay's snapshot as its run context, and returns an
	 * execution-ready Pipeline_Result. The caller (Recipe_Runner) feeds this
	 * into execute_stages_from( 'action_run' ).
	 *
	 * The replay's snapshot is run context only: a background app action in the
	 * replay completes from it when its job reports
	 * (Recipe_Runner::complete_background_action()). The replay is still never
	 * replayed in turn, because the refusal keys on its provenance, not on the
	 * snapshot; its original run can be, while the original's snapshot lasts.
	 *
	 * A refused replay is halted with one of the REFUSED_* codes.
	 *
	 * A run whose uap_recipe_log row is gone was deleted, and is never replayed, even while its snapshot outlives it.
	 *
	 * @since 8.0.0 Refuses a run whose log is gone.
	 *
	 * @param int $original_recipe_log_id The recipe log ID to replay.
	 *
	 * @return Pipeline_Result Ready for stage execution, or halted on error.
	 */
	public function prepare_replay( int $original_recipe_log_id ): Pipeline_Result {

		$original_row = $this->log_store->get_recipe_log_row( $original_recipe_log_id );

		// A replay is never replayed in turn. Checked first: a replay keeps a snapshot as run context, so the snapshot does not decide.
		if ( null !== $original_row && $this->names_a_source( $original_row, $original_recipe_log_id ) ) {
			$result = new Pipeline_Result();
			return $result->halt( 'The run is a replay; a replay cannot be replayed.', self::REFUSED_REPLAY_OF_REPLAY );
		}

		$snapshot_vo = $this->snapshot_store->get( $original_recipe_log_id );

		if ( null === $snapshot_vo ) {
			$result = new Pipeline_Result();
			return $result->halt( 'Snapshot not found or expired.', self::REFUSED_NO_SNAPSHOT );
		}

		if ( null === $original_row ) {
			$result = new Pipeline_Result();
			return $result->halt( 'The run was deleted, so it cannot be replayed.', self::REFUSED_RUN_DELETED );
		}

		$snapshot  = $snapshot_vo->to_array();
		$recipe_id = (int) ( $snapshot['recipe_id'] ?? 0 );
		$user_id   = (int) ( $snapshot['user_id'] ?? 0 );

		// A snapshot without a recipe cannot be replayed: there is nothing to run.
		if ( 0 === $recipe_id ) {
			$result = new Pipeline_Result();
			return $result->halt( 'The snapshot names no recipe.', self::REFUSED_NO_RECIPE );
		}

		// 1. Create new recipe log (handles locking, run_number, log_number).
		// insert_recipe_log() returns null only when the user has used up the recipe's completions.
		$new_log_id = $this->log_manager->insert_recipe_log( $recipe_id, $user_id );

		if ( null === $new_log_id ) {
			$result = new Pipeline_Result();
			return $result->halt( 'The user has completed this recipe the maximum number of times it allows.', self::REFUSED_COMPLETION_LIMIT );
		}

		$run_number = $this->log_store->get_recipe_run_number( $new_log_id ) ?? 1;

		// Copy structure metadata (actions_flow, triggers_logic) for the log viewer.
		$this->log_store->copy_recipe_log_meta( $original_recipe_log_id, $new_log_id, $recipe_id, self::STRUCTURE_META_KEYS );

		// Record replay provenance. Written before the replay's snapshot, so the replay is never replayable.
		$this->log_store->add_recipe_log_meta( $recipe_id, $new_log_id, 'replay_source', (string) $original_recipe_log_id );

		// 2. Rebuild trigger logs + copy meta from snapshot.
		$rebuilt = $this->rebuild_trigger_context( $snapshot, $new_log_id, $run_number, $recipe_id, $user_id, $original_recipe_log_id );

		// 3. Store the replay's run context before its actions run, as a run's trigger completion does.
		$this->capture_run_context( $new_log_id, $recipe_id, $user_id, $run_number, $rebuilt['args'], $rebuilt['triggers'] );

		// 4. Build execution-ready result.
		$result = new Pipeline_Result();
		$result->set_execution_ready( $recipe_id, $user_id, $new_log_id, $rebuilt['args'] );

		/** This action is documented in src/app/Recipe_Runner/Stages/Trigger_Complete_Stage.php */
		Dispatcher::action( 'automator_recipe_run_started', $recipe_id, $user_id, $new_log_id, $result->get_execution_args() );

		return $result;
	}

	/**
	 * Rebuild trigger log entries and meta from the snapshot.
	 *
	 * Creates new trigger log rows (marked complete) and copies all meta
	 * rows so the token parser can resolve values for the replayed run.
	 *
	 * @param array $snapshot                 The snapshot data.
	 * @param int   $new_log_id              The new recipe log ID.
	 * @param int   $run_number              The run number for the new log.
	 * @param int   $recipe_id               The recipe ID.
	 * @param int   $user_id                 The user ID.
	 * @param int   $original_recipe_log_id  The original recipe log ID.
	 *
	 * @return array{args: array, triggers: array<int, array{trigger_id: int, trigger_log_id: int, meta_rows: array}>}
	 *               The rebuilt trigger args, and the rebuilt triggers in snapshot shape.
	 */
	private function rebuild_trigger_context( array $snapshot, int $new_log_id, int $run_number, int $recipe_id, int $user_id, int $original_recipe_log_id ): array {

		$args                  = $snapshot['trigger_args'] ?? array();
		$args['recipe_log_id'] = $new_log_id;
		$args['run_number']    = $run_number;
		$args['replay_source'] = $original_recipe_log_id;
		$args['recipe_id']     = $recipe_id;
		$args['user_id']       = $user_id;

		$triggers = $snapshot['triggers'] ?? array();
		$rebuilt  = array();

		foreach ( $triggers as $trigger_data ) {

			$trigger_id = (int) ( $trigger_data['trigger_id'] ?? 0 );

			if ( 0 === $trigger_id ) {
				continue;
			}

			// Create new trigger log entry (marked complete — triggers already validated).
			$new_trigger_log_id = $this->log_store->add_trigger(
				$user_id,
				$trigger_id,
				$recipe_id,
				true,
				$new_log_id
			);

			if ( 0 === $new_trigger_log_id ) {
				continue;
			}

			// Copy trigger meta rows — this is what the token parser reads.
			$meta_rows = $trigger_data['meta_rows'] ?? array();

			foreach ( $meta_rows as $meta ) {
				$this->log_store->add_trigger_meta(
					$trigger_id,
					$new_trigger_log_id,
					$run_number,
					array(
						'user_id'        => $user_id,
						'trigger_id'     => $trigger_id,
						'trigger_log_id' => $new_trigger_log_id,
						'run_number'     => $run_number,
						'meta_key'       => $meta['meta_key'] ?? '',
						'meta_value'     => $meta['meta_value'] ?? '',
					)
				);
			}

			$rebuilt[ $trigger_id ] = array(
				'trigger_id'     => $trigger_id,
				'trigger_log_id' => $new_trigger_log_id,
				'meta_rows'      => $meta_rows,
			);

			// Set the trigger context for token resolution.
			$args['trigger_id']     = $trigger_id;
			$args['trigger_log_id'] = $new_trigger_log_id;

			// Build recipe_triggers array for multi-trigger support.
			$args['recipe_triggers'][ $trigger_id ] = array(
				'recipe_id'      => $recipe_id,
				'recipe_log_id'  => $new_log_id,
				'trigger_id'     => $trigger_id,
				'trigger_log_id' => $new_trigger_log_id,
				'user_id'        => $user_id,
				'run_number'     => $run_number,
				'meta'           => $args['meta'] ?? '',
				'code'           => $args['code'] ?? '',
			);
		}

		return array(
			'args'     => $args,
			'triggers' => $rebuilt,
		);
	}

	/**
	 * Store the replay's snapshot as its run context, shaped as Trigger_Complete_Stage::capture_run_snapshot() shapes
	 * a run's and kept for as long: a background app action in the replay rebuilds the run's args from it when its
	 * job reports. It does not make the replay replayable: prepare_replay() refuses a replay by its provenance.
	 *
	 * @since 8.3.0
	 *
	 * @param int   $new_log_id The replay's recipe log ID.
	 * @param int   $recipe_id  The recipe ID.
	 * @param int   $user_id    The user ID.
	 * @param int   $run_number The replay's run number.
	 * @param array $args       The replay's trigger args.
	 * @param array $triggers   The rebuilt triggers, keyed by trigger ID.
	 *
	 * @return void
	 */
	private function capture_run_context( int $new_log_id, int $recipe_id, int $user_id, int $run_number, array $args, array $triggers ): void {

		// Log IDs are run-specific: the background completion puts them back from the run and its triggers.
		unset( $args['recipe_log_id'], $args['trigger_log_id'] );

		$snapshot = array(
			'recipe_id'    => $recipe_id,
			'user_id'      => $user_id,
			'run_number'   => $run_number,
			'trigger_args' => $args,
			'triggers'     => $triggers,
		);

		$this->snapshot_store->capture( $new_log_id, $recipe_id, $user_id, $snapshot, Run_Snapshot_Store::DEFAULT_TTL_HOURS, ! Background_Actions_Setting::enabled() );
	}

	/**
	 * Whether the run is itself a replay: it names the run it replayed. A run whose row is gone is not answered as a
	 * replay; it cannot be replayed for being deleted.
	 *
	 * @since 8.3.0
	 *
	 * @param int $recipe_log_id The recipe log ID.
	 *
	 * @return bool
	 */
	public function is_replay( int $recipe_log_id ): bool {
		$row = $this->log_store->get_recipe_log_row( $recipe_log_id );

		return null !== $row && $this->names_a_source( $row, $recipe_log_id );
	}

	/**
	 * Whether the run's meta names the run it replayed. Read through the run's recipe: the run-meta table is indexed on
	 * recipe_id, not on recipe_log_id, so a lookup without it reads every run's meta.
	 *
	 * @since 8.3.0
	 *
	 * @param object $row           The run's uap_recipe_log row.
	 * @param int    $recipe_log_id The recipe log ID.
	 *
	 * @return bool
	 */
	private function names_a_source( object $row, int $recipe_log_id ): bool {
		return $this->log_store->has_recipe_log_meta( (int) $row->automator_recipe_id, $recipe_log_id, 'replay_source' );
	}
}
