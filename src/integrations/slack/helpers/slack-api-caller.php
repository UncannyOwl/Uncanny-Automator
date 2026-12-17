<?php

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;
use Exception;

/**
 * Class Slack_Api_Caller
 *
 * Each call goes where Slack_Route says (core's App_V3_Route_Caller):
 * `/v3/slack/<route>` on the site's platform connection once its owner signed
 * in there, or `/v2/slack` with the site's own bot token until then, or while
 * the off-switch `automator_slack_v3_actions` sends it back. Each `/v2` action
 * is its `/v3` route (`post_message` is `post-message`), and the body is the
 * same less `action`, `token` and `client`: the platform holds the bot token.
 * Slack's answer is whole under `data` on both, so the actions read one
 * shape. On `/v3` the shared caller tells every refusal (a Slack `ok: false`
 * is the platform's typed failure); Slack's own error check is `/v2` only.
 *
 * @package Uncanny_Automator
 *
 * @property Slack_App_Helpers $helpers
 */
class Slack_Api_Caller extends App_V3_Route_Caller {

	/** Where the calls go with the site's `/v2` bot token. */
	const V2_ENDPOINT = 'v2/slack';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/slack';

	/** What a `/v3` body never carries: the platform holds the bot token. */
	const V2_ONLY_KEYS = array( 'token', 'client' );

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function v2_endpoint(): string {
		return self::V2_ENDPOINT;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function v3_endpoint(): string {
		return self::V3_ENDPOINT;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function helpers_class(): string {
		return Slack_App_Helpers::class;
	}

	/**
	 * The body as the `/v3` route takes it: the `/v2` body less the bot token
	 * and the stored OAuth answer. The action stays: the request builder makes
	 * it the route.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $body The body, or the single action string.
	 *
	 * @return array
	 */
	protected function v3_body( $body ) {
		$body = is_array( $body ) ? $body : array( 'action' => (string) $body );

		return array_diff_key( $body, array_flip( self::V2_ONLY_KEYS ) );
	}

	/**
	 * Send a message to a Slack channel or user.
	 *
	 * @param array $message The message to send.
	 * @param array $action_data Optional action data for logging.
	 *
	 * @return array The API response.
	 */
	public function chat_post_message( $message, $action_data = null ) {
		$body = array(
			'action'  => 'post_message',
			'message' => $this->maybe_customize_bot( $message ),
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public hook name, kept for compatibility.
		$body = apply_filters( 'uap_slack_chat_post_message', $body );

		return $this->slack_request( $body, $action_data );
	}

	/**
	 * Customize bot name and icon if set in settings.
	 *
	 * @param array $message The message to customize.
	 *
	 * @return array The customized message.
	 */
	private function maybe_customize_bot( $message ) {
		$bot_name = $this->helpers->get_bot_name();
		if ( empty( $message['username'] ) && ! empty( $bot_name ) ) {
			$message['username'] = $bot_name;
		}

		$bot_icon = $this->helpers->get_bot_icon();
		if ( empty( $message['icon_url'] ) && ! empty( $bot_icon ) ) {
			$message['icon_url'] = $bot_icon;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public hook name, kept for compatibility.
		return apply_filters( 'uap_slack_maybe_customize_bot', $message );
	}

	/**
	 * Create a new Slack channel.
	 *
	 * @param string $channel_name The name of the channel to create.
	 * @param array $action_data Optional action data for logging.
	 *
	 * @return array The API response.
	 */
	public function conversations_create( $channel_name, $action_data = null ) {
		$body = array(
			'action' => 'create_conversation',
			'name'   => substr( sanitize_title( $channel_name ), 0, 79 ),
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public hook name, kept for compatibility.
		$body = apply_filters( 'uap_slack_conversations_create', $body );

		return $this->slack_request( $body, $action_data );
	}

	/**
	 * The channels the bot is in, public and private, each Slack's own object
	 * (`id`, `name`, `is_private`), read on the actions' route: the channels an
	 * action can post to or add people to.
	 *
	 * @since 8.3.0
	 *
	 * @return array[]
	 * @throws Exception When Slack can't be read.
	 */
	public function get_bot_channels() {
		$response = $this->slack_request(
			array(
				'action' => 'get_users_conversations',
				'types'  => 'public_channel,private_channel',
			)
		);

		return array_values( array_filter( (array) ( $response['data']['channels'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Join a Slack channel: the bot joins it on the workspace the triggers
	 * watch, the platform connection while the site holds one
	 * ({@see self::trigger_request()}).
	 *
	 * @param string $channel_id The channel ID to join.
	 * @param array $action_data Optional action data for logging.
	 *
	 * @return array The API response.
	 */
	public function conversations_join( $channel_id, $action_data = null ) {
		$body = array(
			'action'  => 'join_conversation',
			'channel' => $channel_id,
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public hook name, kept for compatibility.
		$body = apply_filters( 'uap_slack_conversations_join', $body );

		return $this->trigger_request( $body, $action_data );
	}

	/**
	 * Invite a user to a Slack channel.
	 *
	 * @param string $channel_id The channel ID to invite the user to.
	 * @param string $user_id The user ID to invite.
	 * @param array $action_data Optional action data for logging.
	 *
	 * @return array The API response.
	 */
	public function conversations_invite( $channel_id, $user_id, $action_data = null ) {
		$body = array(
			'action'  => 'invite_conversation',
			'channel' => $channel_id,
			'users'   => $user_id,
		);

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public hook name, kept for compatibility.
		$body = apply_filters( 'uap_slack_conversations_invite', $body );

		return $this->slack_request( $body, $action_data );
	}

	/**
	 * Every person in the workspace, each Slack's own object (`id`, `name`),
	 * read on the actions' route: the people an action can message or add to
	 * a channel.
	 *
	 * @since 8.3.0
	 *
	 * @return array[]
	 * @throws Exception When Slack can't be read.
	 */
	public function get_users() {
		$response = $this->slack_request( 'get_users' );

		return array_values( array_filter( (array) ( $response['data']['members'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Send one Slack call where the route says. On `/v2` the body carries the
	 * bot token and the whole stored OAuth answer, as the released plugin
	 * sends it; on `/v3` it carries the site's connection instead, and nothing
	 * of the token.
	 *
	 * @param array|string $body The request body or action string
	 * @param array|null $action_data Action data for logging/retriggering
	 *
	 * @return array The API response
	 * @throws Exception When the call fails.
	 */
	public function slack_request( $body, $action_data = null ) {

		// If the body is a string, convert it to an array with the action key.
		if ( is_string( $body ) ) {
			$body = array( 'action' => $body );
		}

		if ( $this->on_v3() ) {
			return $this->request_on( true, $body, $action_data );
		}

		// Set our credentials in a legacy manner.
		$args = array(
			'exclude_credentials' => true,
		);

		$credentials    = $this->helpers->get_credentials();
		$body['token']  = $credentials->access_token;
		$body['client'] = $credentials;

		return $this->request_on( false, $body, $action_data, $args );
	}

	/**
	 * A call for the triggers: on the platform connection while the site
	 * holds one, whatever the actions' rule says (the off-switch
	 * `automator_slack_v3_actions` sends only the actions back to `/v2`). The
	 * triggers' subscriptions are on that connection, so the channels they
	 * watch, the people they mention and the channels the bot joins are its
	 * workspace's, never the `/v2` token's. With no connection, the `/v2` sign-in.
	 *
	 * @since 8.3.0
	 *
	 * @param array|string $body        The body, or the single action string.
	 * @param mixed        $action_data Optional action data for logging.
	 *
	 * @return array The API response.
	 * @throws Exception When the call fails.
	 */
	public function trigger_request( $body, $action_data = null ) {
		if ( null === $this->helpers->route()->connection() ) {
			return $this->slack_request( $body, $action_data );
		}

		return $this->request_on( true, is_string( $body ) ? array( 'action' => $body ) : $body, $action_data );
	}

	/**
	 * Every channel a trigger can watch: every public channel of the
	 * workspace and the private ones the bot is in, each Slack's own object
	 * (`id`, `name`, `is_private`, `is_member`, `is_ext_shared`,
	 * `is_archived`). Free on both routes; on the platform connection while
	 * the site holds one ({@see self::trigger_request()}).
	 *
	 * @since 8.3.0
	 *
	 * @return array[]
	 * @throws Exception When Slack can't be read.
	 */
	public function get_trigger_channels() {
		$response = $this->trigger_request(
			array(
				'action' => 'get_joinable_conversations',
				'types'  => 'public_channel,private_channel',
			)
		);

		return array_values( array_filter( (array) ( $response['data']['channels'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Every person in the workspace, as Slack lists them (`id`, `name`,
	 * `real_name`, `is_bot`, `deleted`). Free on both routes; on the platform
	 * connection while the site holds one ({@see self::trigger_request()}).
	 *
	 * @since 8.3.0
	 *
	 * @return array[]
	 * @throws Exception When Slack can't be read.
	 */
	public function get_members() {
		$response = $this->trigger_request( 'get_users' );

		return array_values( array_filter( (array) ( $response['data']['members'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Refresh Slack's bespoke credential keys on a log resend.
	 *
	 * Slack bakes the bare token plus the whole credentials object straight into
	 * the body (bypassing the base credential_request_key injection), so the
	 * default refresh would miss them. Re-resolve the current credentials and
	 * overwrite both keys so a resent request uses the connection that exists now.
	 *
	 * @param array $body The stored request body being replayed.
	 *
	 * @return array
	 */
	protected function replace_resend_credentials( $body ) {

		$credentials = $this->helpers->get_credentials();

		if ( array_key_exists( 'token', $body ) && isset( $credentials->access_token ) ) {
			$body['token'] = $credentials->access_token;
		}

		if ( array_key_exists( 'client', $body ) ) {
			$body['client'] = $credentials;
		}

		return parent::replace_resend_credentials( $body );
	}

	/**
	 * Slack's own check of a `/v2` answer: Slack's `ok: false` is an error.
	 *
	 * @param mixed $response The response.
	 * @param array $args     The arguments.
	 *
	 * @return void
	 * @throws Exception When the answer is not a success.
	 */
	protected function check_for_v2_errors( $response, $args = array() ) {

		// The API class makes sure the [data] is always there.
		$data = $response['data'] ?? array();

		if ( ! empty( $data['ok'] ) && true === $data['ok'] ) {
			return;
		}

		$error = esc_html_x( 'Unknown Slack API error occurred.', 'Slack', 'uncanny-automator' );

		if ( ! empty( $data['error'] ) ) {
			$error = esc_html_x( 'Slack API returned an error:', 'Slack', 'uncanny-automator' ) . $data['error'];
		} elseif ( ! empty( $response['error'] ) && is_string( $response['error'] ) ) {
			// Platform exception path: Api_Server::maybe_throw_exception already
			// threw error.description, re-passed here as a string. Surface it
			// instead of the generic fallback.
			$error = $response['error'];
		}

		throw new Exception( esc_html( $error ), absint( $response['statusCode'] ) );
	}
}
