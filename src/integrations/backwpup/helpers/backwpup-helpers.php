<?php

namespace Uncanny_Automator\Integrations\Backwpup;

use BackWPup;
use BackWPup_Job;
use BackWPup_Option;
use Uncanny_Automator\Recipe\Abstract_Helpers;

/**
 * Class Backwpup_Helpers
 *
 * @package Uncanny_Automator
 */
class Backwpup_Helpers extends Abstract_Helpers {

	////////////////////////////////////////////////////////////
	// Remote data
	////////////////////////////////////////////////////////////

	/**
	 * Backup jobs for trigger pickers, "Any backup job" first.
	 *
	 * @param mixed $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_jobs( $request ): array {
		return $this->remote_data_success( $this->get_job_options( true ) );
	}

	/**
	 * Backup jobs for action pickers, no "Any".
	 *
	 * @param mixed $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_jobs_strict( $request ): array {
		return $this->remote_data_success( $this->get_job_options( false ) );
	}

	////////////////////////////////////////////////////////////
	// Fields
	////////////////////////////////////////////////////////////

	/**
	 * The backup job field for a trigger.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_job_field( $option_code ) {

		return array(
			'option_code'     => $option_code,
			'label'           => esc_html_x( 'Backup job', 'BackWPup', 'uncanny-automator' ),
			'input_type'      => 'select',
			'required'        => true,
			'options'         => array(),
			'relevant_tokens' => array(),
			'remote_data'     => $this->remote_data_load_config( 'jobs' ),
		);
	}

	/**
	 * The backup job field for an action. A token may give the job ID.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_job_field_strict( $option_code ) {

		return array(
			'option_code'           => $option_code,
			'label'                 => esc_html_x( 'Backup job', 'BackWPup', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => true,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_load_config( 'jobs_strict' ),
		);
	}

	/**
	 * The jobs BackWPup's own Jobs screen lists, as dropdown options.
	 *
	 * @param bool $include_any Prepend "Any backup job".
	 *
	 * @return array[]
	 */
	public function get_job_options( $include_any ) {

		$options = array();

		if ( true === $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any backup job', 'BackWPup', 'uncanny-automator' ),
				'value' => '-1',
			);
		}

		foreach ( $this->get_listed_jobs() as $job_id => $name ) {
			$options[] = array(
				'text'  => $name,
				'value' => (string) $job_id,
			);
		}

		return $options;
	}

	////////////////////////////////////////////////////////////
	// Jobs
	////////////////////////////////////////////////////////////

	/**
	 * The jobs BackWPup's Jobs screen lists, by ID: no temporary, "Backup Now" or
	 * legacy jobs.
	 *
	 * @return array<int,string> Job names keyed by job ID.
	 */
	public function get_listed_jobs() {

		$jobs = array();

		if ( ! class_exists( '\BackWPup_Option' ) ) {
			return $jobs;
		}

		foreach ( (array) BackWPup_Option::get_job_ids() as $job_id ) {

			$job = BackWPup_Option::get_job( $job_id );

			if ( ! is_array( $job ) || ! $this->is_listed_job( $job ) ) {
				continue;
			}

			$jobs[ (int) $job['jobid'] ] = $this->get_job_label( $job );
		}

		return $jobs;
	}

	/**
	 * Whether BackWPup's Jobs screen lists the job.
	 *
	 * @param array $job The job settings.
	 *
	 * @return bool
	 */
	public function is_listed_job( $job ) {

		if ( isset( $job['tempjob'] ) && true === $job['tempjob'] ) {
			return false;
		}

		if ( isset( $job['backup_now'] ) && true === $job['backup_now'] ) {
			return false;
		}

		if ( ! isset( $job['jobid'] ) || ( isset( $job['legacy'] ) && true === $job['legacy'] ) ) {
			return false;
		}

		return true;
	}

	/**
	 * A job's name, or "Job {ID}" when it has none.
	 *
	 * @param array $job The job settings.
	 *
	 * @return string
	 */
	public function get_job_label( $job ) {

		$name = trim( (string) ( $job['name'] ?? '' ) );

		if ( '' !== $name ) {
			return $name;
		}

		return sprintf(
			/* translators: %d: Backup job ID */
			esc_html_x( 'Job %d', 'BackWPup', 'uncanny-automator' ),
			absint( $job['jobid'] ?? 0 )
		);
	}

	/**
	 * A stored job's name.
	 *
	 * @param int $job_id The job ID.
	 *
	 * @return string
	 */
	public function get_job_name( $job_id ) {

		if ( ! class_exists( '\BackWPup_Option' ) ) {
			return '';
		}

		return (string) BackWPup_Option::get( absint( $job_id ), 'name', '' );
	}

	/**
	 * Whether a job with this ID is stored, as BackWPup checks before a start.
	 *
	 * @param int $job_id The job ID.
	 *
	 * @return bool
	 */
	public function job_exists( $job_id ) {

		$job_id = absint( $job_id );

		if ( 0 === $job_id || ! class_exists( '\BackWPup_Option' ) ) {
			return false;
		}

		return (int) BackWPup_Option::get( $job_id, 'jobid' ) === $job_id;
	}

	/**
	 * Whether a trigger's job selection matches the job of a run.
	 *
	 * @param mixed $selected The saved selection: "-1" for any job, or a job ID.
	 * @param int   $job_id   The run's job ID.
	 *
	 * @return bool
	 */
	public function matches_job( $selected, $job_id ) {

		$selected = (string) $selected;

		if ( '-1' === $selected ) {
			return true;
		}

		if ( '' === $selected || ! ctype_digit( $selected ) ) {
			return false;
		}

		return absint( $job_id ) === (int) $selected;
	}

	/**
	 * Whether the job can produce a backup somewhere: a job that creates a file needs
	 * at least one destination that can run, as BackWPup checks before its own starts.
	 *
	 * @param int $job_id The job ID.
	 *
	 * @return bool
	 */
	public function has_runnable_destination( $job_id ) {

		$job = BackWPup_Option::get_job( absint( $job_id ) );

		if ( ! is_array( $job ) ) {
			return false;
		}

		$creates_file = false;

		foreach ( BackWPup::get_job_types() as $type_id => $job_type ) {
			if ( in_array( $type_id, (array) ( $job['type'] ?? array() ), true ) && $job_type->creates_file() ) {
				$creates_file = true;
				break;
			}
		}

		if ( false === $creates_file ) {
			return true;
		}

		foreach ( (array) ( $job['destinations'] ?? array() ) as $destination_id ) {

			$destination = BackWPup::get_destination( (string) $destination_id );

			if ( $destination && $destination->can_run( $job ) ) {
				return true;
			}
		}

		return false;
	}

	////////////////////////////////////////////////////////////
	// Running jobs
	////////////////////////////////////////////////////////////

	/**
	 * Whether a backup job is running now. Only one runs at a time.
	 *
	 * @return bool
	 */
	public function is_job_running() {

		if ( ! class_exists( '\BackWPup_Job' ) ) {
			return false;
		}

		return is_object( BackWPup_Job::get_working_data() );
	}

	/**
	 * Start a job as BackWPup's own Run now does: a non-blocking request to wp-cron.php.
	 *
	 * @param int $job_id The job ID.
	 *
	 * @return array|\WP_Error The request's response.
	 */
	public function start_job( $job_id ) {
		return BackWPup_Job::get_jobrun_url( 'runnow', absint( $job_id ) );
	}

	/**
	 * The file BackWPup writes when it accepts a start.
	 *
	 * @return string
	 */
	public function get_start_marker() {
		return trailingslashit( (string) BackWPup::get_plugin_data( 'TEMP' ) ) . '.backwpup_job_started';
	}

	/**
	 * Whether BackWPup has written its start marker.
	 *
	 * @return bool
	 */
	public function has_start_marker() {

		$marker = $this->get_start_marker();

		clearstatcache( true, $marker );

		return file_exists( $marker );
	}

	/**
	 * Delete the start marker, which BackWPup leaves behind after most starts.
	 *
	 * @return bool Whether no marker is left.
	 */
	public function clear_start_marker() {

		if ( $this->has_start_marker() ) {
			wp_delete_file( $this->get_start_marker() );
		}

		return ! $this->has_start_marker();
	}

	/**
	 * Give the start request a second to reach BackWPup, as its own connector does.
	 *
	 * @return void
	 */
	public function wait_for_start() {
		sleep( 1 );
	}

	////////////////////////////////////////////////////////////
	// Run history
	////////////////////////////////////////////////////////////

	/**
	 * The history row IDs of a job's latest run, keyed by destination ID.
	 *
	 * @param int $job_id The job ID.
	 *
	 * @return array<string,int>
	 */
	public function get_backup_ids( $job_id ) {

		$backup_ids = BackWPup_Option::get( absint( $job_id ), 'backup_ids', array() );

		return is_array( $backup_ids ) ? $backup_ids : array();
	}

	/**
	 * A history row, read through BackWPup's history service.
	 *
	 * @param int $backup_id The history row ID.
	 *
	 * @return object|null
	 */
	public function get_backup_row( $backup_id ) {

		$database = $this->get_service( 'backwpup_database' );

		if ( ! is_object( $database ) ) {
			return null;
		}

		$row = $database->get_backup_row_by_id( absint( $backup_id ) );

		return is_object( $row ) ? $row : null;
	}

	/**
	 * BackWPup's latest error signals, newest first.
	 *
	 * @return array[]
	 */
	public function get_error_signals() {

		$store = $this->get_service( 'error_signals_store' );

		if ( ! is_object( $store ) ) {
			return array();
		}

		$signals = $store->latest();

		return is_array( $signals ) ? $signals : array();
	}

	/**
	 * The log file of a job's latest run.
	 *
	 * @param int $job_id The job ID.
	 *
	 * @return string
	 */
	public function get_job_logfile( $job_id ) {

		$logfile = BackWPup_Option::get( absint( $job_id ), 'logfile', '' );

		return is_string( $logfile ) ? $logfile : '';
	}

	/**
	 * The UTC start of a job's latest run. BackWPup saves it in site time.
	 *
	 * @param int $job_id The job ID.
	 *
	 * @return int 0 when the job never ran.
	 */
	public function get_run_start_utc( $job_id ) {

		$lastrun = BackWPup_Option::get( absint( $job_id ), 'lastrun', 0 );
		$lastrun = is_numeric( $lastrun ) ? (int) $lastrun : 0;

		if ( 0 >= $lastrun ) {
			return 0;
		}

		return (int) round( $lastrun - ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) );
	}

	/**
	 * A service from BackWPup's container.
	 *
	 * @param string $id The service ID.
	 *
	 * @return mixed|null
	 */
	private function get_service( $id ) {

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- BackWPup's own hook.
		$container = apply_filters( 'backwpup_container', null );

		if ( ! is_object( $container ) ) {
			return null;
		}

		try {
			return $container->get( $id );
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	////////////////////////////////////////////////////////////
	// Labels
	////////////////////////////////////////////////////////////

	/**
	 * A destination's name as BackWPup registers it, else its ID.
	 *
	 * @param string $destination_id The destination ID, such as FOLDER.
	 *
	 * @return string
	 */
	public function get_destination_label( $destination_id ) {

		$destination_id = strtoupper( (string) $destination_id );
		$registered     = class_exists( '\BackWPup' ) ? BackWPup::get_registered_destinations() : array();
		$name           = (string) ( $registered[ $destination_id ]['info']['name'] ?? '' );

		return '' !== $name ? $name : $destination_id;
	}

	/**
	 * Destination names as a comma list.
	 *
	 * @param string[] $destination_ids The destination IDs.
	 *
	 * @return string
	 */
	public function get_destination_labels( $destination_ids ) {

		$labels = array();

		foreach ( (array) $destination_ids as $destination_id ) {
			if ( '' !== (string) $destination_id ) {
				$labels[] = $this->get_destination_label( $destination_id );
			}
		}

		return implode( ', ', array_unique( $labels ) );
	}

	/**
	 * How a run was started, from BackWPup's run type.
	 *
	 * @param string $backup_trigger The run type BackWPup records.
	 *
	 * @return string
	 */
	public function get_run_type_label( $backup_trigger ) {

		$labels = array(
			'first_job'         => esc_html_x( 'First backup', 'BackWPup', 'uncanny-automator' ),
			'wp-cli'            => esc_html_x( 'WP-CLI', 'BackWPup', 'uncanny-automator' ),
			'scheduled_job'     => esc_html_x( 'Scheduled', 'BackWPup', 'uncanny-automator' ),
			'link'              => esc_html_x( 'External link', 'BackWPup', 'uncanny-automator' ),
			'backup_now_job'    => esc_html_x( 'Run now', 'BackWPup', 'uncanny-automator' ),
			'backup_now_global' => esc_html_x( 'Backup now', 'BackWPup', 'uncanny-automator' ),
		);

		$backup_trigger = (string) $backup_trigger;

		return $labels[ $backup_trigger ] ?? $backup_trigger;
	}
}
