<?php
//phpcs:disable PHPCompatibility.Operators.NewOperators.t_coalesceFound

namespace Uncanny_Automator\Integrations\Threads;

use Exception;
use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\Automator_Option_Formatter;

/**
 * Class Threads_App_Helpers
 *
 * @package Uncanny_Automator
 * @property Threads_Api_Caller $api
 */
class Threads_App_Helpers extends App_Helpers {

	/**
	 * Validate credentials format.
	 *
	 * @param array $credentials
	 * @param array $args Optional additional arguments
	 * @return array
	 * @throws Exception
	 */
	public function validate_credentials( $credentials, $args = array() ) {
		if ( empty( $credentials['access_token'] ) || empty( $credentials['user_id'] ) ) {
			throw new Exception( 'Missing or invalid credentials. Please reconnect your account.' );
		}
		return $credentials;
	}

	/**
	 * The stored credentials as the database holds them now, never from a cache, for a write that may land only
	 * over them ({@see store_credentials_if_unchanged()}).
	 *
	 * @since 8.3.0
	 *
	 * @return array{raw: string, credentials: array}|null Null when no credentials are stored.
	 * @throws \RuntimeException When the database does not answer.
	 */
	public function read_stored_credentials() {

		$option = $this->get_credentials_option_name();
		$raw    = automator_options()->get_stored_value_strictly( $option );

		if ( null === $raw ) {
			return null;
		}

		$credentials = Automator_Option_Formatter::format_value( $raw, null, null, $option );

		return array(
			'raw'         => $raw,
			'credentials' => is_array( $credentials ) ? $credentials : array(),
		);
	}

	/**
	 * Store credentials only while the database still holds exactly the value read_stored_credentials() read: a
	 * reconnect, a disconnect or another answer's write in between wins, and nothing is stored.
	 *
	 * @since 8.3.0
	 *
	 * @param string $raw         The stored value read_stored_credentials() returned.
	 * @param array  $credentials The credentials to store.
	 *
	 * @return bool Whether these credentials were written.
	 */
	public function store_credentials_if_unchanged( string $raw, array $credentials ): bool {
		return automator_options()->update_option_if_unchanged( $this->get_credentials_option_name(), $this->prepare_credentials_for_storage( $credentials ), $raw );
	}

	/**
	 * Get account info for settings display.
	 *
	 * @return array
	 */
	public function get_account_info() {
		try {
			$credentials = $this->get_credentials();
			return array(
				'name' => ! empty( $credentials['user_id'] ) ? sprintf( 'User ID: %s', $credentials['user_id'] ) : '',
				'id'   => $credentials['user_id'] ?? '',
			);
		} catch ( Exception $e ) {
			return array(
				'name' => '',
				'id'   => '',
			);
		}
	}
}
