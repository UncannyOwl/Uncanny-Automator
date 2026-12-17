<?php
namespace Uncanny_Automator\App_Integrations;

/**
 * The writes of an app action moving from `/v2` to `/v3`. On `/v3` a write
 * carries an Idempotency-Key of its own, and it may go to the background,
 * where the step waits for the job. A write that goes to `/v2` goes out as it
 * always did: no key (the caller asks for one only on `/v3`) and never in the
 * background. The caller sets the route before it asks for the background
 * key, so the key follows the route the write is about to take.
 *
 * Each run whose write went to `/v3` tells the gate that deletes the local
 * token once `/v3` is proven ({@see App_Local_Token_Retirement}) how it went:
 * a completed run, with its duration from the moment the call went out to its
 * answer, or a run the answer left failed. A write the platform took as a job
 * tells it when the job completes, timed from the same send.
 *
 * For an `App_Action` whose caller is an {@see App_V3_Route_Caller} and whose
 * helpers use {@see App_V3_Route_Helpers}. The action still says how a job
 * finishes: `Background_Job_Without_Tokens`, or a `process_job()` of its own.
 *
 * @property App_V3_Route_Caller $api
 * @property App_Helpers         $helpers
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
trait App_V3_Route_Writes {

	/**
	 * The background key of a `/v3` write; none on `/v2`.
	 *
	 * @return string|null
	 */
	public function background_dispatch_key(): ?string {

		if ( ! $this->api instanceof App_V3_Route_Caller || ! $this->api->endpoint_is_v3() ) {
			return null;
		}

		return parent::background_dispatch_key();
	}

	/**
	 * A write the platform takes as a job remembers when it went out, for
	 * its completion.
	 *
	 * @param mixed $response What the api caller returned.
	 *
	 * @return bool
	 */
	protected function deferred( $response ): bool {

		$write = $this->api instanceof App_V3_Route_Caller ? $this->api->last_v3_write( $this ) : null;

		if ( null !== $write ) {
			$this->remember( 'v3_sent_ms', $write['sent_ms'] );
		}

		return parent::deferred( $response );
	}

	/**
	 * Tell the gate how this run's `/v3` write went. A run that waits for its
	 * job is told when the job completes; a run on `/v2` tells nothing.
	 *
	 * @param mixed $result What process_action() returned.
	 *
	 * @return mixed
	 */
	protected function settle_result( $result ) {

		$settled = parent::settle_result( $result );
		$write   = $this->api instanceof App_V3_Route_Caller ? $this->api->last_v3_write( $this, true ) : null;

		if ( null === $write || ! empty( $this->action_data['completed_awaiting'] ) ) {
			return $settled;
		}

		$gate = $this->helpers->local_token_retirement();

		if ( true === $settled ) {
			$gate->record_action( (string) $this->get_action_code(), $write['ms'] );
		} elseif ( false === $settled && $write['answered'] ) {
			// The platform answered, and the action still failed on what it said; a refused call is already recorded.
			$gate->record_failure();
		}

		return $settled;
	}

	/**
	 * Finish the job, then tell the gate: a failed job is a failed `/v3` call,
	 * a completed one completes the action, timed from its send.
	 *
	 * @param int                  $user_id     The user the run executes as.
	 * @param array                $action_data The action data.
	 * @param int                  $recipe_id   The recipe.
	 * @param array                $args        The run's trigger args.
	 * @param array<string, mixed> $parsed      The parsed field values.
	 * @param array<string, mixed> $remembered  The values remembered at dispatch.
	 * @param array<string, mixed> $result      The sync-shaped envelope; `error` present on failure.
	 *
	 * @return void
	 */
	public function complete_job( $user_id, array $action_data, $recipe_id, array $args, array $parsed, array $remembered, array $result ) {

		parent::complete_job( $user_id, $action_data, $recipe_id, $args, $parsed, $remembered, $result );

		$gate = $this->helpers->local_token_retirement();

		if ( isset( $result['error'] ) ) {
			$gate->record_failure();
			return;
		}

		// Done with a step the platform skipped: neither proof nor failure.
		if ( ! empty( $result['warnings'] ) ) {
			return;
		}

		$ms = isset( $remembered['v3_sent_ms'] ) ? (int) round( $gate->now_ms() - (float) $remembered['v3_sent_ms'] ) : 0;
		$gate->record_action( (string) $this->get_action_code(), $ms, true );
	}
}
