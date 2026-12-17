<?php
namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App_Integrations\App_Account_Adoption_Context;

/**
 * What authorizes a Brevo take-over ({@see App_Account_Adoption_Context}): the
 * site's `/v2` key (`automator_brevo_api_key`), which leaves the site as
 * `credentials.api_key`, the name the platform's take-over takes
 * (`BrevoAccountAdopter`; `api-key` is refused). No copy of the key is kept.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Brevo_Adoption_Context extends App_Account_Adoption_Context {

	/** A key as the platform takes it: printable, no spaces, at most 512 bytes. */
	const KEY_PATTERN = '/\A[\x21-\x7E]{1,512}\z/';

	/**
	 * @return string
	 */
	public function grant_option() {
		return Brevo_Route::LOCAL_TOKEN_OPTION;
	}

	/**
	 * The key; a key the platform would refuse is no key to take over.
	 *
	 * @param mixed $grant The stored `/v2` key.
	 *
	 * @return array{api_key?: string}
	 */
	public function credentials( $grant ) {
		if ( ! is_string( $grant ) || 1 !== preg_match( self::KEY_PATTERN, $grant ) ) {
			return array();
		}

		return array( 'api_key' => $grant );
	}

	/**
	 * @param array $credentials The credentials.
	 *
	 * @return string
	 */
	protected function grant_identity( array $credentials ) {
		return (string) ( $credentials['api_key'] ?? '' );
	}

	/**
	 * @return string
	 */
	protected function fingerprint_version() {
		return 'brevo-adoption-v1';
	}
}
