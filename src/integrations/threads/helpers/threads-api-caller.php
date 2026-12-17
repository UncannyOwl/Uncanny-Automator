<?php
//phpcs:disable PHPCompatibility.Operators.NewOperators.t_coalesceFound

namespace Uncanny_Automator\Integrations\Threads;

use Exception;
use Uncanny_Automator\App_Integrations\Api_Caller;

/**
 * Class Threads_Api_Caller
 *
 * @package Uncanny_Automator
 *
 * @property Threads_App_Helpers $helpers
 */
class Threads_Api_Caller extends Api_Caller {

	/**
	 * Seconds a renewal's expiry may run ahead of this site's clock plus the token's lifetime: clock skew between
	 * the platform and the site.
	 *
	 * @var int
	 */
	const EXPIRY_SKEW_SECONDS = 300;

	/**
	 * What the last request carried: the account, a fingerprint of its token (never the token) and its expiry.
	 *
	 * @var array{user_id?: string, token?: string, expiration?: int}
	 */
	private $sent_credentials = array();

	/**
	 * Prepare request credentials, and remember what the request carries so its answer is judged against it.
	 *
	 * @param array $credentials
	 * @param array $args
	 * @return string
	 */
	public function prepare_request_credentials( $credentials, $args ) {

		$this->sent_credentials = self::fingerprint( (array) $credentials );

		return wp_json_encode( $credentials );
	}

	/**
	 * Check response for errors.
	 *
	 * @param  mixed $response
	 * @param  array $args
	 *
	 * @return void
	 */
	public function check_for_errors( $response, $args = array() ) {

		// An answer, failed or not, may carry renewed credentials.
		$this->maybe_handle_updated_credentials( $response );

		if ( 201 !== $response['statusCode'] && 200 !== $response['statusCode'] && 209 !== $response['statusCode'] ) {
			// The platform's description says what went wrong; the status is the fallback.
			$this->throw_platform_description( $response );

			$message = sprintf(
				// translators: %d: HTTP status code
				esc_html_x( 'API Exception (status code: %d). An error has occurred while performing the action. Please try again later.', 'Threads', 'uncanny-automator' ),
				absint( $response['statusCode'] )
			);
			throw new \Exception( esc_html( $message ), absint( $response['statusCode'] ) );
		}
	}

	/**
	 * Store the credentials an answer carried back, only over the exact credentials its request was sent with.
	 *
	 * The platform renews the token on most posts and returns the credentials it used, renewed or not. While a post
	 * is in flight the site may connect another account, reconnect or disconnect this one, or store another answer's
	 * credentials; the newer state wins and this answer stores nothing. The check and the write are one conditional
	 * write, so a write that lands between them wins too. An answer naming another account than the one the post
	 * went out for is refused, never relabelled.
	 *
	 * @param array $response The answer.
	 *
	 * @return bool Whether this answer's credentials were written.
	 */
	public function maybe_handle_updated_credentials( $response ) {

		$returned = $response['data']['credentials'] ?? array();
		$sent     = $this->sent_credentials;

		if ( ! is_array( $returned ) || empty( $returned['access_token'] ) || empty( $sent['user_id'] ) || empty( $sent['token'] ) ) {
			return false;
		}

		if ( isset( $returned['user_id'] ) && '' !== (string) $returned['user_id'] && (string) $returned['user_id'] !== $sent['user_id'] ) {
			return false;
		}

		try {
			$read = $this->helpers->read_stored_credentials();
		} catch ( \RuntimeException $e ) {
			// The post went through; a read the database did not answer stores nothing rather than fail it.
			return false;
		}

		// Disconnected since: an answer never connects the account again.
		if ( null === $read || ! self::is_same_credentials( self::fingerprint( $read['credentials'] ), $sent ) ) {
			return false;
		}

		$returned['user_id']    = $sent['user_id'];
		$returned['expiration'] = $this->expiration_of( $returned, $sent );

		return $this->helpers->store_credentials_if_unchanged( $read['raw'], $returned );
	}

	/**
	 * Whether the stored credentials are the ones the request was sent with: account, token and expiry.
	 *
	 * @param array{user_id: string, token: string, expiration: int} $stored The stored credentials' fingerprint.
	 * @param array{user_id: string, token: string, expiration: int} $sent   What the request carried.
	 *
	 * @return bool
	 */
	private static function is_same_credentials( array $stored, array $sent ) {
		return '' !== $stored['token']
			&& $sent['user_id'] === $stored['user_id']
			&& hash_equals( $stored['token'], $sent['token'] )
			&& $sent['expiration'] === $stored['expiration'];
	}

	/**
	 * The expiry to store with an answer's credentials.
	 *
	 * A renewal carries the platform's own expiry: its clock at the renewal plus the lifetime. An expiry other than
	 * the one the request sent is that, and it is kept while it is no later than a token renewed now could last; the
	 * expiry the request sent, echoed back beside a new token, is not.
	 *
	 * Otherwise the expiry is the answer's arrival plus the token's lifetime, as before. The platform renews a
	 * Threads token only while the expiry the plugin sends is ten or more days away, so keeping the token's real
	 * expiry here would stop the renewals in its last ten days; that waits for the platform to own the expiry. A
	 * lifetime of zero or less is never read as a positive one: the expiry stays as it was.
	 *
	 * @param array                                                  $returned The answer's credentials.
	 * @param array{user_id: string, token: string, expiration: int} $sent     What the request carried.
	 *
	 * @return int
	 */
	private function expiration_of( array $returned, array $sent ) {

		$lifetime = (int) ( $returned['expires_in'] ?? 0 );
		$until    = (int) ( $returned['expiration'] ?? 0 );

		if ( $until !== $sent['expiration'] && 0 < $until && $until <= time() + max( 0, $lifetime ) + self::EXPIRY_SKEW_SECONDS ) {
			return $until;
		}

		if ( 0 < $lifetime ) {
			return time() + $lifetime;
		}

		return $sent['expiration'];
	}

	/**
	 * The account, a fingerprint of the token and the expiry of a set of credentials.
	 *
	 * @param array $credentials The credentials.
	 *
	 * @return array{user_id: string, token: string, expiration: int}
	 */
	private static function fingerprint( array $credentials ) {

		$token = (string) ( $credentials['access_token'] ?? '' );

		return array(
			'user_id'    => (string) ( $credentials['user_id'] ?? '' ),
			'token'      => '' === $token ? '' : hash( 'sha256', $token ),
			'expiration' => (int) ( $credentials['expiration'] ?? 0 ),
		);
	}

	/**
	 * Maybe handle updated credentials.
	 *
	 * @return string - The user ID from credentials.
	 * @throws \Exception If credentials are missing or invalid.
	 */
	public function get_credential_user_id() {
		$credentials = $this->helpers->get_credentials();

		$user_id = $credentials['user_id'] ?? '';

		if ( empty( $user_id ) ) {
			throw new \Exception( 'Missing or invalid credentials. Please reconnect your account through the settings page to continue.' );
		}

		return $user_id;
	}
}
