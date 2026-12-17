<?php
/**
 * Slack Local Token
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App_Integrations\App_Live_Actions;
use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;
use RuntimeException;

/**
 * The `/v2` Slack bot token (the option `_uncannyowl_slack_settings`), as the
 * shared gate that deletes it once Slack is proven on `/v3` sees it
 * ({@see \Uncanny_Automator\App_Integrations\App_Local_Token_Retirement};
 * the platform's `README-v3.md`, "Moving a `/v2` integration onto the
 * platform", step 6).
 *
 * The first resource is the workspace, always: the `/v2` token's team id
 * (Slack's own answer at its sign-in) and the platform connection's
 * `external_user_id` (the workspace's `T…` id, from the connection list). A
 * sign-in to another workspace answers another id, so its token is kept; an
 * id either side doesn't know is a failed read, never proof. The deletion
 * checks the two ids again, so a sign-in that changed the connection after
 * the proof keeps the token.
 *
 * The second is the bot's channel list, the channels Slack's actions offer:
 * while a live recipe uses a Slack action or trigger, the gate reads it on
 * both paths (`get_users_conversations`, `get-users-conversations`: free, the
 * same handler on the platform) and compares each channel's id and name, in
 * Slack's order. Nothing is written. On core's App_V3_Route_Local_Token.
 *
 * @property Slack_App_Helpers $helpers
 *
 * @since 8.3.0
 */
final class Slack_Local_Token extends App_V3_Route_Local_Token {

	/** The actions. */
	private const ACTION_CODES = array( 'SLACKSENDMESSAGE', 'SLACKSENDDIRECTMESSAGE', 'SLACKCREATECHANNEL', 'SLACKADDUSERTOCHANNEL' );

	/** The triggers. */
	private const TRIGGER_CODES = array( 'SLACK_MESSAGE_POSTED', 'SLACK_MESSAGE_MENTION_KEYWORD', 'SLACK_REACTION_ADDED', 'SLACK_PERSON_JOINED', 'SLACK_CHANNEL_JOINED', 'SLACK_FILE_SHARED', 'SLACK_CHANNEL_CREATED' );

	/** A resource: the bot's channels. */
	private const CHANNELS = 'channels';

	/** A resource: the workspace each sign-in is for. */
	private const WORKSPACE = 'workspace';

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * @return array<string, string> The workspace, always; the bot's channels too while a live recipe uses Slack.
	 */
	public function live_resources(): array {

		$resources = array( self::WORKSPACE => esc_html_x( 'Workspace', 'Slack', 'uncanny-automator' ) );

		if ( array() === App_Live_Actions::of( self::ACTION_CODES ) && ! $this->a_live_trigger() ) {
			return $resources;
		}

		return $resources + array( self::CHANNELS => esc_html_x( 'Channels', 'Slack', 'uncanny-automator' ) );
	}

	/**
	 * @param string $resource_id The workspace, or the bot's channels.
	 * @param bool   $v3          Whether the read goes to `/v3/slack`.
	 *
	 * @return array{workspace: string}|array{channels: array<int, array{0: string, 1: string}>}
	 * @throws RuntimeException When there is no caller to read with, the resource is neither, or a workspace id is unknown.
	 * @throws \Exception       When the path cannot read the list.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		if ( self::WORKSPACE === $resource_id ) {
			$workspace = $v3 ? $this->connection_workspace() : $this->token_workspace();
			if ( '' === $workspace ) {
				throw new RuntimeException( 'The Slack workspace is not known.' );
			}

			return array( self::WORKSPACE => $workspace );
		}

		$caller = $this->caller();

		if ( self::CHANNELS !== $resource_id ) {
			throw new RuntimeException( 'Slack reads only its workspace and its channel list.' );
		}

		return $caller->on_route(
			$v3,
			function ( Slack_Api_Caller $api ): array {
				$response = $api->slack_request(
					array(
						'action' => 'get_users_conversations',
						'types'  => 'public_channel,private_channel',
					)
				);

				return array( self::CHANNELS => $this->channels( $response ) );
			}
		);
	}

	/**
	 * The token goes only while both sign-ins are known to be one workspace,
	 * and only the token that proof read: the database's stored value, never
	 * a cached one, deleted only while it is still stored. A `/v2` sign-in
	 * that saved another workspace's token since is kept.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function delete_local_token(): void {

		$stored = automator_options()->get_stored_value( Slack_Route::LOCAL_TOKEN_OPTION );
		if ( null === $stored ) {
			return;
		}

		$token     = \Uncanny_Automator\Automator_Option_Formatter::format_value( $stored, '', null, Slack_Route::LOCAL_TOKEN_OPTION );
		$workspace = $this->token_workspace( $token );
		if ( '' === $workspace || $workspace !== $this->connection_workspace() ) {
			return;
		}

		automator_options()->delete_option_if_unchanged( Slack_Route::LOCAL_TOKEN_OPTION, $stored );
	}

	/**
	 * The workspace a `/v2` token is for: Slack's `team.id`, as its sign-in stored it.
	 *
	 * @param mixed $token The token; the site's, when not given.
	 *
	 * @return string '' when the site holds no token, or the token names none.
	 */
	private function token_workspace( $token = null ): string {

		$token = null === $token ? automator_get_option( Slack_Route::LOCAL_TOKEN_OPTION, '' ) : $token;
		$token = is_object( $token ) ? json_decode( (string) wp_json_encode( $token ), true ) : $token;
		$id    = is_array( $token ) && is_array( $token['team'] ?? null ) && is_string( $token['team']['id'] ?? null ) ? $token['team']['id'] : '';

		return 1 === preg_match( '/\A[TE][A-Z0-9]{2,31}\z/', $id ) ? $id : '';
	}

	/**
	 * The workspace the platform connection is for, its `external_user_id`.
	 *
	 * @return string '' while connection sync has not brought it.
	 */
	private function connection_workspace(): string {

		return (string) $this->helpers->workspace_id();
	}

	/**
	 * Whether a live recipe holds a Slack trigger.
	 *
	 * @return bool
	 */
	private function a_live_trigger(): bool {

		foreach ( self::TRIGGER_CODES as $code ) {
			if ( array() !== (array) Automator()->get->recipes_from_trigger_code( $code ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Each channel as its id and name, in the order Slack lists them.
	 *
	 * @param mixed $response The answer.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function channels( $response ): array {

		$channels = array();
		foreach ( (array) ( $response['data']['channels'] ?? array() ) as $channel ) {
			$channel    = is_array( $channel ) ? $channel : array();
			$channels[] = array( (string) ( $channel['id'] ?? '' ), (string) ( $channel['name'] ?? '' ) );
		}

		return $channels;
	}
}
