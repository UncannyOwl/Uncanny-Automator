<?php

namespace Uncanny_Automator\Integrations\Backwpup;

/**
 * Class Backwpup_Tokens
 *
 * Token groups shared by the BackWPup triggers, as define/hydrate pairs.
 *
 * @package Uncanny_Automator
 */
class Backwpup_Tokens {

	/**
	 * The integration's helper (Free's, or Pro's wrapper of it).
	 *
	 * @var Backwpup_Helpers
	 */
	private $helpers;

	/**
	 * @param Backwpup_Helpers $helpers The integration's helper.
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * Tokens of a run that ended.
	 *
	 * @return array[]
	 */
	public static function define_run_tokens() {

		return array(
			self::token( 'JOB_ID', esc_html_x( 'Job ID', 'BackWPup', 'uncanny-automator' ), 'int' ),
			self::token( 'JOB_NAME', esc_html_x( 'Job name', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'RUN_TYPE', esc_html_x( 'Run type', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'DESTINATIONS', esc_html_x( 'Destinations', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'ARCHIVE_FILE', esc_html_x( 'Archive file name', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'ARCHIVE_SIZE', esc_html_x( 'Archive size (bytes)', 'BackWPup', 'uncanny-automator' ), 'int' ),
			self::token( 'RUNTIME', esc_html_x( 'Runtime (seconds)', 'BackWPup', 'uncanny-automator' ), 'int' ),
			self::token( 'WARNING_COUNT', esc_html_x( 'Warning count', 'BackWPup', 'uncanny-automator' ), 'int' ),
			self::token( 'ERROR_COUNT', esc_html_x( 'Error count', 'BackWPup', 'uncanny-automator' ), 'int' ),
			self::token( 'LOG_FILE', esc_html_x( 'Log file', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'JOB_TYPES', esc_html_x( 'Job types', 'BackWPup', 'uncanny-automator' ) ),
		);
	}

	/**
	 * @param int   $job_id The job ID.
	 * @param mixed $run    The run the end-of-run dispatcher reported.
	 *
	 * @return array
	 */
	public function hydrate_run_tokens( $job_id, $run ) {

		$run    = is_array( $run ) ? $run : array();
		$job_id = absint( $job_id );
		$name   = (string) ( $run['name'] ?? '' );

		return array(
			'JOB_ID'        => $job_id,
			'JOB_NAME'      => '' !== $name ? $name : $this->helpers->get_job_name( $job_id ),
			'RUN_TYPE'      => $this->helpers->get_run_type_label( $run['run_type'] ?? '' ),
			'DESTINATIONS'  => $this->helpers->get_destination_labels( array_column( self::destinations( $run ), 'destination' ) ),
			'ARCHIVE_FILE'  => (string) ( $run['archive_file'] ?? '' ),
			'ARCHIVE_SIZE'  => absint( $run['archive_size'] ?? 0 ),
			'RUNTIME'       => absint( $run['runtime'] ?? 0 ),
			'WARNING_COUNT' => absint( $run['warnings'] ?? 0 ),
			'ERROR_COUNT'   => absint( $run['errors'] ?? 0 ),
			'LOG_FILE'      => (string) ( $run['logfile'] ?? '' ),
			'JOB_TYPES'     => implode( ', ', array_map( 'strval', (array) ( $run['types'] ?? array() ) ) ),
		);
	}

	/**
	 * Tokens of a run that failed.
	 *
	 * @return array[]
	 */
	public static function define_failure_tokens() {

		return array(
			self::token( 'FAILED_DESTINATIONS', esc_html_x( 'Failed destinations', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'ERROR_CODE', esc_html_x( 'Error code', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'ERROR_MESSAGE', esc_html_x( 'Error message', 'BackWPup', 'uncanny-automator' ) ),
		);
	}

	/**
	 * The destinations that didn't complete, and the first one's error.
	 *
	 * @param mixed $run The run the end-of-run dispatcher reported.
	 *
	 * @return array
	 */
	public function hydrate_failure_tokens( $run ) {

		$failed = array_values(
			array_filter(
				self::destinations( is_array( $run ) ? $run : array() ),
				static function ( $destination ) {
					return 'completed' !== $destination['status'];
				}
			)
		);

		return array(
			'FAILED_DESTINATIONS' => $this->helpers->get_destination_labels( array_column( $failed, 'destination' ) ),
			'ERROR_CODE'          => (string) ( $failed[0]['error_code'] ?? '' ),
			'ERROR_MESSAGE'       => (string) ( $failed[0]['error_message'] ?? '' ),
		);
	}

	/**
	 * Tokens of a run that started.
	 *
	 * @return array[]
	 */
	public static function define_start_tokens() {

		return array(
			self::token( 'JOB_ID', esc_html_x( 'Job ID', 'BackWPup', 'uncanny-automator' ), 'int' ),
			self::token( 'JOB_NAME', esc_html_x( 'Job name', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'RUN_TYPE', esc_html_x( 'Run type', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'ARCHIVE_FILE', esc_html_x( 'Planned archive file name', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'DESTINATIONS', esc_html_x( 'Destinations', 'BackWPup', 'uncanny-automator' ) ),
			self::token( 'JOB_TYPES', esc_html_x( 'Job types', 'BackWPup', 'uncanny-automator' ) ),
		);
	}

	/**
	 * @param mixed  $job            The job settings.
	 * @param string $backup_file    The planned archive file name.
	 * @param string $backup_trigger The run type.
	 *
	 * @return array
	 */
	public function hydrate_start_tokens( $job, $backup_file, $backup_trigger ) {

		$job = is_array( $job ) ? $job : array();

		return array(
			'JOB_ID'       => absint( $job['jobid'] ?? 0 ),
			'JOB_NAME'     => (string) ( $job['name'] ?? '' ),
			'RUN_TYPE'     => $this->helpers->get_run_type_label( $backup_trigger ),
			'ARCHIVE_FILE' => (string) $backup_file,
			'DESTINATIONS' => $this->helpers->get_destination_labels( (array) ( $job['destinations'] ?? array() ) ),
			'JOB_TYPES'    => implode( ', ', array_map( 'strval', (array) ( $job['type'] ?? array() ) ) ),
		);
	}

	/**
	 * The run's destination statuses, each with every key.
	 *
	 * @param array $run The run.
	 *
	 * @return array[]
	 */
	private static function destinations( $run ) {

		$destinations = array();

		foreach ( (array) ( $run['destinations'] ?? array() ) as $destination ) {

			if ( ! is_array( $destination ) ) {
				continue;
			}

			$destinations[] = array(
				'destination'   => (string) ( $destination['destination'] ?? '' ),
				'status'        => (string) ( $destination['status'] ?? '' ),
				'error_code'    => (string) ( $destination['error_code'] ?? '' ),
				'error_message' => (string) ( $destination['error_message'] ?? '' ),
			);
		}

		return $destinations;
	}

	/**
	 * @param string $id   The token ID.
	 * @param string $name The token name.
	 * @param string $type The token type.
	 *
	 * @return array
	 */
	private static function token( $id, $name, $type = 'text' ) {

		return array(
			'tokenId'   => $id,
			'tokenName' => $name,
			'tokenType' => $type,
		);
	}
}
