<?php
namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App_Integrations\App_Account_Adoption_Context;

/**
 * What authorizes a Drip take-over ({@see App_Account_Adoption_Context}): the
 * `/v2` Drip sign-in (`automator_drip_credentials`), of which the access token
 * and the account the site stored leave the site, as the platform's take-over
 * takes them (`DripAccountAdopter`). The stored account becomes the
 * connection's default. No copy of the sign-in is kept.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Drip_Adoption_Context extends App_Account_Adoption_Context {

	/** An account id as the platform takes it. */
	const ACCOUNT_ID_PATTERN = '/\A[A-Za-z0-9_-]{1,32}\z/';

	/**
	 * The stored sign-in's access token: `token.access_token`, a non-blank string.
	 *
	 * @param mixed $grant The stored `/v2` Drip sign-in.
	 *
	 * @return string '' when there is none.
	 */
	public static function access_token( $grant ): string {
		$token = is_array( $grant ) && is_array( $grant['token'] ?? null ) && is_string( $grant['token']['access_token'] ?? null ) ? $grant['token']['access_token'] : '';

		return '' !== trim( $token ) ? $token : '';
	}

	/**
	 * The account the stored sign-in names, as the platform takes an account id.
	 *
	 * @param mixed $grant The stored `/v2` Drip sign-in.
	 *
	 * @return string '' when there is none.
	 */
	public static function account_id( $grant ): string {
		$id = is_array( $grant ) && is_array( $grant['account'] ?? null ) && is_scalar( $grant['account']['id'] ?? null ) ? (string) $grant['account']['id'] : '';

		return 1 === preg_match( self::ACCOUNT_ID_PATTERN, $id ) ? $id : '';
	}

	/**
	 * @return string
	 */
	public function grant_option() {
		return Drip_Route::LOCAL_TOKEN_OPTION;
	}

	/**
	 * The access token and the stored account: a retry carries the same
	 * account, or the platform answers 409 CONFLICT, so both come from the
	 * one stored sign-in. A sign-in missing either is no sign-in to take over.
	 *
	 * @param mixed $grant The stored `/v2` Drip sign-in.
	 *
	 * @return array{access_token?: string, account_id?: string}
	 */
	public function credentials( $grant ) {
		$token   = self::access_token( $grant );
		$account = self::account_id( $grant );

		if ( '' === $token || '' === $account ) {
			return array();
		}

		return array(
			'access_token' => $token,
			'account_id'   => $account,
		);
	}

	/**
	 * @param array $credentials The credentials.
	 *
	 * @return string
	 */
	protected function grant_identity( array $credentials ) {
		return (string) ( $credentials['access_token'] ?? '' ) . '|' . (string) ( $credentials['account_id'] ?? '' );
	}

	/**
	 * @return string
	 */
	protected function fingerprint_version() {
		return 'drip-adoption-v1';
	}
}
