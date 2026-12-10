<?php

namespace Uncanny_Automator\Integrations\Fluent_Smtp;

use FluentMail\App\Services\NotificationHelper;
use Uncanny_Automator\Recipe\Abstract_Helpers;

/**
 * Class Fluent_Smtp_Helpers
 *
 * Reads the payload FluentSMTP passes when an email fails: the log row id, the
 * provider handler of the connection that failed, and the log row.
 *
 * @package Uncanny_Automator\Integrations\Fluent_Smtp
 */
class Fluent_Smtp_Helpers extends Abstract_Helpers {

	/**
	 * The log row's id, or '' for anything but a positive integer.
	 *
	 * A new row's id is an int, a fallback's re-logged row passes its id as a
	 * numeric string, and a failed log insert passes the exception instead.
	 *
	 * @param mixed $log_id
	 *
	 * @return int|string
	 */
	public function log_id( $log_id ) {

		$is_digits = is_int( $log_id ) || ( is_string( $log_id ) && ctype_digit( $log_id ) );

		return $is_digits && 0 < (int) $log_id ? (int) $log_id : '';
	}

	/**
	 * The failed connection's provider key (`smtp`, `ses`, `gmail`…).
	 *
	 * @param mixed $handler
	 *
	 * @return string
	 */
	public function email_service( $handler ) {
		return $this->handler_setting( $handler, 'provider' );
	}

	/**
	 * The failed connection's sender address, which can differ from the email's From.
	 *
	 * @param mixed $handler
	 *
	 * @return string
	 */
	public function sender_email( $handler ) {
		return $this->handler_setting( $handler, 'sender_email' );
	}

	/**
	 * Every To address of the logged email, joined with ", ".
	 *
	 * @param array $data The log row.
	 *
	 * @return string
	 */
	public function recipients( $data ) {

		$to = automator_safe_unserialize( $data['to'] ?? '' );

		if ( ! is_array( $to ) ) {
			return is_string( $to ) ? trim( $to ) : '';
		}

		$emails = array();

		foreach ( $to as $recipient ) {

			$email = is_array( $recipient ) ? ( $recipient['email'] ?? '' ) : $recipient;
			$email = is_string( $email ) ? trim( $email ) : '';

			if ( '' !== $email ) {
				$emails[] = $email;
			}
		}

		return implode( ', ', $emails );
	}

	/**
	 * Why the send failed, as FluentSMTP's own alert words it: the fallback's
	 * message when the fallback failed too, else the connection's.
	 *
	 * @param array $data The log row.
	 *
	 * @return string
	 */
	public function error_message( $data ) {

		if ( ! is_callable( array( NotificationHelper::class, 'getErrorMessageFromResponse' ) ) ) {
			return '';
		}

		return (string) NotificationHelper::getErrorMessageFromResponse( automator_safe_unserialize( $data['response'] ?? '' ) );
	}

	/**
	 * One of the connection's settings. The same settings hold its credentials,
	 * so only the provider and the sender address are ever read.
	 *
	 * @param mixed  $handler
	 * @param string $key
	 *
	 * @return string
	 */
	private function handler_setting( $handler, $key ) {

		if ( ! is_object( $handler ) || ! method_exists( $handler, 'getSetting' ) ) {
			return '';
		}

		$value = $handler->getSetting( $key );

		return is_scalar( $value ) ? (string) $value : '';
	}
}
