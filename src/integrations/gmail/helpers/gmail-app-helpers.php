<?php
/**
 * Gmail App Helpers
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Gmail;

use Uncanny_Automator\App\Infrastructure\Connections\External_User;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Connections_Api;
use Uncanny_Automator\App_Integrations\App_Helpers;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;

/**
 * Class Gmail_App_Helpers
 *
 * @property Gmail_Api_Caller $api
 *
 * @package Uncanny_Automator\Integrations\Gmail
 *
 * @since 8.3.0
 */
class Gmail_App_Helpers extends App_Helpers {

	/**
	 * The connected Google account as the settings page shows it: its name,
	 * address and photo.
	 *
	 * The platform describes the account beside every connection it answers
	 * (`external_user_label`, the address; `external_user_name`;
	 * `external_user_avatar_url`), and connection sync keeps that in the row.
	 * A row that knows the address is read as it is (a name or photo the
	 * platform does not know is ''). A row without the address is completed
	 * once from the platform's list of this site's connections: a sign-in
	 * writes its row before the list is synced. Gmail has no account route of its
	 * own (its scopes allow sending only).
	 *
	 * Kept with the connection it describes, and read again once another connection is the default.
	 * Kept for 7 days, like every app's account info
	 * ({@see App_Helpers::clear_account_info_cache()} forgets it on
	 * disconnect). The connection's own
	 * `label` is never the address: the platform names every new connection
	 * "New connection".
	 *
	 * @return array{name: string, email: string, avatar_url: string}|array{} Empty while the address is unknown.
	 */
	public function get_account_info() {
		$connection = automator_connection_registry()->get_default( (string) $this->get_integration() );

		if ( null === $connection ) {
			return array();
		}

		// What was cached for another connection (an account revoked, then a sign-in as another) is that account's.
		$cached = get_transient( $this->get_account_info_transient_key() );

		if ( is_array( $cached ) && '' !== (string) ( $cached['email'] ?? '' ) && $connection->connection_id() === $this->account_info_connection_id() ) {
			return $cached;
		}

		$account = External_User::from_fields( $connection->metadata() );

		if ( '' === $account->label() ) {
			$account = $this->listed_account( $connection->connection_id() )->completed_by( $account );
		}

		if ( '' === $account->label() ) {
			return array();
		}

		$info = array(
			'name'       => $account->name(),
			'email'      => $account->label(),
			'avatar_url' => $account->avatar_url(),
		);

		$this->remember_account_info( $info, $connection->connection_id(), 7 * DAY_IN_SECONDS );

		return $info;
	}

	/**
	 * The addresses in a field: separated by commas or semicolons, with the
	 * spaces around them and empty entries dropped.
	 *
	 * @param mixed $value The field's parsed value.
	 *
	 * @return string[]
	 */
	public function address_list( $value ) {
		if ( ! is_scalar( $value ) ) {
			return array();
		}

		$addresses = array_map( 'trim', preg_split( '/[,;]/', (string) $value ) );

		return array_values(
			array_filter(
				$addresses,
				function ( $address ) {
					return '' !== $address;
				}
			)
		);
	}

	/**
	 * The account as the platform's list describes the connection; nothing
	 * known when the list cannot be read or does not name it.
	 *
	 * @param string $connection_id The connection.
	 *
	 * @return External_User
	 */
	private function listed_account( $connection_id ) {
		$list = ( new Platform_Connections_Api() )->list_connections();

		if ( $list->is_ok() ) {
			foreach ( $list->connections() as $connection ) {
				if ( $connection_id === $connection->connection_id() ) {
					return $connection->external_user();
				}
			}
		}

		return External_User::from_fields( array() );
	}
}
