<?php

namespace Uncanny_Automator;

use Exception;

/**
 * A `/v2` platform answer's error: its message is the answer's `error.description`, the
 * detail integrations match their patterns on, and it carries the platform's own sentence
 * for the customer (`error.message`) beside it.
 *
 * @since 8.3.0
 */
class Api_Server_Error_Exception extends Exception {

	/**
	 * The platform's sentence for the customer, or '' when the answer has none.
	 *
	 * @var string
	 */
	private $platform_message;

	/**
	 * @param string $message          The answer's `error.description`.
	 * @param int    $code             The answer's status.
	 * @param string $platform_message The answer's `error.message`.
	 */
	public function __construct( $message, $code, $platform_message = '' ) {
		parent::__construct( $message, $code );

		$this->platform_message = is_string( $platform_message ) ? trim( $platform_message ) : '';
	}

	/**
	 * The platform's sentence for the customer, or ''.
	 *
	 * @return string
	 */
	public function platform_message() {
		return $this->platform_message;
	}
}
