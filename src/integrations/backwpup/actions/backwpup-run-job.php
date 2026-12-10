<?php

namespace Uncanny_Automator\Integrations\Backwpup;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Backwpup_Run_Job
 *
 * Starts a job the way BackWPup's own AI connector does: it refuses while another
 * job runs, then confirms the start by the marker file BackWPup writes when it
 * accepts one. A marker an earlier start left behind is cleared first, so only
 * this start can pass the check; when it can't be cleared, the job isn't
 * started.
 *
 * @package Uncanny_Automator
 * @since 8.2.0
 *
 * @property Backwpup_Helpers $item_helpers
 */
class Backwpup_Run_Job extends Action {

	/**
	 * Setup action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'BACKWPUP' );
		$this->set_action_code( 'BACKWPUP_RUN_JOB' );
		$this->set_action_meta( 'BACKWPUP_JOB' );
		$this->set_is_pro( false );
		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Backup job */
				esc_html_x( 'Run {{a backup job:%1$s}}', 'BackWPup', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Run {{a backup job}}', 'BackWPup', 'uncanny-automator' ) );
	}

	/**
	 * Options.
	 *
	 * @return array[]
	 */
	public function options() {
		return array( $this->item_helpers->get_job_field_strict( $this->get_action_meta() ) );
	}

	/**
	 * Output tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {

		return array(
			'JOB_ID'   => array(
				'name' => esc_html_x( 'Job ID', 'BackWPup', 'uncanny-automator' ),
				'type' => 'int',
			),
			'JOB_NAME' => array(
				'name' => esc_html_x( 'Job name', 'BackWPup', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * Process the action.
	 *
	 * @param int   $user_id     The user ID.
	 * @param array $action_data The action data.
	 * @param int   $recipe_id   The recipe ID.
	 * @param array $args        The arguments.
	 * @param array $parsed      The parsed values.
	 *
	 * @return bool
	 * @throws Action_Error_Exception When the job can't be started.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( ! class_exists( '\BackWPup_Job' ) || ! class_exists( '\BackWPup_Option' ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'BackWPup is not active.', 'BackWPup', 'uncanny-automator' ) );
		}

		$value = trim( (string) ( $parsed[ $this->get_action_meta() ] ?? '' ) );

		if ( '' === $value || ! ctype_digit( $value ) || 0 === (int) $value ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Select a backup job, or enter a backup job ID.', 'BackWPup', 'uncanny-automator' ) );
		}

		$job_id = (int) $value;

		if ( $this->item_helpers->is_job_running() ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'A backup job is already running. Please wait for it to complete before starting another.', 'BackWPup', 'uncanny-automator' ) );
		}

		if ( ! $this->item_helpers->job_exists( $job_id ) ) {
			throw Action_Error_Exception::not_found(
				sprintf(
					/* translators: %d: Backup job ID */
					esc_html_x( 'Backup job %d does not exist.', 'BackWPup', 'uncanny-automator' ),
					absint( $job_id )
				)
			);
		}

		$job_name = $this->item_helpers->get_job_name( $job_id );

		if ( ! $this->item_helpers->has_runnable_destination( $job_id ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: Backup job name */
					esc_html_x( 'No backup destination of %s is available or properly configured.', 'BackWPup', 'uncanny-automator' ),
					esc_html( $job_name )
				)
			);
		}

		if ( ! $this->item_helpers->clear_start_marker() ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'The backup was not started: the start marker an earlier start left in the BackWPup temp folder could not be deleted, so this start could not be confirmed.', 'BackWPup', 'uncanny-automator' ) );
		}

		$response = $this->item_helpers->start_job( $job_id );

		if ( is_wp_error( $response ) ) {
			throw Action_Error_Exception::execution_failed(
				sprintf(
					/* translators: %s: Error message */
					esc_html_x( 'The request to start the backup failed: %s', 'BackWPup', 'uncanny-automator' ),
					esc_html( $response->get_error_message() )
				)
			);
		}

		$this->item_helpers->wait_for_start();

		if ( ! $this->item_helpers->has_start_marker() ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'The backup process could not be started. Please try again.', 'BackWPup', 'uncanny-automator' ) );
		}

		$this->item_helpers->clear_start_marker();

		$this->hydrate_tokens(
			array(
				'JOB_ID'   => $job_id,
				'JOB_NAME' => $job_name,
			)
		);

		return true;
	}
}
