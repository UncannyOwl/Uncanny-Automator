<?php
namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App_Integrations\App_Account_Adoption_Context;

/**
 * What authorizes a ClickUp take-over ({@see App_Account_Adoption_Context}): the
 * token the site's `/v2` sign-in stored (`automator_clickup_client`'s
 * `access_token`), which leaves the site as `credentials.access_token`, the
 * name the platform's take-over takes. ClickUp's tokens do not expire and have
 * no refresh token, so the token the site holds is the token the platform keeps.
 * No copy of it is kept here.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class ClickUp_Adoption_Context extends App_Account_Adoption_Context {

	/** A token as the platform takes it: printable ASCII, no spaces, at most 4096 bytes. */
	const TOKEN_PATTERN = '/\A[\x21-\x7E]{1,4096}\z/';

	/**
	 * The stored sign-in's access token, as the platform takes it.
	 *
	 * @param mixed $grant The stored `/v2` sign-in.
	 *
	 * @return string '' when there is none, or one the platform would refuse.
	 */
	public static function access_token( $grant ): string {
		$token = is_array( $grant ) && is_string( $grant['access_token'] ?? null ) ? $grant['access_token'] : '';

		return 1 === preg_match( self::TOKEN_PATTERN, $token ) ? $token : '';
	}

	/**
	 * @return string
	 */
	public function grant_option() {
		return ClickUp_Route::LOCAL_TOKEN_OPTION;
	}

	/**
	 * The token alone: the platform reads the ClickUp user and the Workspaces it reaches with it.
	 *
	 * @param mixed $grant The stored `/v2` sign-in.
	 *
	 * @return array{access_token?: string}
	 */
	public function credentials( $grant ) {
		$token = self::access_token( $grant );

		return '' === $token ? array() : array( 'access_token' => $token );
	}

	/**
	 * @param array $credentials The credentials.
	 *
	 * @return string
	 */
	protected function grant_identity( array $credentials ) {
		return (string) ( $credentials['access_token'] ?? '' );
	}

	/**
	 * @return string
	 */
	protected function fingerprint_version() {
		return 'clickup-adoption-v1';
	}
}
