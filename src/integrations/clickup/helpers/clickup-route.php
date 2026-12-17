<?php
/**
 * ClickUp Route
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App_Integrations\App_Account_Adoption;
use Uncanny_Automator\App_Integrations\App_V3_Route;

/**
 * Which ClickUp connection the site holds, and where its calls go.
 *
 * ClickUp signs in on `/v2` and the site keeps the token that sign-in returns,
 * with the ClickUp user it belongs to, in the option `automator_clickup_client`
 * (`access_token`, `id`, `username`, `email`, ...). While the site holds the
 * token, its platform connection is the take-over's alone
 * ({@see ClickUp_Account_Adoption}); once the gate deleted it
 * ({@see ClickUp_Local_Token}), the connection is the site's default `clickup`
 * row, the row the take-over left.
 *
 * Where the calls go is {@see App_V3_Route}'s rule, with ClickUp's off-switch
 * `automator_clickup_v3_actions`.
 *
 * @since 8.3.0
 */
final class ClickUp_Route extends App_V3_Route {

	/** The option the `/v2` sign-in's token and user are stored in. */
	const LOCAL_TOKEN_OPTION = 'automator_clickup_client';

	/**
	 * @return string
	 */
	protected function platform_slug(): string {

		return 'clickup';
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

		return new ClickUp_Account_Adoption();
	}

	/**
	 * Whether a stored grant is the `/v2` sign-in: a non-blank access token, as the site has read it connected since
	 * the sign-in was built. ClickUp's tokens have no refresh token. A token the platform would refuse is still the
	 * site's sign-in: it is never taken over ({@see ClickUp_Adoption_Context::credentials()}), so its calls stay on
	 * `/v2`.
	 *
	 * @param mixed $grant The option's value.
	 *
	 * @return bool
	 */
	protected function holds_token( $grant ): bool {

		return is_array( $grant ) && is_string( $grant['access_token'] ?? null ) && '' !== trim( $grant['access_token'] );
	}
}
