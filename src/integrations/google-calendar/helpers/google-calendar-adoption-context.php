<?php
namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App_Integrations\App_Account_Adoption_Context;

/**
 * What authorizes a Google Calendar take-over ({@see App_Account_Adoption_Context}):
 * the `/v2` Calendar grant (`automator_google_calendar_credentials`), of which
 * only the refresh token leaves the site. No copy of the grant is kept.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Google_Calendar_Adoption_Context extends App_Account_Adoption_Context {

	/** The longest refresh token the take-over route takes, in bytes. */
	private const MAX_REFRESH_TOKEN_BYTES = 16384;

	/**
	 * The grant's refresh token as the route takes it: a non-blank string of
	 * at most 16,384 bytes. Anything else is no grant to take over.
	 *
	 * @param mixed $grant The stored `/v2` Calendar grant.
	 *
	 * @return string '' when there is none the route takes.
	 */
	public static function refresh_token( $grant ): string {
		$token = is_array( $grant ) && is_string( $grant['refresh_token'] ?? null ) ? $grant['refresh_token'] : '';
		return '' !== trim( $token ) && strlen( $token ) <= self::MAX_REFRESH_TOKEN_BYTES ? $token : '';
	}

	/**
	 * @return string
	 */
	public function grant_option() {
		return 'automator_google_calendar_credentials';
	}

	/**
	 * The refresh token alone: the platform's take-over needs nothing else, so
	 * nothing else leaves the site.
	 *
	 * @param mixed $grant The stored `/v2` Calendar grant.
	 *
	 * @return array{refresh_token?: string}
	 */
	public function credentials( $grant ) {
		$refresh = self::refresh_token( $grant );

		return '' === $refresh ? array() : array( 'refresh_token' => $refresh );
	}

	/**
	 * @param array $credentials The credentials.
	 *
	 * @return string
	 */
	protected function grant_identity( array $credentials ) {
		return (string) ( $credentials['refresh_token'] ?? '' );
	}

	/**
	 * @return string
	 */
	protected function fingerprint_version() {
		return 'calendar-adoption-v1';
	}
}
