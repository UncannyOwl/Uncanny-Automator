<?php
/**
 * Slack Route
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App_Integrations\App_V3_Route;

/**
 * Which Slack connection the site holds, and where its calls go.
 *
 * Slack's triggers need permissions its `/v2` sign-in never asked for, so
 * there is no take-over: the owner signs in again through the platform's own
 * Slack sign-in, which stores the site's default `slack` row. While the site
 * still holds its `/v2` bot token (the option `_uncannyowl_slack_settings`,
 * Slack's whole `oauth.v2.access` answer as an object), its calls stay on
 * `/v2` until that row exists; once it does, they go to `/v3` on it. Once
 * the gate deleted the token ({@see Slack_Local_Token}), the row is all the
 * site holds.
 *
 * Where the calls go is {@see App_V3_Route}'s rule, with Slack's off-switch
 * `automator_slack_v3_actions`.
 *
 * @since 8.3.0
 */
final class Slack_Route extends App_V3_Route {

	/** The option the `/v2` bot token is stored in. */
	const LOCAL_TOKEN_OPTION = '_uncannyowl_slack_settings';

	/**
	 * @return string
	 */
	protected function platform_slug(): string {

		return 'slack';
	}

	/**
	 * @return string
	 */
	public function local_token_option(): string {

		return self::LOCAL_TOKEN_OPTION;
	}

	/**
	 * Whether a stored grant is the `/v2` bot token: Slack's answer is kept as an
	 * object (an array on a site that stored it before), with its `access_token`.
	 *
	 * @param mixed $token The option's value.
	 *
	 * @return bool
	 */
	protected function holds_token( $token ): bool {

		if ( is_object( $token ) ) {
			return ! empty( $token->access_token );
		}

		return is_array( $token ) && ! empty( $token['access_token'] );
	}
}
