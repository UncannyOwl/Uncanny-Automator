<?php

namespace Uncanny_Automator\Integrations\Backwpup;

use BackWPup_Job;

/**
 * Class Job_End_Dispatcher
 *
 * Turns the end of a BackWPup run into one event with its outcome:
 * automator_backwpup_job_ended( $job_id, $outcome, $run ), where $outcome is
 * completed, failed or cancelled and $run holds plain values only.
 *
 * The run's figures are kept from the job object before BackWPup's own end-of-run
 * listener reports the per-destination statuses. The error code the report carries
 * was read before BackWPup saved the failure, so it is read again from the history.
 * BackWPup reports a run as aborted whenever the job has any recent cancel, so a
 * cancel counts only when it belongs to this run; otherwise the run failed.
 *
 * @package Uncanny_Automator
 */
class Job_End_Dispatcher {

	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * The figures of runs that are ending, keyed by job ID.
	 *
	 * @var array<int,array>
	 */
	private static $runs = array();

	/**
	 * @var Backwpup_Helpers|null
	 */
	private static $helpers = null;

	/**
	 * Idempotent: load_shared_hooks() may run more than once per request.
	 *
	 * @return void
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'backwpup_end_job', array( __CLASS__, 'keep_run' ), 5, 3 );
		add_action( 'backwpup_track_end_job', array( __CLASS__, 'on_job_ended' ), 10, 3 );
	}

	/**
	 * Test seam.
	 *
	 * @return void
	 */
	public static function reset_boot() {
		self::$booted  = false;
		self::$runs    = array();
		self::$helpers = null;
	}

	/**
	 * Keep the run's figures as plain values; never the job object.
	 *
	 * @param array        $job         The job settings.
	 * @param string       $backup_file The archive file name.
	 * @param BackWPup_Job $job_object  The running job.
	 *
	 * @return void
	 */
	public static function keep_run( $job, $backup_file, $job_object ) {

		if ( ! $job_object instanceof BackWPup_Job || ! is_array( $job ) ) {
			return;
		}

		$job_id = absint( $job['jobid'] ?? 0 );

		if ( 0 === $job_id ) {
			return;
		}

		self::$runs[ $job_id ] = array(
			'name'         => (string) ( $job['name'] ?? '' ),
			'types'        => array_values( array_map( 'strval', (array) ( $job['type'] ?? array() ) ) ),
			'archive_file' => (string) $backup_file,
			'archive_size' => (int) $job_object->backup_filesize,
			'runtime'      => (int) ( $job['lastruntime'] ?? 0 ),
			'warnings'     => (int) $job_object->warnings,
			'errors'       => (int) $job_object->errors,
			'logfile'      => (string) $job_object->logfile,
		);
	}

	/**
	 * Work out the run's outcome and fire the Automator event.
	 *
	 * @param int    $job_id         The job ID.
	 * @param array  $job_statuses   Per destination: status, storage, error_code, error_message.
	 * @param string $backup_trigger The run type.
	 *
	 * @return void
	 */
	public static function on_job_ended( $job_id, $job_statuses, $backup_trigger ) {

		$job_id = is_numeric( $job_id ) ? absint( $job_id ) : 0;

		if ( 0 === $job_id ) {
			return;
		}

		$run = self::$runs[ $job_id ] ?? self::run_from_options( $job_id );

		unset( self::$runs[ $job_id ] );

		$destinations = self::read_destinations( $job_id, $job_statuses );

		if ( empty( $destinations ) ) {
			return;
		}

		$run['run_type']     = (string) $backup_trigger;
		$run['destinations'] = $destinations;

		do_action( 'automator_backwpup_job_ended', $job_id, self::outcome( $job_id, $destinations ), $run );
	}

	/**
	 * Each destination's status, with the error read back from BackWPup's history.
	 *
	 * @param int   $job_id       The job ID.
	 * @param mixed $job_statuses The statuses BackWPup reported.
	 *
	 * @return array[]
	 */
	private static function read_destinations( $job_id, $job_statuses ) {

		$destinations = array();

		if ( ! is_array( $job_statuses ) ) {
			return $destinations;
		}

		$backup_ids = self::helpers()->get_backup_ids( $job_id );

		foreach ( $job_statuses as $status ) {

			if ( ! is_array( $status ) ) {
				continue;
			}

			$destination = (string) ( $status['storage'] ?? '' );
			$row         = isset( $backup_ids[ $destination ] ) ? self::helpers()->get_backup_row( $backup_ids[ $destination ] ) : null;
			$message     = null !== $row ? (string) ( $row->error_message ?? '' ) : '';

			$destinations[] = array(
				'destination'   => $destination,
				'status'        => (string) ( $status['status'] ?? '' ),
				'error_code'    => null !== $row ? (string) ( $row->error_code ?? '' ) : '',
				'error_message' => '' !== $message ? $message : (string) ( $status['error_message'] ?? '' ),
			);
		}

		return $destinations;
	}

	/**
	 * completed when every destination completed; cancelled when a destination was
	 * aborted by a cancel of this run; failed otherwise.
	 *
	 * @param int     $job_id       The job ID.
	 * @param array[] $destinations The destination statuses.
	 *
	 * @return string
	 */
	private static function outcome( $job_id, $destinations ) {

		$statuses = array_column( $destinations, 'status' );

		if ( in_array( 'aborted', $statuses, true ) ) {
			return self::is_cancel_of_run( $job_id ) ? 'cancelled' : 'failed';
		}

		if ( array( 'completed' ) === array_values( array_unique( $statuses ) ) ) {
			return 'completed';
		}

		return 'failed';
	}

	/**
	 * Whether the job's latest cancel belongs to this run: it carries the run's log
	 * file, or it came at or after the run's start.
	 *
	 * @param int $job_id The job ID.
	 *
	 * @return bool
	 */
	private static function is_cancel_of_run( $job_id ) {

		$cancel = null;

		foreach ( self::helpers()->get_error_signals() as $signal ) {
			if ( is_array( $signal ) && (int) ( $signal['job_id'] ?? 0 ) === $job_id && 'user_aborted' === ( $signal['reason_code'] ?? '' ) ) {
				$cancel = $signal;
				break;
			}
		}

		if ( null === $cancel ) {
			return false;
		}

		$logfile = self::helpers()->get_job_logfile( $job_id );

		if ( '' !== $logfile && (string) ( $cancel['logfile'] ?? '' ) === $logfile ) {
			return true;
		}

		$start = self::helpers()->get_run_start_utc( $job_id );

		return 0 < $start && (int) ( $cancel['timestamp'] ?? 0 ) >= $start;
	}

	/**
	 * The run's figures from the job's settings, when the run was not kept.
	 *
	 * @param int $job_id The job ID.
	 *
	 * @return array
	 */
	private static function run_from_options( $job_id ) {

		return array(
			'name'         => self::helpers()->get_job_name( $job_id ),
			'types'        => array(),
			'archive_file' => '',
			'archive_size' => 0,
			'runtime'      => 0,
			'warnings'     => 0,
			'errors'       => 0,
			'logfile'      => self::helpers()->get_job_logfile( $job_id ),
		);
	}

	/**
	 * @return Backwpup_Helpers
	 */
	private static function helpers() {

		if ( null === self::$helpers ) {
			self::$helpers = new Backwpup_Helpers();
		}

		return self::$helpers;
	}
}
