<?php

namespace Uncanny_Automator\Integrations\Suremail;

use ReflectionFunction;
use SureMails\Inc\Controller\Logger;
use WP_Error;

/**
 * Class Suremail_Email_Dispatcher
 *
 * SureMail replaces wp_mail() and fires WordPress's wp_mail_succeeded and
 * wp_mail_failed from its own handlers. Another plugin that defined wp_mail()
 * first fires the same hooks for mail SureMail never saw, so both are forwarded
 * only while SureMail's wp_mail() is the loaded one.
 *
 * SureMail clears its in-flight log ID before the trigger queue drains, so it is
 * read here, when the hook fires. Both hooks are fired with plain values, which
 * the queue's loopback request can carry.
 *
 * A send SureMail's Email Simulation handled reports success too, and is forwarded
 * like any other, so a recipe can be tried out with Simulation on.
 *
 * @package Uncanny_Automator
 */
class Suremail_Email_Dispatcher {

	/**
	 * Whether the listeners are registered.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Whether SureMail's wp_mail() is the loaded one, once known this request.
	 *
	 * @var bool|null
	 */
	private static $is_mailer = null;

	/**
	 * Register the listeners. Idempotent.
	 *
	 * @return void
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'wp_mail_succeeded', array( __CLASS__, 'on_sent' ), 10, 1 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'on_failed' ), 10, 1 );
	}

	/**
	 * Test seam.
	 *
	 * @return void
	 */
	public static function reset_boot() {

		remove_action( 'wp_mail_succeeded', array( __CLASS__, 'on_sent' ), 10 );
		remove_action( 'wp_mail_failed', array( __CLASS__, 'on_failed' ), 10 );

		self::$booted    = false;
		self::$is_mailer = null;
	}

	/**
	 * An email was sent, or SureMail simulated sending it.
	 *
	 * @param mixed $mail_data The wp_mail() arguments.
	 *
	 * @return void
	 */
	public static function on_sent( $mail_data ) {

		if ( ! self::is_suremail_mailer() ) {
			return;
		}

		do_action( 'automator_suremail_email_sent', self::plain_mail_data( $mail_data ), self::current_log_id() );
	}

	/**
	 * An email failed to send. SureMail also reports a message-build exception
	 * (code phpmailer_exception) and then goes on to send, so only the
	 * wp_mail_failed code is a failure.
	 *
	 * Only SureMail's no-connection handler adds phpmailer_exception_code. That
	 * path keeps no row ID of its own, and the ID SureMail holds may be a row
	 * left over from an earlier email in the request, so it carries none.
	 *
	 * @param mixed $error The error.
	 *
	 * @return void
	 */
	public static function on_failed( $error ) {

		if ( ! $error instanceof WP_Error || 'wp_mail_failed' !== $error->get_error_code() || ! self::is_suremail_mailer() ) {
			return;
		}

		$data   = $error->get_error_data();
		$log_id = is_array( $data ) && array_key_exists( 'phpmailer_exception_code', $data ) ? 0 : self::current_log_id();

		do_action(
			'automator_suremail_email_failed',
			(string) $error->get_error_message(),
			self::plain_mail_data( $data ),
			$log_id
		);
	}

	/**
	 * Whether SureMail's wp_mail() is the loaded one.
	 *
	 * @return bool
	 */
	public static function is_suremail_mailer() {

		if ( null === self::$is_mailer ) {
			self::$is_mailer = defined( 'SUREMAILS_FILE' )
				&& function_exists( 'wp_mail' )
				&& wp_normalize_path( (string) ( new ReflectionFunction( 'wp_mail' ) )->getFileName() ) === wp_normalize_path( SUREMAILS_FILE );
		}

		return self::$is_mailer;
	}

	/**
	 * The log row SureMail is updating: set on a fallback, retry or resend, 0 on a first send.
	 *
	 * @return int
	 */
	private static function current_log_id() {

		$log_id = class_exists( Logger::class ) ? Logger::instance()->get_id() : null;

		return is_int( $log_id ) && 0 < $log_id ? $log_id : 0;
	}

	/**
	 * The five wp_mail() arguments, keeping only scalars.
	 *
	 * @param mixed $mail_data The wp_mail() arguments.
	 *
	 * @return array{to: string|string[], subject: string, message: string, headers: string|string[], attachments: string|string[]}
	 */
	public static function plain_mail_data( $mail_data ) {

		$mail_data = is_array( $mail_data ) ? $mail_data : array();
		$plain     = array();

		foreach ( array( 'to', 'subject', 'message', 'headers', 'attachments' ) as $key ) {
			$plain[ $key ] = self::plain_value( $mail_data[ $key ] ?? '' );
		}

		return $plain;
	}

	/**
	 * A scalar as a string, or an array of its scalar items with their keys.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|string[]
	 */
	private static function plain_value( $value ) {

		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? (string) $value : '';
		}

		$plain = array();

		foreach ( $value as $key => $item ) {
			if ( is_scalar( $item ) ) {
				$plain[ $key ] = (string) $item;
			}
		}

		return $plain;
	}
}
