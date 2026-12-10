<?php

namespace Uncanny_Automator\Integrations\Suremail;

use Uncanny_Automator\Recipe\Abstract_Helpers;

/**
 * Class Suremail_Helpers
 *
 * Turns the wp_mail() arguments SureMail hands to its hooks into token text.
 * wp_mail() accepts each list as a string or an array, so every formatter takes both.
 *
 * @package Uncanny_Automator
 */
class Suremail_Helpers extends Abstract_Helpers {

	/**
	 * Recipients, comma-joined.
	 *
	 * @param mixed $to A comma-separated string or a list of addresses.
	 *
	 * @return string
	 */
	public function format_recipients( $to ) {

		$recipients = is_array( $to ) ? $to : explode( ',', is_scalar( $to ) ? (string) $to : '' );

		return implode( ', ', $this->clean_list( $recipients ) );
	}

	/**
	 * Headers, one "Name: value" per line.
	 *
	 * @param mixed $headers A newline-separated string, a list of lines, or name => value pairs.
	 *
	 * @return string
	 */
	public function format_headers( $headers ) {

		if ( ! is_array( $headers ) ) {
			return implode( "\n", $this->clean_list( $this->split_lines( $headers ) ) );
		}

		$lines = array();

		foreach ( $headers as $name => $value ) {

			if ( ! is_scalar( $value ) ) {
				continue;
			}

			$lines[] = is_int( $name ) ? (string) $value : $name . ': ' . $value;
		}

		return implode( "\n", $this->clean_list( $lines ) );
	}

	/**
	 * Attachment file names, comma-joined.
	 *
	 * @param mixed $attachments A newline-separated string or a list of paths.
	 *
	 * @return string
	 */
	public function format_attachments( $attachments ) {

		$paths = is_array( $attachments ) ? $attachments : $this->split_lines( $attachments );

		return implode( ', ', array_map( 'wp_basename', $this->clean_list( $paths ) ) );
	}

	/**
	 * The Content Guard categories that flagged the email, comma-joined.
	 *
	 * @param mixed $categories Category => flagged.
	 *
	 * @return string
	 */
	public function format_flagged_categories( $categories ) {

		if ( ! is_array( $categories ) ) {
			return '';
		}

		$flagged = array();

		foreach ( $categories as $category => $is_flagged ) {
			if ( is_string( $category ) && true === $is_flagged ) {
				$flagged[] = $category;
			}
		}

		return implode( ', ', $flagged );
	}

	/**
	 * A value as text, '' when it isn't a scalar.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public function to_text( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Lines of a newline-separated string, as wp_mail() splits it.
	 *
	 * @param mixed $value The string.
	 *
	 * @return string[]
	 */
	private function split_lines( $value ) {
		return explode( "\n", str_replace( "\r\n", "\n", $this->to_text( $value ) ) );
	}

	/**
	 * Trimmed, non-empty scalar items.
	 *
	 * @param array $items The items.
	 *
	 * @return string[]
	 */
	private function clean_list( array $items ) {

		$clean = array();

		foreach ( $items as $item ) {
			$item = trim( $this->to_text( $item ) );
			if ( '' !== $item ) {
				$clean[] = $item;
			}
		}

		return $clean;
	}
}
