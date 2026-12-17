<?php
/**
 * Drip Local Token
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;
use RuntimeException;

/**
 * The `/v2` Drip sign-in (the option `automator_drip_credentials`), as the
 * shared gate that deletes it once `/v3` is proven sees it
 * ({@see \Uncanny_Automator\App_Integrations\App_Local_Token_Retirement}).
 *
 * The one resource is the Drip accounts the login reaches, the list every
 * "Drip account" field offers, with the default account "Default account"
 * acts on. The gate reads it on both paths whether or not a recipe is live
 * (`account_info`, `list-accounts`: free, and the same Drip call on the
 * platform) and compares each account's id and name, in Drip's order, and
 * the default each read leaves. Both paths use the same Drip key, so the
 * lists match on a sound platform; the default is what can differ. Nothing
 * is written. On core's App_V3_Route_Local_Token.
 *
 * @property Drip_App_Helpers $helpers
 *
 * @since 8.3.0
 */
final class Drip_Local_Token extends App_V3_Route_Local_Token {

	/** The actions. */
	const ACTION_CODES = array(
		'CREATE_SUBSCRIBER',
		'ADD_TAG',
		'REMOVE_TAG',
		'UNSUBSCRIBE_ALL',
		'DELETE_SUBSCRIBER',
		'SUBSCRIBE_TO_CAMPAIGN',
		'REMOVE_FROM_CAMPAIGN',
		'DRIP_RECORD_EVENT',
		'DRIP_RECORD_ORDER',
		'DRIP_START_WORKFLOW',
		'DRIP_REMOVE_FROM_WORKFLOW',
	);

	/** The triggers. */

	/** The one resource: the accounts the login reaches. */
	private const ACCOUNTS = 'accounts';

	/** The answer's part naming the default account an action left on "Default account" acts on. */
	private const DEFAULT_ACCOUNT = 'default_account';

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * The account list with its default account, always, live recipe or not: every saved action left on "Default
	 * account", a draft published later included, acts on the default once the `/v2` sign-in is gone. Both routes
	 * use the same Drip key, so the lists match whenever the platform is sound; the default is what can differ.
	 *
	 * @return array<string, string> The resource, named as the settings page names it.
	 */
	public function live_resources(): array {

		return array( self::ACCOUNTS => esc_html_x( 'Drip accounts', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * One network read of the account list on the route, and the default account that read leaves: on `/v2` the
	 * sign-in's account, on `/v3` the connection's default after this very list (it reports to Drip_Accounts, so a
	 * default the list no longer holds is none in this answer). The list and the default come from the same timed
	 * read on both routes.
	 *
	 * @param string $resource_id The account list.
	 * @param bool   $v3          Whether the read goes to `/v3/drip`.
	 *
	 * @return array{accounts: array<int, array{0: string, 1: string}>, default_account: string}
	 * @throws RuntimeException When there is no caller to read with, or the resource is not the account list.
	 * @throws \Exception       When the path cannot read the list.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		$caller = $this->caller();

		if ( self::ACCOUNTS !== $resource_id ) {
			throw new RuntimeException( 'Drip reads only its account list.' );
		}

		return $caller->on_route(
			$v3,
			function ( Drip_Api_Caller $api ): array {
				$read     = $api->read_accounts();
				$accounts = array();
				foreach ( $read['accounts'] as $account ) {
					$accounts[] = array( (string) $account['id'], (string) $account['name'] );
				}

				return array(
					self::ACCOUNTS        => $accounts,
					self::DEFAULT_ACCOUNT => $api->default_account_id( $read ),
				);
			}
		);
	}
}
