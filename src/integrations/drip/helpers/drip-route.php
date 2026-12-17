<?php
/**
 * Drip Route
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App_Integrations\App_Account_Adoption;
use Uncanny_Automator\App_Integrations\App_V3_Route;

/**
 * Which Drip connection the site holds, and where its calls go.
 *
 * Drip signs in on `/v2` and keeps that sign-in in the option
 * `automator_drip_credentials` as `{token: {access_token, …}, account: {…}}`:
 * the token nests under `token`, so the local token is `token.access_token`
 * (the platform's plan for Drip's plugin half). While the site holds it, its
 * platform connection is the take-over's alone ({@see Drip_Account_Adoption});
 * once the gate deleted it ({@see Drip_Local_Token}), the connection is the
 * site's default `drip` row, the row the take-over or a platform sign-in left.
 *
 * Where the calls go is {@see App_V3_Route}'s rule, with Drip's off-switch
 * `automator_drip_v3_actions`.
 *
 * @since 8.3.0
 */
final class Drip_Route extends App_V3_Route {

	/** The option the `/v2` sign-in is stored in. */
	const LOCAL_TOKEN_OPTION = 'automator_drip_credentials';

	/**
	 * @return string
	 */
	protected function platform_slug(): string {

		return 'drip';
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

		return new Drip_Account_Adoption();
	}

	/**
	 * Whether a stored grant is the `/v2` sign-in: the token under `token`.
	 *
	 * @param mixed $grant The option's value.
	 *
	 * @return bool
	 */
	protected function holds_token( $grant ): bool {

		return '' !== Drip_Adoption_Context::access_token( $grant );
	}
}
