<?php
/**
 * HubSpot Route
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\HubSpot;

use Throwable;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App_Integrations\App_Account_Adoption;
use Uncanny_Automator\App_Integrations\App_V3_Route;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;

/**
 * Which HubSpot connection the site holds, and where its calls go.
 *
 * HubSpot signs in on `/v2` and keeps the reference that sign-in left in the
 * option `automator_hubspot_api_credentials` as `{hubspot_id, vault_signature,
 * ...}`: the portal's id and the vault's signature, never a token, so the local
 * token is that reference. While the site holds it, its platform connection is
 * the take-over's alone ({@see HubSpot_Account_Adoption}); once the gate deleted it
 * ({@see HubSpot_Local_Token}), the connection is the site's default `hubspot`
 * row, the row the take-over or a platform sign-in left.
 *
 * Where the calls go is {@see App_V3_Route}'s rule, with HubSpot's off-switch
 * `automator_hubspot_v3_actions`.
 *
 * @since 8.3.0
 */
final class HubSpot_Route extends App_V3_Route {

	/** The option the `/v2` sign-in's reference is stored in. */
	const LOCAL_TOKEN_OPTION = 'automator_hubspot_api_credentials';

	/**
	 * @return string
	 */
	protected function platform_slug(): string {

		return 'hubspot';
	}

	/**
	 * @return string
	 */
	public function local_token_option(): string {

		return self::LOCAL_TOKEN_OPTION;
	}

	/**
	 * @return App_Account_Adoption
	 */
	protected function new_adoption(): App_Account_Adoption {

		return new HubSpot_Account_Adoption();
	}

	/**
	 * Whether a stored grant is the `/v2` sign-in's reference: the portal's id, as the sign-in has been connected
	 * since the vault migration stored it. A pre-vault site holds none until that migration runs, and the take-over
	 * needs the vault signature besides ({@see HubSpot_Adoption_Context::credentials()}).
	 *
	 * @param mixed $grant The option's value.
	 *
	 * @return bool
	 */
	protected function holds_token( $grant ): bool {

		return '' !== HubSpot_Adoption_Context::portal_id( $grant );
	}

	/**
	 * Whether the site has moved to the platform: the take-over confirmed a connection, or the platform holds a
	 * `/v3` HubSpot row for it, in any state. Such a site never calls `/v2`'s `disconnect`, which deletes the portal's
	 * shared row for every site of the portal. A store that can't be read says moved: the safe answer.
	 *
	 * @return bool
	 */
	public function has_moved(): bool {

		try {
			if ( '' !== ( new HubSpot_Account_Adoption() )->strict_confirmed_connection_id() ) {
				return true;
			}

			$registry = automator_connection_registry();
			if ( null === $registry ) {
				return true;
			}

			foreach ( $registry->list_for_integration( 'hubspot', false ) as $row ) {
				if ( Connection::PLATFORM_VERSION_V3 === $row->platform_version() ) {
					return true;
				}
			}
		} catch ( Throwable $error ) {
			return true;
		}

		return false;
	}
}
