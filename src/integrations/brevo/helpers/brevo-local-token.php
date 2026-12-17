<?php
/**
 * Brevo Local Token
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;
use RuntimeException;

/**
 * The `/v2` Brevo key (the option `automator_brevo_api_key`), as the shared
 * gate that deletes it once `/v3` is proven sees it
 * ({@see \Uncanny_Automator\App_Integrations\App_Local_Token_Retirement}).
 *
 * The one resource is the account the key reaches: its company and its email.
 * The gate reads it on both paths whether or not a recipe is live
 * (`get_account` and `get-account`: free, and the same Brevo call on the
 * platform) and compares the two answers. Brevo allows about 100 calls an
 * hour to an account, so one cheap read is the whole proof. Nothing is written.
 *
 * @property Brevo_App_Helpers $helpers
 *
 * @since 8.3.0
 */
final class Brevo_Local_Token extends App_V3_Route_Local_Token {

	/** The actions. */
	const ACTION_CODES = array(
		'BREVO_CREATE_OR_UPDATE_CONTACT_CODE',
		'BREVO_DELETE_CONTACT_CODE',
		'BREVO_ADD_CONTACT_TO_LIST_CODE',
		'REMOVE_CONTACT_FROM_LIST_CODE',
		'BREVO_ADD_UPDATE_CONTACT_CODE',
	);

	/** The one resource: the account the key reaches. */
	private const ACCOUNT = 'account';

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * The account, always, live recipe or not: a dead key shows on every action a draft published later holds.
	 *
	 * @return array<string, string> The resource, named as the settings page names it.
	 */
	public function live_resources(): array {

		return array( self::ACCOUNT => esc_html_x( 'Brevo account', 'Brevo', 'uncanny-automator' ) );
	}

	/**
	 * One network read of the account on the route.
	 *
	 * @param string $resource_id The account.
	 * @param bool   $v3          Whether the read goes to `/v3/brevo`.
	 *
	 * @return array{company: string, email: string}
	 * @throws RuntimeException When there is no caller to read with, or the resource is not the account.
	 * @throws \Exception       When the path cannot read the account.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		$caller = $this->caller();

		if ( self::ACCOUNT !== $resource_id ) {
			throw new RuntimeException( 'Brevo reads only its account.' );
		}

		return $caller->on_route(
			$v3,
			static function ( Brevo_Api_Caller $api ): array {
				return $api->read_account();
			}
		);
	}
}
