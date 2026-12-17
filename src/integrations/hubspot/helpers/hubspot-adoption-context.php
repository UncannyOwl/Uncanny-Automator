<?php
namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App_Integrations\App_Account_Adoption_Context;

/**
 * What authorizes a HubSpot take-over ({@see App_Account_Adoption_Context}): the
 * reference the `/v2` sign-in left on the site (`automator_hubspot_api_credentials`):
 * the portal's id and the vault signature, which is the credential the platform
 * fingerprints. No token is held here, so none leaves the site; the platform reads
 * the portal's shared `/v2` row with the signature (Automator-Platform
 * `app/Integrations/HubSpot/README.md`, "The account on the platform").
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class HubSpot_Adoption_Context extends App_Account_Adoption_Context {

	/** A portal id as the platform takes it: digits, the same string the connection's `external_user_id` holds. */
	const PORTAL_ID_PATTERN = '/\A[1-9][0-9]{0,19}\z/';

	/**
	 * The stored reference's portal id, as the platform's account key: digits with no leading zero.
	 *
	 * @param mixed $grant The stored `/v2` sign-in.
	 *
	 * @return string '' when there is none.
	 */
	public static function portal_id( $grant ): string {
		$id = is_array( $grant ) && ( is_string( $grant['hubspot_id'] ?? null ) || is_int( $grant['hubspot_id'] ?? null ) ) ? trim( (string) $grant['hubspot_id'] ) : '';

		return 1 === preg_match( self::PORTAL_ID_PATTERN, $id ) ? $id : '';
	}

	/**
	 * The stored reference's vault signature: a non-blank string.
	 *
	 * @param mixed $grant The stored `/v2` sign-in.
	 *
	 * @return string '' when there is none.
	 */
	public static function vault_signature( $grant ): string {
		$signature = is_array( $grant ) && is_string( $grant['vault_signature'] ?? null ) ? $grant['vault_signature'] : '';

		return '' !== trim( $signature ) ? $signature : '';
	}

	/**
	 * @return string
	 */
	public function grant_option() {
		return HubSpot_Route::LOCAL_TOKEN_OPTION;
	}

	/**
	 * The portal and the vault signature: a retry carries the same portal, or the platform answers 409 CONFLICT, so
	 * both come from the one stored reference. A reference missing either is none to take over (a pre-vault site
	 * holds none: it signs in, or migrates to the vault first).
	 *
	 * @param mixed $grant The stored `/v2` sign-in.
	 *
	 * @return array{hubspot_id?: string, vault_signature?: string}
	 */
	public function credentials( $grant ) {
		$portal    = self::portal_id( $grant );
		$signature = self::vault_signature( $grant );

		if ( '' === $portal || '' === $signature ) {
			return array();
		}

		return array(
			'hubspot_id'      => $portal,
			'vault_signature' => $signature,
		);
	}

	/**
	 * @param array $credentials The credentials.
	 *
	 * @return string
	 */
	protected function grant_identity( array $credentials ) {
		return (string) ( $credentials['hubspot_id'] ?? '' ) . '|' . (string) ( $credentials['vault_signature'] ?? '' );
	}

	/**
	 * @return string
	 */
	protected function fingerprint_version() {
		return 'hubspot-adoption-v1';
	}
}
