<?php
namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App_Integrations\App_Account_Adoption_Context;

/**
 * What authorizes a Mailchimp take-over ({@see App_Account_Adoption_Context}):
 * the `/v2` sign-in (`_uncannyowl_mailchimp_settings`), of which the access
 * token and the data centre leave the site, as the platform's take-over takes
 * them (`credentials: {access_token, dc}`). Mailchimp tokens never expire.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Mailchimp_Adoption_Context extends App_Account_Adoption_Context {

	/** A token as the platform takes it: printable ASCII, at most 4096 bytes. */
	const TOKEN_PATTERN = '/\A[\x21-\x7E]{1,4096}\z/';

	/** A data centre as the platform takes it: one DNS label, such as `us21`. */
	const DC_PATTERN = '/\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?\z/';

	/**
	 * The stored sign-in's access token. A sign-in stored before 7.3 may be an object.
	 *
	 * @param mixed $grant The stored `/v2` Mailchimp sign-in.
	 *
	 * @return string '' when there is none the platform would take.
	 */
	public static function access_token( $grant ): string {
		$grant = self::as_array( $grant );
		$token = is_string( $grant['access_token'] ?? null ) ? $grant['access_token'] : '';

		return 1 === preg_match( self::TOKEN_PATTERN, $token ) ? $token : '';
	}

	/**
	 * The stored sign-in's data centre.
	 *
	 * @param mixed $grant The stored `/v2` Mailchimp sign-in.
	 *
	 * @return string '' when there is none the platform would take.
	 */
	public static function data_centre( $grant ): string {
		$grant = self::as_array( $grant );
		$dc    = is_string( $grant['dc'] ?? null ) ? trim( $grant['dc'] ) : '';

		return 1 === preg_match( self::DC_PATTERN, $dc ) ? $dc : '';
	}

	/**
	 * @return string
	 */
	public function grant_option() {
		return Mailchimp_Route::LOCAL_TOKEN_OPTION;
	}

	/**
	 * The access token and the data centre: a sign-in missing either is no sign-in to take over.
	 *
	 * @param mixed $grant The stored `/v2` Mailchimp sign-in.
	 *
	 * @return array{access_token?: string, dc?: string}
	 */
	public function credentials( $grant ) {
		$token = self::access_token( $grant );
		$dc    = self::data_centre( $grant );

		if ( '' === $token || '' === $dc ) {
			return array();
		}

		return array(
			'access_token' => $token,
			'dc'           => $dc,
		);
	}

	/**
	 * @param array $credentials The credentials.
	 *
	 * @return string
	 */
	protected function grant_identity( array $credentials ) {
		return (string) ( $credentials['access_token'] ?? '' ) . '|' . (string) ( $credentials['dc'] ?? '' );
	}

	/**
	 * @return string
	 */
	protected function fingerprint_version() {
		return 'mailchimp-adoption-v1';
	}

	/**
	 * @param mixed $grant The stored sign-in.
	 *
	 * @return array
	 */
	private static function as_array( $grant ) {
		if ( is_object( $grant ) ) {
			$grant = get_object_vars( $grant );
		}

		return is_array( $grant ) ? $grant : array();
	}
}
