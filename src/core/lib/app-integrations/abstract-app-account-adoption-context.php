<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\Automator_Options_Query;
use Uncanny_Automator\Automator_Option_Formatter;
use Uncanny_Automator\App\Infrastructure\License\License_Manager;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration\Registration_Wire;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration_Challenge;

use function Uncanny_Automator\App\Infrastructure\automator_platform_site_registration;

/**
 * Class App_Account_Adoption_Context
 *
 * What authorizes a take-over of an app's existing `/v2` grant (App_Account_Adoption), read past request and object
 * caches: the grant, the license and the site's settled registration. No copy of the grant is kept.
 *
 * The fingerprint names the grant, never a rotating access token, so a token refresh keeps the operation and a new
 * grant starts its own. The license and the address are checked (the site must be registered under the license it
 * holds now, at the address it has now), not named: the platform carries a site's connections across a license change
 * and an address move, so a take-over confirmed before either stays the site's. A copy of the site is the platform's
 * copy handling's to refuse. Local disconnect and reconnect ordering is the journal's.
 *
 * An app names the option its grant is in, the credentials the take-over sends from it (Google Sheets its stored
 * grant, Google Calendar `{refresh_token}`), what in them names the grant, and its fingerprint's version.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class App_Account_Adoption_Context {

	/**
	 * @return string The option the app's `/v2` grant is kept in.
	 */
	abstract public function grant_option();

	/**
	 * The credentials the take-over sends, from the stored grant.
	 *
	 * @param mixed $grant The stored grant.
	 *
	 * @return array An empty array when the grant holds none the take-over route takes.
	 */
	abstract public function credentials( $grant );

	/**
	 * What in the credentials names the grant, for the fingerprint: never a rotating access token.
	 *
	 * @param array $credentials The credentials, empty without a grant.
	 *
	 * @return string
	 */
	abstract protected function grant_identity( array $credentials );

	/**
	 * @return string The fingerprint's version, e.g. `sheets-adoption-v1`.
	 */
	abstract protected function fingerprint_version();

	/**
	 * What in the stored grant names the sign-in, for the validated sign-in's memory alone ({@see App_Account_Adoption}):
	 * by default the grant itself, so a new grant is a new sign-in. An app whose grant's tokens rotate without the
	 * account changing (a refresh that stores a new refresh token) names the account instead, so a refresh keeps the
	 * sign-in. The take-over's own fingerprint stays the grant's: a rotated token is an operation of its own.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $grant       The stored grant.
	 * @param array $credentials The credentials {@see credentials()} took from it.
	 *
	 * @return string The identity; '' names none, and the grant is used.
	 */
	protected function sign_in_identity( $grant, array $credentials ) {
		return '';
	}

	/**
	 * The context, or null when the site has none ({@see read_strictly()}); a store that can't be read reads as none.
	 *
	 * @param bool $require_credentials Whether a site without the grant's credentials has no context.
	 *
	 * @return array{credentials: array, fingerprint: string}|null
	 */
	public function read( bool $require_credentials = true ): ?array {
		try {
			return $this->read_strictly( $require_credentials );
		} catch ( \RuntimeException | \JsonException $error ) {
			return null;
		}
	}

	/**
	 * The digest {@see read()} names the grant on file by, from the grant alone: what a validated sign-in is
	 * remembered by while the site's registration is still pending, when read() proves no context. Null when no
	 * grant is on file or it can't be read.
	 *
	 * @since 8.3.0
	 *
	 * @return string|null
	 */
	public function grant_fingerprint(): ?string {
		$query = new Automator_Options_Query();
		$raw   = $query->get_option_value( $this->grant_option() );
		if ( '' !== $query->get_db()->last_error || null === $raw ) {
			return null;
		}
		return $this->sign_in_key_for( Automator_Option_Formatter::format_value( $raw, null, null, $this->grant_option() ) );
	}

	/**
	 * What a validated sign-in of this grant is remembered by ({@see sign_in_identity()}).
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $grant A stored grant.
	 *
	 * @return string|null Null when the grant holds no credentials or can't be encoded.
	 */
	public function sign_in_key_for( $grant ): ?string {
		$credentials = $this->credentials( $grant );
		if ( array() === $credentials ) {
			return null;
		}
		try {
			return $this->sign_in_digest( $grant, $credentials );
		} catch ( \JsonException $error ) {
			return null;
		}
	}

	/**
	 * The take-over's fingerprint of a grant ({@see read()}'s `fingerprint`).
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $grant A stored grant.
	 *
	 * @return string|null Null when the grant holds no credentials or can't be encoded.
	 */
	public function fingerprint_for( $grant ): ?string {
		$credentials = $this->credentials( $grant );
		if ( array() === $credentials ) {
			return null;
		}
		try {
			return $this->digest( $credentials );
		} catch ( \JsonException $error ) {
			return null;
		}
	}

	/**
	 * The digest the validated sign-in is remembered by: the account's when the app names it, else the grant's.
	 *
	 * @param mixed $grant       The stored grant.
	 * @param array $credentials The credentials taken from it.
	 *
	 * @return string
	 * @throws \JsonException When it can't be encoded.
	 */
	private function sign_in_digest( $grant, array $credentials ): string {
		$identity = $this->sign_in_identity( $grant, $credentials );
		return '' === $identity ? $this->digest( $credentials ) : hash( 'sha256', wp_json_encode( array( $this->fingerprint_version(), 'sign-in', $identity ), JSON_THROW_ON_ERROR ) );
	}

	/**
	 * The digest of a grant's context.
	 *
	 * @param array $credentials The grant.
	 *
	 * @return string
	 * @throws \JsonException When the grant can't be encoded.
	 */
	private function digest( array $credentials ): string {
		return hash( 'sha256', wp_json_encode( array( $this->fingerprint_version(), $this->grant_identity( $credentials ) ), JSON_THROW_ON_ERROR ) );
	}

	/**
	 * The credentials and the context's digest, read fresh.
	 *
	 * @param bool $require_credentials False reads the site alone (a cancellation needs no grant).
	 *
	 * @throws \RuntimeException When the site's stored state can't be read.
	 * @return array{credentials: array, fingerprint: string, sign_in: string}|null Null is unproven.
	 */
	public function read_strictly( bool $require_credentials = true ): ?array {
		$on_error = static function (): void {
			throw new \RuntimeException( 'Account context could not be read.' );
		};
		add_action( 'uap_options_db_error', $on_error );
		try {
			$query       = new Automator_Options_Query();
			$read        = static function ( string $key ) use ( $query ) {
				$raw = $query->get_option_value( $key );
				if ( '' !== $query->get_db()->last_error ) {
					throw new \RuntimeException( 'Account context could not be read.' );
				}
				return null === $raw ? null : Automator_Option_Formatter::format_value( $raw, null, null, $key );
			};
			$grant       = $read( $this->grant_option() );
			$credentials = $this->credentials( $grant );
			if ( $require_credentials && array() === $credentials ) {
				return null;
			}
			$license            = ( new License_Manager() )->get_fresh_key();
			$host               = $read( 'automator_platform_registered_site_name' );
			$registered_license = $read( 'automator_platform_registered_license_fingerprint' );
			// The platform knows a site by its registered host; it issues no site id (`automator_platform_site_id`
			// stays unset), so the host is the site's identity here.
			if ( '' === $license || ! is_string( $host ) || '' === $host
				|| substr( hash( 'sha256', $license ), 0, 8 ) !== $registered_license
				|| ( new Registration_Wire() )->current_site_name() !== $host
				|| empty( $read( 'automator_platform_site_signing_secret' ) ) ) {
				return null;
			}
			// These fresh reads also catch a lifecycle change while the request is in flight.
			foreach ( array( 'automator_platform_copy_quarantine_state', Registration_Challenge::ATTEMPT_KEY, 'automator_site_register_reverify_reason', 'automator_site_register_superseded_at' ) as $key ) {
				if ( ! empty( $read( $key ) ) ) {
					return null;
				}
			}
			// Let the existing pace policy decide a refused delivery, but never from stale request memory.
			if ( $read( 'automator_site_register_refused_delivery' ) !== automator_get_option( 'automator_site_register_refused_delivery', null ) ) {
				return null;
			}
			$registration = automator_platform_site_registration();
			if ( null === $registration || ! $registration->is_settled() ) {
				return null;
			}
			return array(
				'credentials' => $credentials,
				'fingerprint' => $this->digest( $credentials ),
				'sign_in'     => $this->sign_in_digest( $grant, $credentials ),
			);
		} finally {
			remove_action( 'uap_options_db_error', $on_error );
		}
	}
}
