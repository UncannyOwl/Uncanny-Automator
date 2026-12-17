<?php
/**
 * AWeber Route
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\App_Integrations\App_V3_Route;

/**
 * Which AWeber connection the site holds, and where its calls go.
 *
 * AWeber has no take-over: it posts webhooks only for a grant made after
 * webhooks were switched on for our app, so a site moves by signing in again
 * on the platform, which stores its default `aweber` row (Automator-Platform
 * `app/Integrations/AWeber/README.md`, "The account on the platform"). While
 * the site still holds its `/v2` tokens (`automator_aweber_credentials`), its
 * calls stay on `/v2` until that row exists; once it does, they go to `/v3` on
 * it. Once the gate deleted the tokens ({@see Aweber_Local_Token}), the row is
 * all the site holds.
 *
 * Where the calls go is {@see App_V3_Route}'s rule, with AWeber's off-switch
 * `automator_aweber_v3_actions`.
 *
 * @since 8.3.0
 */
final class Aweber_Route extends App_V3_Route {

	/** The option the `/v2` tokens are stored in. */
	const LOCAL_TOKEN_OPTION = 'automator_aweber_credentials';

	/**
	 * @return string
	 */
	protected function platform_slug(): string {

		return 'aweber';
	}

	/**
	 * @return string
	 */
	public function local_token_option(): string {

		return self::LOCAL_TOKEN_OPTION;
	}
}
