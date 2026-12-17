<?php

namespace Uncanny_Automator\Settings;

use Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure;

/**
 * The platform refused a `/v3` sign-in's start ({@see OAuth_App_Integration_V3::handle_oauth_init()}): the message is
 * the sentence the site owner reads, and the failure is the platform's answer, for an app that decides what to do with
 * a refusal of its own kind (Google Calendar reads its listing again when the start refuses its account mode).
 *
 * @package Uncanny_Automator\Settings
 *
 * @since 8.3.0
 */
class V3_OAuth_Start_Refused extends Exception {

	/**
	 * @var Platform_Failure
	 */
	private $failure;

	/**
	 * @param string           $message The sentence the site owner reads, escaped.
	 * @param Platform_Failure $failure The platform's answer.
	 */
	public function __construct( string $message, Platform_Failure $failure ) {
		parent::__construct( $message, $failure->status() );
		$this->failure = $failure;
	}

	/**
	 * @return Platform_Failure The platform's answer.
	 */
	public function failure(): Platform_Failure {
		return $this->failure;
	}
}
