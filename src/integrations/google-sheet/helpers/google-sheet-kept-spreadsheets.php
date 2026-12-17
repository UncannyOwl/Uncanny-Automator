<?php
namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The linked spreadsheets a Disconnect empties, kept for the Google user who
 * disconnected and given back when that user signs in again (the lead, G26,
 * 2026-11-20). Any other account starts empty, and its sign-in forgets them.
 *
 * On the shared Google account the account is its platform identity (the
 * connection's `identity_id`): the platform keeps one identity per verified
 * Google account, so the same account signs back in on the same identity, and
 * the comparison needs no call to Google that could fail. A `/v2` grant is
 * named by keyed hashes of Google's user id (the id token's `sub`) and of its
 * address, never by either in the clear, with the take-over's identity beside
 * them when it has one. The user id decides when both grants carry one, so an
 * address now held by another Google user starts empty; the address decides
 * only for a grant without it.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Kept_Spreadsheets {

	/**
	 * Keep the list Disconnect is about to empty, under the account that holds
	 * it. An empty list or an account that can't be named keeps nothing, and
	 * leaves what an earlier run kept: a retried disconnect finds the list
	 * already empty.
	 *
	 * @since 8.3.0
	 *
	 * @param array    $spreadsheets The linked list.
	 * @param mixed    $credentials  The grant on file.
	 * @param callable $email        Returns the connected account's address, '' when unknown.
	 * @param string   $identity_id  The take-over connection's identity, '' when it has none.
	 *
	 * @return bool False when the list could not be kept: nothing was changed, and the linked list stays.
	 */
	public function keep( array $spreadsheets, $credentials, callable $email, $identity_id = '' ) {

		if ( array() === $spreadsheets ) {
			return true;
		}

		$account = $this->account( $credentials, $email );

		if ( null === $account ) {
			return true;
		}

		if ( '' !== (string) $identity_id ) {
			$account['identity'] = (string) $identity_id;
		}

		return $this->store( $account, $spreadsheets );
	}

	/**
	 * The kept list, when the grant that signs in is the same Google user's;
	 * nothing otherwise.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed    $credentials The new grant.
	 * @param callable $email       Returns the connected account's address, '' when unknown.
	 *
	 * @return array
	 * @throws \RuntimeException When the kept list could not be read: it is neither empty nor forgotten.
	 */
	public function kept_for( $credentials, callable $email ) {

		$kept = automator_options()->get_option_strictly( 'automator_google_sheets_kept_spreadsheets', false );

		if ( ! is_array( $kept ) || ! is_array( $kept['account'] ?? null ) || ! is_array( $kept['spreadsheets'] ?? null ) ) {
			return array();
		}

		$account = $this->account( $credentials, $email );

		return null !== $account && $this->same_account( $kept['account'], $account ) ? $kept['spreadsheets'] : array();
	}

	/**
	 * Keep the list for the account Sheets uses on the shared Google account,
	 * named by its platform identity: that connection holds no grant. An empty
	 * list or identity keeps nothing and leaves what an earlier run kept.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $spreadsheets The linked list.
	 * @param string $identity_id  The connection's identity.
	 *
	 * @return bool False when the list could not be kept: nothing was changed, and the linked list stays.
	 */
	public function keep_for_identity( array $spreadsheets, $identity_id ) {

		if ( array() === $spreadsheets || '' === (string) $identity_id ) {
			return true;
		}

		return $this->store( array( 'identity' => (string) $identity_id ), $spreadsheets );
	}

	/**
	 * Keep the rows under the account, under the kept option's lock. Rows an earlier disconnect kept for the same
	 * account and that were not given back yet (a restore that could not be saved) are kept with them, never replaced
	 * by them.
	 *
	 * @param array $account      The account the rows are kept under.
	 * @param array $spreadsheets The rows.
	 *
	 * @return bool False when the earlier record could not be read or the rows could not be written: nothing was
	 *              changed, and the caller leaves the linked list where it is.
	 */
	private function store( array $account, array $spreadsheets ) {

		$spreadsheets = array_values( $spreadsheets );

		try {
			( new Locked_Option_Change() )->change(
				'automator_google_sheets_kept_spreadsheets',
				function ( $earlier ) use ( $account, $spreadsheets ) {
					if ( is_array( $earlier ) && is_array( $earlier['account'] ?? null ) && is_array( $earlier['spreadsheets'] ?? null ) && $this->same_record( $earlier['account'], $account ) ) {
						$ids = array();
						foreach ( $spreadsheets as $spreadsheet ) {
							$ids[ (string) ( is_array( $spreadsheet ) ? ( $spreadsheet['id'] ?? '' ) : '' ) ] = true;
						}
						foreach ( $earlier['spreadsheets'] as $spreadsheet ) {
							if ( is_array( $spreadsheet ) && ! isset( $ids[ (string) ( $spreadsheet['id'] ?? '' ) ] ) ) {
								$spreadsheets[] = $spreadsheet;
							}
						}
					}

					return array(
						'account'      => $account,
						'spreadsheets' => $spreadsheets,
					);
				},
				array(),
				false,
				false
			);
		} catch ( \RuntimeException $unsaved ) {
			unset( $unsaved );
			return false;
		}

		return true;
	}

	/**
	 * The kept list, when the account signing in through the shared Google
	 * account is on the identity it was kept under; nothing otherwise.
	 *
	 * @since 8.3.0
	 *
	 * @param string $identity_id The new connection's identity.
	 *
	 * @return array
	 * @throws \RuntimeException When the kept list could not be read: it is neither empty nor forgotten.
	 */
	public function kept_for_identity( $identity_id ) {

		$kept = automator_options()->get_option_strictly( 'automator_google_sheets_kept_spreadsheets', false );

		if ( '' === (string) $identity_id || ! is_array( $kept ) || ! is_array( $kept['spreadsheets'] ?? null ) ) {
			return array();
		}

		$kept_identity = is_string( $kept['account']['identity'] ?? null ) ? $kept['account']['identity'] : '';

		return '' !== $kept_identity && hash_equals( $kept_identity, (string) $identity_id ) ? $kept['spreadsheets'] : array();
	}

	/**
	 * Keep nothing: the sign-in got the list back, or was another account's.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function forget() {
		automator_delete_option( 'automator_google_sheets_kept_spreadsheets' );
	}

	/**
	 * The grant's account as the hashes of its Google user id and of its
	 * address, each '' when unknown; null when neither is known. The address
	 * is the id token's, else the one the connected account reports.
	 *
	 * @param mixed    $credentials The grant.
	 * @param callable $email       Returns the connected account's address, '' when unknown.
	 *
	 * @return array{sub: string, email: string}|null
	 */
	private function account( $credentials, callable $email ) {

		if ( ! is_array( $credentials ) || array() === $credentials ) {
			return null;
		}

		$claims  = $this->id_token_claims( (string) ( $credentials['id_token'] ?? '' ) );
		$sub     = is_string( $claims['sub'] ?? null ) ? trim( $claims['sub'] ) : '';
		$address = is_string( $claims['email'] ?? null ) ? $claims['email'] : (string) $email();

		return $this->account_of( $sub, $address );
	}

	/**
	 * An account as the hashes of its Google user id and of its address,
	 * each '' when unknown; null when neither is known.
	 *
	 * @param string $sub     Google's user id, '' when unknown.
	 * @param string $address The address, '' when unknown.
	 *
	 * @return array{sub: string, email: string}|null
	 */
	private function account_of( $sub, $address ) {

		$address = strtolower( trim( $address ) );

		if ( '' === $sub && '' === $address ) {
			return null;
		}

		return array(
			'sub'   => '' === $sub ? '' : $this->hash( 'sub', $sub ),
			'email' => '' === $address ? '' : $this->hash( 'email', $address ),
		);
	}

	/**
	 * Whether a kept record is the account now keeping: by the Google user id or address, or by the identity.
	 *
	 * @param array $kept The kept list's account.
	 * @param array $now  The account keeping now.
	 *
	 * @return bool
	 */
	private function same_record( array $kept, array $now ) {

		if ( isset( $now['sub'], $now['email'] ) ) {
			return $this->same_account( $kept, $now );
		}

		$identity = is_string( $now['identity'] ?? null ) ? $now['identity'] : '';

		return '' !== $identity && is_string( $kept['identity'] ?? null ) && hash_equals( $kept['identity'], $identity );
	}

	/**
	 * Whether two kept accounts are the same Google user.
	 *
	 * @param array $kept The account kept.
	 * @param array $now  The account now.
	 *
	 * @return bool
	 */
	private function same_account( array $kept, array $now ) {

		$kept_sub = is_string( $kept['sub'] ?? null ) ? $kept['sub'] : '';

		if ( '' !== $kept_sub && '' !== $now['sub'] ) {
			return hash_equals( $kept_sub, $now['sub'] );
		}

		$kept_email = is_string( $kept['email'] ?? null ) ? $kept['email'] : '';

		return '' !== $kept_email && '' !== $now['email'] && hash_equals( $kept_email, $now['email'] );
	}

	/**
	 * The claims of Google's id token, the JWT the OAuth return carries; empty
	 * when there is none or it is not Google's. Read only to name the account:
	 * the token is never sent anywhere or trusted for access.
	 *
	 * @param string $id_token The id token.
	 *
	 * @return array
	 */
	private function id_token_claims( $id_token ) {

		$parts = explode( '.', $id_token );

		if ( 3 !== count( $parts ) ) {
			return array();
		}

		$payload = base64_decode( strtr( $parts[1], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads the payload of Google's id token, a JWT.
		$claims  = false === $payload ? null : json_decode( $payload, true );

		return is_array( $claims ) && in_array( $claims['iss'] ?? '', array( 'https://accounts.google.com', 'accounts.google.com' ), true ) ? $claims : array();
	}

	/**
	 * A keyed hash, so a stored value can't be matched to an address by
	 * hashing guesses.
	 *
	 * @param string $kind  What the value is: `sub` or `email`.
	 * @param string $value The value.
	 *
	 * @return string
	 */
	private function hash( $kind, $value ) {
		return hash_hmac( 'sha256', $kind . ':' . $value, wp_salt( 'auth' ) );
	}
}
