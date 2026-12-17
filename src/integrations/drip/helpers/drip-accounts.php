<?php

namespace Uncanny_Automator\Integrations\Drip;

/**
 * What the site knows of the Drip accounts its platform connection reaches: the accounts the platform last listed
 * (the triggers may watch only those) and the connection's default account, the one an action left on "Default
 * account" acts on. The one owner of both.
 *
 * The default is the platform's, read from list-accounts and never decided here (platform #1489, on production
 * since 2026-12-02): `default_account_id` names the account that is the default, or is null when the connection has
 * none. A named id the list does not hold can't be shown (it has no name), so it reads as none. An answer that
 * carries no `default_account_id` at all names no default either: the site holds no copy of the platform's rule to
 * fall back on. A sign-in, a take-over and a reconnect decide nothing: the next list read says.
 *
 * The record is stored under the `automator_drip_` prefix, so Disconnect deletes it with the rest of what the site
 * kept of the login. A record for another connection is replaced.
 *
 * Holds no network: the helpers read the lists and report each read here.
 *
 * @package Uncanny_Automator\Integrations\Drip
 *
 * @since 8.3.0
 */
final class Drip_Accounts {

	/** The record. Under the `automator_drip_` prefix: Disconnect deletes those options. */
	const OPTION = 'automator_drip_accounts';

	/**
	 * A list-accounts the platform connection answered, `$read` as {@see Drip_Api_Caller::read_accounts()} gives it.
	 * An answer that lists no account changes nothing, the default included: only a list that names an account may
	 * change what the triggers watch, because an empty one would leave out every account they name.
	 *
	 * @param string $connection_id The connection.
	 * @param array  $read          The accounts and the platform's `default` (an id, or null for none).
	 *
	 * @return bool Whether the accounts the triggers may watch changed.
	 */
	public function observe_list( $connection_id, array $read ) {
		$ids = self::ids( $read['accounts'] );
		if ( array() === $ids ) {
			return false;
		}

		$record = self::for_connection( $connection_id );
		$before = $record['ids'];

		$record['ids']     = $ids;
		$record['default'] = $this->named_default( $read['accounts'], $read['default'] ?? null );

		self::store( $record );

		return $before !== $record['ids'];
	}

	/**
	 * The connection's default account, or null when it has none or the site doesn't know it.
	 *
	 * @param string $connection_id The connection.
	 *
	 * @return array{id: string, name: string, url: string}|null
	 */
	public function default_account( $connection_id ) {
		$default = self::for_connection( $connection_id )['default'];

		return is_array( $default ) && '' !== $default['id'] ? $default : null;
	}

	/**
	 * The accounts the platform last listed for the connection, or null while the site holds no list for it.
	 *
	 * @param string $connection_id The connection.
	 *
	 * @return string[]|null
	 */
	public function reachable( $connection_id ) {
		$record = self::stored();

		return ( $record['connection'] ?? null ) === $connection_id ? $record['ids'] : null;
	}

	/**
	 * The record for `$connection_id`: the stored one, or a new one replacing a record of another connection.
	 *
	 * @param string $connection_id The connection.
	 *
	 * @return array{connection: string, ids: string[]|null, default: array|null}
	 */
	private static function for_connection( $connection_id ) {
		$record = self::stored();

		return $record['connection'] === $connection_id ? $record : array(
			'connection' => (string) $connection_id,
			'ids'        => null,
			'default'    => null,
		);
	}

	/**
	 * The default the platform named: the account the list holds, else none.
	 *
	 * @param array[]     $accounts The accounts.
	 * @param string|null $named    The id the platform named.
	 *
	 * @return array{id: string, name: string, url: string}
	 */
	private function named_default( array $accounts, $named ) {
		foreach ( $accounts as $account ) {
			if ( null !== $named && ( $account['id'] ?? null ) === $named ) {
				return self::account( $account ) ?? self::none();
			}
		}

		return self::none();
	}

	/**
	 * The stored record, in full shape.
	 *
	 * @return array{connection: string, ids: string[]|null, default: array|null}
	 */
	private static function stored() {
		$stored = automator_get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		return array(
			'connection' => is_string( $stored['connection'] ?? null ) ? $stored['connection'] : '',
			'ids'        => is_array( $stored['ids'] ?? null ) ? array_values( array_filter( $stored['ids'], 'is_string' ) ) : null,
			'default'    => is_array( $stored['default'] ?? null ) ? ( self::account( $stored['default'] ) ?? self::none() ) : null,
		);
	}

	/**
	 * Store the record.
	 *
	 * @param array $record The record.
	 *
	 * @return void
	 */
	private static function store( array $record ) {
		automator_update_option( self::OPTION, $record, false );
	}

	/**
	 * An account's display fields, or null for one without a valid id.
	 *
	 * @param mixed $account The account.
	 *
	 * @return array{id: string, name: string, url: string}|null
	 */
	private static function account( $account ) {
		$id = is_array( $account ) && is_scalar( $account['id'] ?? null ) ? (string) $account['id'] : '';
		if ( 1 !== preg_match( Drip_Adoption_Context::ACCOUNT_ID_PATTERN, $id ) ) {
			return null;
		}

		return array(
			'id'   => $id,
			'name' => is_string( $account['name'] ?? null ) ? sanitize_text_field( $account['name'] ) : '',
			'url'  => is_string( $account['url'] ?? null ) ? esc_url_raw( $account['url'] ) : '',
		);
	}

	/**
	 * The decision "no default account".
	 *
	 * @return array{id: string, name: string, url: string}
	 */
	private static function none() {
		return array(
			'id'   => '',
			'name' => '',
			'url'  => '',
		);
	}

	/**
	 * The ids of a list, sorted.
	 *
	 * @param array[] $accounts The accounts.
	 *
	 * @return string[]
	 */
	private static function ids( array $accounts ) {
		$ids = array_values( array_unique( array_filter( array_column( $accounts, 'id' ), 'is_string' ) ) );
		sort( $ids, SORT_STRING );

		return $ids;
	}
}
