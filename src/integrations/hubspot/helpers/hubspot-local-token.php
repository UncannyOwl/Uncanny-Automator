<?php
/**
 * HubSpot Local Token
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;
use RuntimeException;

/**
 * The `/v2` HubSpot sign-in's reference (the option `automator_hubspot_api_credentials`:
 * the portal's id and the vault signature), as the shared gate that deletes it once
 * HubSpot is proven on `/v3` sees it
 * ({@see \Uncanny_Automator\App_Integrations\App_Local_Token_Retirement}).
 *
 * The one resource is the account, always: the portal each path is for (the
 * reference's `hubspot_id`, and the platform connection's `external_user_id`) with
 * HubSpot's word on who is connected and the portal's domain (`access_token_info`,
 * `get-account-info`: free, and the same introspection on the platform). A sign-in
 * to another portal answers another id, so its reference is kept; an id either
 * side doesn't know is a failed read, never proof. Nothing is written. On core's
 * App_V3_Route_Local_Token.
 *
 * Deleting the reference touches nothing else: never `/v2`'s `disconnect`, which
 * deletes the portal's shared row for every site of the portal.
 *
 * @property HubSpot_App_Helpers $helpers
 *
 * @since 8.3.0
 */
final class HubSpot_Local_Token extends App_V3_Route_Local_Token {

	/** The actions, current and deprecated. */
	const ACTION_CODES = array(
		'HUBSPOT_CREATE_CONTACT',
		'HUBSPOT_ADD_USER',
		'HUBSPOTADDUSERTOLIST',
		'HUBSPOTADDCONTACTTOLIST',
		'HUBSPOTREMOVECONTACTFROMLIST',
		'HUBSPOTREMOVEUSERFROMLIST',
		'HUBSPOTCREATECONTACT',
		'HUBSPOTADDUSER',
	);

	/** The one resource: the account. */
	private const ACCOUNT = 'account';

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * The account, always, live recipe or not: it is the proof that both paths are one portal.
	 *
	 * @return array<string, string> The resource, named as the settings page names it.
	 */
	public function live_resources(): array {

		return array( self::ACCOUNT => esc_html_x( 'HubSpot account', 'HubSpot', 'uncanny-automator' ) );
	}

	/**
	 * One read of the account on the route: the portal that path is for, and HubSpot's word on it.
	 *
	 * @param string $resource_id The account.
	 * @param bool   $v3          Whether the read goes to `/v3/hubspot`.
	 *
	 * @return array{portal: string, user: string, hub_domain: string}
	 * @throws RuntimeException When there is no caller to read with, the resource is not the account, or a portal id is unknown.
	 * @throws \Exception       When the path cannot read the account.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		$caller = $this->caller();

		if ( self::ACCOUNT !== $resource_id ) {
			throw new RuntimeException( 'HubSpot reads only its account.' );
		}

		$portal = $v3
			? $this->helpers->portal_of_connection()
			: HubSpot_Adoption_Context::portal_id( automator_get_option( HubSpot_Route::LOCAL_TOKEN_OPTION, array() ) );

		if ( '' === $portal ) {
			throw new RuntimeException( 'The HubSpot portal is not known.' );
		}

		$info = $caller->on_route(
			$v3,
			static function ( HubSpot_Api_Caller $api ): array {
				return $api->read_account_info();
			}
		);

		return array(
			'portal'     => $portal,
			'user'       => is_string( $info['user'] ?? null ) ? $info['user'] : '',
			'hub_domain' => is_string( $info['hub_domain'] ?? null ) ? $info['hub_domain'] : '',
		);
	}
}
