<?php
/**
 * Token Refresh Lock Trait
 *
 * Provides mutex-based locking to prevent concurrent token refresh attempts.
 * This trait is designed to work with classes extending the abstract Api_Caller class.
 *
 * IMPORTANT: Token management should ideally be offloaded to the API proxy via
 * vault credential management whenever possible. This trait is intended for
 * edge cases where in-plugin token refresh is required, such as:
 *
 * - Integrations where users configure their own OAuth apps (e.g., GoTo products)
 * - Legacy integrations being migrated that require backwards compatibility
 * - Integrations with specific redirect_uri constraints
 *
 * When implementing new integrations, always prefer API proxy token management
 * over in-plugin refresh logic.
 *
 * @since   7.1
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\App_Integrations;

use Exception;

/**
 * Trait Token_Refresh_Lock
 *
 * Usage:
 * 1. Use this trait in your Api_Caller class
 * 2. The lock key is auto-generated from helpers->get_settings_id()
 * 3. Call handle_token_refresh_with_lock() in your token refresh logic
 *
 * Example:
 * ```php
 * class My_Api_Caller extends Api_Caller {
 *     use Token_Refresh_Lock;
 *
 *     public function prepare_request_credentials( $credentials, $args ) {
 *         $expires_at = $credentials['expires_at'] ?? 0;
 *         if ( $this->is_token_expiring( $expires_at ) ) {
 *             $credentials = $this->handle_token_refresh_with_lock(
 *                 $credentials,
 *                 array( $this, 'refresh_and_store_token' )
 *             );
 *         }
 *         return $credentials;
 *     }
 * }
 * ```
 */
trait Token_Refresh_Lock {

	/**
	 * The transient key used for the refresh lock.
	 *
	 * @var string
	 */
	private $token_refresh_lock_key = '';

	/**
	 * Buffer time in seconds before token expiry to trigger refresh.
	 *
	 * @var int
	 */
	private $token_refresh_buffer_seconds = 300; // 5 minutes

	/**
	 * Maximum time in seconds to wait for another request to complete token refresh.
	 *
	 * @var int
	 */
	private $token_refresh_wait_timeout = 5;

	/**
	 * Lock duration in seconds. Should be longer than expected refresh time.
	 *
	 * @var int
	 */
	private $token_refresh_lock_duration = 15;

	/**
	 * Set a custom token refresh lock key.
	 *
	 * Optional - by default the lock key is auto-generated from helpers->get_settings_id().
	 * Use this only if you need a custom key.
	 *
	 * @param string $lock_key The transient key for the lock.
	 *
	 * @return void
	 */
	protected function set_token_refresh_lock_key( $lock_key ) {
		$this->token_refresh_lock_key = $lock_key;
	}

	/**
	 * Get the token refresh lock key.
	 *
	 * Auto-generates from helpers->get_settings_id() if not explicitly set.
	 *
	 * @return string The lock key.
	 * @throws Exception If lock key cannot be determined.
	 */
	protected function get_token_refresh_lock_key() {

		// Return custom key if set.
		if ( ! empty( $this->token_refresh_lock_key ) ) {
			return $this->token_refresh_lock_key;
		}

		// Auto-generate from helpers settings_id.
		if ( isset( $this->helpers ) && method_exists( $this->helpers, 'get_settings_id' ) ) {
			$settings_id = $this->helpers->get_settings_id();
			if ( ! empty( $settings_id ) ) {
				return 'automator_' . str_replace( '-', '_', $settings_id ) . '_token_refresh_lock';
			}
		}

		throw new Exception( 'Token refresh lock key could not be determined. Ensure helpers->get_settings_id() is available or call set_token_refresh_lock_key().' );
	}

	/**
	 * Set the buffer time before token expiry to trigger refresh.
	 *
	 * @param int $seconds Buffer time in seconds.
	 *
	 * @return void
	 */
	protected function set_token_refresh_buffer_seconds( $seconds ) {
		$this->token_refresh_buffer_seconds = absint( $seconds );
	}

	/**
	 * Get the buffer time before token expiry to trigger refresh.
	 *
	 * @return int Buffer time in seconds.
	 */
	protected function get_token_refresh_buffer_seconds() {
		return $this->token_refresh_buffer_seconds;
	}

	/**
	 * Set the maximum wait timeout for concurrent refresh.
	 *
	 * @param int $seconds Wait timeout in seconds.
	 *
	 * @return void
	 */
	protected function set_token_refresh_wait_timeout( $seconds ) {
		$this->token_refresh_wait_timeout = absint( $seconds );
	}

	/**
	 * Get the maximum wait timeout for concurrent refresh.
	 *
	 * @return int Wait timeout in seconds.
	 */
	protected function get_token_refresh_wait_timeout() {
		return $this->token_refresh_wait_timeout;
	}

	/**
	 * Set the lock duration.
	 *
	 * @param int $seconds Lock duration in seconds.
	 *
	 * @return void
	 */
	protected function set_token_refresh_lock_duration( $seconds ) {
		$this->token_refresh_lock_duration = absint( $seconds );
	}

	/**
	 * Get the lock duration.
	 *
	 * @return int Lock duration in seconds.
	 */
	protected function get_token_refresh_lock_duration() {
		return $this->token_refresh_lock_duration;
	}

	/**
	 * Handle token refresh with locking to prevent concurrent refreshes.
	 *
	 * @param array    $credentials      The current credentials.
	 * @param callable $refresh_callback Callback that performs the actual refresh.
	 *                                   Should accept $credentials and return refreshed credentials.
	 *
	 * @return array The refreshed credentials.
	 * @throws Exception If token refresh fails or times out.
	 */
	protected function handle_token_refresh_with_lock( $credentials, $refresh_callback ) {

		// Try to acquire the lock atomically.
		$lock_acquired = $this->acquire_refresh_lock();

		if ( $lock_acquired ) {
			try {
				// We acquired the lock - perform the refresh.
				$credentials = call_user_func( $refresh_callback, $credentials );
			} finally {
				// Always release the lock.
				$this->release_refresh_lock();
			}
		} else {
			// Another request is refreshing - wait for completion.
			$this->wait_for_refresh_completion();

			// Fetch the latest credentials (refreshed by the other request).
			$credentials = $this->helpers->get_credentials();
		}

		return $credentials;
	}

	/**
	 * Attempt to acquire the refresh lock atomically.
	 *
	 * @return bool True if lock was acquired, false if already locked.
	 */
	protected function acquire_refresh_lock() {

		$lock_key = $this->get_token_refresh_lock_key();

		// Check if lock exists - if so, another process is refreshing.
		if ( get_transient( $lock_key ) ) {
			return false;
		}

		// Set lock with configured duration.
		set_transient( $lock_key, true, $this->get_token_refresh_lock_duration() );

		return true;
	}

	/**
	 * Release the refresh lock.
	 *
	 * @return void
	 */
	protected function release_refresh_lock() {
		delete_transient( $this->get_token_refresh_lock_key() );
	}

	/**
	 * Wait for another request to complete token refresh.
	 *
	 * @return void
	 * @throws Exception If wait times out.
	 */
	protected function wait_for_refresh_completion() {

		$lock_key   = $this->get_token_refresh_lock_key();
		$timeout    = $this->get_token_refresh_wait_timeout();
		$start_time = time();

		while ( get_transient( $lock_key ) ) {
			if ( time() - $start_time >= $timeout ) {
				throw new Exception(
					esc_html__( 'Token refresh timeout. Please try again.', 'uncanny-automator' ),
					500
				);
			}
			usleep( 100000 ); // 100ms polling interval.
		}
	}

	/**
	 * Check if token is expired, about to expire, or missing expiry data.
	 *
	 * @param int $expires_at Unix timestamp when token expires.
	 *
	 * @return bool True if token needs refresh.
	 */
	protected function is_token_expiring( $expires_at ) {
		// If expires_at is not set, trigger refresh to get proper expiry data.
		if ( $expires_at <= 0 ) {
			return true;
		}

		$buffer = $this->get_token_refresh_buffer_seconds();

		return time() > ( $expires_at - $buffer );
	}

	/**
	 * The credentials another request stored since these were read, when it rotated the refresh token.
	 *
	 * The refresh lock is a transient and the credentials are read before it is taken, so a request can hold
	 * credentials another request has already replaced. Refreshing with the old refresh token then fails, or
	 * overwrites the newer pair. A caller checks here, inside the lock and before its HTTP call, and uses what is
	 * stored when it is returned.
	 *
	 * The stored credentials are adopted only when they belong to the same account: every identity key the held
	 * credentials carry (the organizer, the email, the user) matches. A grant for another account, one that was
	 * disconnected, and a stored value the database did not answer for all stop the refresh with an exception, so the
	 * OAuth call is never made without a stored grant that was read.
	 *
	 * @since 8.3.0
	 *
	 * @param array    $used          The credentials the request holds.
	 * @param string[] $identity_keys The keys naming the account the credentials belong to.
	 *
	 * @return array|null The stored credentials when their refresh token is another one; null when it is the same one.
	 * @throws \RuntimeException When the stored grant could not be read, is gone, or belongs to another account.
	 */
	protected function credentials_rotated_since( array $used, array $identity_keys = array() ) {

		$stored = $this->read_stored_credentials()['credentials'];

		if ( array() === $stored ) {
			throw new \RuntimeException( 'The credentials were removed while they were refreshed.' );
		}

		$this->require_same_account( $used, $stored, $identity_keys );

		$used_token   = (string) ( $used['refresh_token'] ?? '' );
		$stored_token = (string) ( $stored['refresh_token'] ?? '' );

		return '' !== $used_token && '' !== $stored_token && ! hash_equals( $used_token, $stored_token ) ? $stored : null;
	}

	/**
	 * Stop when the stored credentials belong to another account than the held ones: every identity key the held
	 * credentials carry (the organizer, the email, the user) must match.
	 *
	 * @param array    $used          The credentials the request holds.
	 * @param array    $stored        The credentials stored now.
	 * @param string[] $identity_keys The keys naming the account.
	 *
	 * @return void
	 * @throws \RuntimeException When the account differs.
	 */
	private function require_same_account( array $used, array $stored, array $identity_keys ) {
		foreach ( $identity_keys as $key ) {
			if ( isset( $used[ $key ] ) && '' !== $used[ $key ] && ( $stored[ $key ] ?? null ) != $used[ $key ] ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Identity values compare by value (a user array, a key as string or number).
				throw new \RuntimeException( 'The connected account changed while the credentials were refreshed.' );
			}
		}
	}

	/**
	 * Store the credentials a refresh returned, built from what is stored now, never from what was read before the HTTP call.
	 *
	 * The new value is written only while the stored one is the one it was built from, and a lost race reads again,
	 * checks the account again and builds again; nothing is forced over another request's write. When the stored
	 * refresh token is no longer the one this request refreshed with, another request refreshed first and its
	 * credentials are kept as they are. A grant that was removed meanwhile is not written back. Credentials only
	 * WordPress's own options hold (the key an earlier release wrote) are moved into Automator's store by the same
	 * conditional write, which fails when a row appeared meanwhile.
	 *
	 * @since 8.3.0
	 *
	 * @param array    $used          The credentials the refresh was made with.
	 * @param string[] $identity_keys The keys naming the account the credentials belong to.
	 * @param callable $build         Takes the stored credentials and returns the credentials to store.
	 *
	 * @return array The credentials now stored.
	 * @throws \RuntimeException When the stored credentials could not be read, were removed, belong to another account, or kept changing; nothing was forced.
	 */
	protected function store_refreshed_credentials( array $used, array $identity_keys, callable $build ) {

		$option             = $this->helpers->get_credentials_option_name();
		$used_refresh_token = (string) ( $used['refresh_token'] ?? '' );

		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$read   = $this->read_stored_credentials();
			$stored = $read['credentials'];

			if ( array() === $stored ) {
				throw new \RuntimeException( 'The credentials were removed while they were refreshed.' );
			}

			// Checked on every attempt: another account may have signed in while the platform was asked.
			$this->require_same_account( $used, $stored, $identity_keys );

			$stored_token = (string) ( $stored['refresh_token'] ?? '' );
			if ( '' !== $used_refresh_token && '' !== $stored_token && ! hash_equals( $used_refresh_token, $stored_token ) ) {
				return $stored;
			}

			$new = $build( $stored );

			if ( automator_options()->update_option_if_unchanged( $option, $new, $read['raw'] ) ) {
				return $new;
			}
		}

		throw new \RuntimeException( 'The credentials changed while they were refreshed.' );
	}

	/**
	 * The credentials as the database holds them now: Automator's own store, else the key an earlier release wrote in
	 * WordPress's options (the read looks at both). Nothing stored at all is an empty array.
	 *
	 * @return array{raw: string|null, credentials: array}
	 * @throws \RuntimeException When the database did not answer.
	 */
	private function read_stored_credentials() {

		$option = $this->helpers->get_credentials_option_name();

		automator_options()->forget_cached( $option );
		$raw = automator_options()->get_stored_value_strictly( $option );

		if ( null === $raw ) {
			return array(
				'raw'         => null,
				'credentials' => array(),
			);
		}

		$credentials = \Uncanny_Automator\Automator_Option_Formatter::format_value( $raw, null, null, $option );

		return array(
			'raw'         => $raw,
			'credentials' => is_array( $credentials ) ? $credentials : array(),
		);
	}
}
