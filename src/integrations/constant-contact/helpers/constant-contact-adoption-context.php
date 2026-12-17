<?php
namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App_Integrations\App_Account_Adoption_Context;

/**
 * What authorizes a Constant Contact take-over ({@see App_Account_Adoption_Context}):
 * the tokens the `/v2` sign-in stored (`automator_contant_contact_integration_credentials`),
 * which leave the site as `credentials: {access_token, refresh_token}`, as the
 * platform's take-over takes them (`ConstantContactAccountAdopter`; `expires_in` and
 * `expires_at` are not sent). No copy is kept.
 *
 * The refresh token is the grant: the platform keys a take-over on it (the same
 * operation with another refresh token is 409 CONFLICT), and Constant Contact may rotate
 * it on a refresh, so a `/v2` refresh before the take-over lands starts an
 * operation of its own. The validated sign-in is remembered by the account instead
 * ({@see sign_in_identity()}), which a refresh does not change. The access token goes only when it is text a header can carry.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Constant_Contact_Adoption_Context extends App_Account_Adoption_Context {

	/** A token as the platform takes it: printable, no spaces, at most 4096 bytes. */
	const TOKEN_PATTERN = '/\A[\x21-\x7E]{1,4096}\z/';

	/**
	 * @return string
	 */
	public function grant_option() {
		return Constant_Contact_Route::LOCAL_TOKEN_OPTION;
	}

	/**
	 * The refresh token, and the access token when it is one; no refresh token is nothing to take over.
	 *
	 * @param mixed $grant The stored `/v2` tokens.
	 *
	 * @return array{access_token?: string, refresh_token?: string}
	 */
	public function credentials( $grant ) {
		$refresh = self::token( $grant, 'refresh_token' );
		if ( '' === $refresh ) {
			return array();
		}

		$access = self::token( $grant, 'access_token' );

		return '' === $access
			? array( 'refresh_token' => $refresh )
			: array(
				'access_token'  => $access,
				'refresh_token' => $refresh,
			);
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
	 * The account the sign-in is for: its `encoded_account_id`, which the `/v2` sign-in stored beside the tokens
	 * ({@see Constant_Contact_App_Helpers::remember_account()}). The refresh token rotates, so a validated sign-in
	 * remembered by it would be lost at the next refresh; the account does not change. '' while it is unknown, and the
	 * sign-in is then remembered by its refresh token.
	 *
	 * @param mixed $grant       The stored `/v2` tokens.
	 * @param array $credentials The credentials.
	 *
	 * @return string
	 */
	protected function sign_in_identity( $grant, array $credentials ) {
		return self::account_id( $grant );
	}

	/**
	 * The `encoded_account_id` stored beside the tokens; '' when there is none.
	 *
	 * @param mixed $grant The stored `/v2` tokens.
	 *
	 * @return string
	 */
	public static function account_id( $grant ) {
		$id = is_array( $grant ) && is_string( $grant['encoded_account_id'] ?? null ) ? $grant['encoded_account_id'] : '';

		return 1 === preg_match( '/\A[A-Za-z0-9_-]{1,128}\z/', $id ) ? $id : '';
	}

	/**
	 * @return string
	 */
	protected function fingerprint_version() {
		return 'constant-contact-adoption-v1';
	}

	/**
	 * One stored token, as the platform takes it; '' when there is none.
	 *
	 * @param mixed  $grant The stored `/v2` tokens.
	 * @param string $name  `access_token` or `refresh_token`.
	 *
	 * @return string
	 */
	private static function token( $grant, $name ) {
		$token = is_array( $grant ) && is_string( $grant[ $name ] ?? null ) ? $grant[ $name ] : '';

		return 1 === preg_match( self::TOKEN_PATTERN, $token ) ? $token : '';
	}
}
