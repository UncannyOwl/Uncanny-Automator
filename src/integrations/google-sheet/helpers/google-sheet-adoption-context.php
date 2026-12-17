<?php
namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App_Integrations\App_Account_Adoption_Context;

/**
 * What authorizes a Google Sheets take-over ({@see App_Account_Adoption_Context}):
 * the stored `/v2` grant, sent whole, named in the fingerprint by its refresh
 * token. No stored token copy.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Google_Sheet_Adoption_Context extends App_Account_Adoption_Context {

	/**
	 * @return string
	 */
	public function grant_option() {
		return Google_Sheet_Helpers::OPTION_KEY;
	}

	/**
	 * The stored grant, while it holds a refresh token.
	 *
	 * @param mixed $grant The stored `/v2` Sheets grant.
	 *
	 * @return array
	 */
	public function credentials( $grant ) {
		return is_array( $grant ) && is_string( $grant['refresh_token'] ?? null ) && '' !== $grant['refresh_token'] ? $grant : array();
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
		return 'sheets-adoption-v1';
	}
}
