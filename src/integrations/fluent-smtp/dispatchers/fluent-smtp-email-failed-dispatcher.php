<?php

namespace Uncanny_Automator\Integrations\Fluent_Smtp;

/**
 * Class Fluent_Smtp_Email_Failed_Dispatcher
 *
 * FluentSMTP fires `fluentmail_email_sending_failed_no_fallback` with the log
 * row id, the provider handler of the connection that failed and the log row.
 * This fires `automator_fluent_smtp_email_failed` with seven plain values, so
 * the event survives the loopback when the request ends before Automator
 * loads, and the handler, whose settings hold the connection's credentials,
 * never enters Automator's queue (R17, R18).
 *
 * The trigger declares this dispatcher, so the engine boots it at
 * `plugins_loaded` for a live recipe.
 *
 * @package Uncanny_Automator\Integrations\Fluent_Smtp
 */
class Fluent_Smtp_Email_Failed_Dispatcher {

	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Idempotent: the engine and load_shared_hooks() may both call it.
	 *
	 * @return void
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'fluentmail_email_sending_failed_no_fallback', array( __CLASS__, 'dispatch' ), 10, 3 );
	}

	/**
	 * Test seam.
	 *
	 * @return void
	 */
	public static function reset_boot() {
		remove_action( 'fluentmail_email_sending_failed_no_fallback', array( __CLASS__, 'dispatch' ), 10 );
		self::$booted = false;
	}

	/**
	 * @param mixed $log_id
	 * @param mixed $handler
	 * @param mixed $data
	 *
	 * @return void
	 */
	public static function dispatch( $log_id, $handler, $data ) {

		if ( ! is_array( $data ) ) {
			return;
		}

		$helpers = new Fluent_Smtp_Helpers();

		do_action(
			'automator_fluent_smtp_email_failed',
			$helpers->log_id( $log_id ),
			$helpers->email_service( $handler ),
			$helpers->sender_email( $handler ),
			$helpers->recipients( $data ),
			is_scalar( $data['subject'] ?? '' ) ? (string) ( $data['subject'] ?? '' ) : '',
			is_scalar( $data['body'] ?? '' ) ? (string) ( $data['body'] ?? '' ) : '',
			$helpers->error_message( $data )
		);
	}
}
