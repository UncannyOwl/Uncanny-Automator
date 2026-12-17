<?php
/**
 * Slack event tokens
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

/**
 * Token groups of the Slack triggers, each token a field of the platform's
 * event (`app/Integrations/Slack/README.md`, "What a site receives"): the
 * message, which the message triggers and the file trigger carry; the
 * reaction; the new person; the person who joined a channel; and the new
 * channel. Who posted, reacted, joined or made a channel (name and email) is
 * filled only while the poster's name and email switch is on; the platform sends both empty
 * otherwise, and a bot's message names the bot. A time shows in the site's
 * date and time format and time zone. Yes-or-no fields read `yes` or `no`.
 *
 * @since 8.3.0
 *
 * @package Uncanny_Automator\Integrations\Slack
 */
class Slack_Event_Tokens {

	/**
	 * The message tokens.
	 *
	 * @return array
	 */
	public static function define_message_tokens() {
		return self::tokens(
			array(
				'CHANNEL_ID'   => array( esc_html_x( 'Channel ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'CHANNEL_NAME' => array( esc_html_x( 'Channel name', 'Slack', 'uncanny-automator' ), 'text' ),
				'CHANNEL_TYPE' => array( esc_html_x( 'Channel type', 'Slack', 'uncanny-automator' ), 'text' ),
				'SHARED'       => array( esc_html_x( 'Shared with another company', 'Slack', 'uncanny-automator' ), 'text' ),
				'TEXT'         => array( esc_html_x( 'Message text', 'Slack', 'uncanny-automator' ), 'text' ),
				'MESSAGE_TS'   => array( esc_html_x( 'Message timestamp', 'Slack', 'uncanny-automator' ), 'text' ),
				'THREAD_TS'    => array( esc_html_x( 'Thread timestamp', 'Slack', 'uncanny-automator' ), 'text' ),
				'IS_REPLY'     => array( esc_html_x( 'Is a thread reply', 'Slack', 'uncanny-automator' ), 'text' ),
				'SUBTYPE'      => array( esc_html_x( 'Message subtype', 'Slack', 'uncanny-automator' ), 'text' ),
				'FROM_BOT'     => array( esc_html_x( 'Posted by a bot', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_ID'      => array( esc_html_x( 'Poster ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_TEAM_ID' => array( esc_html_x( "Poster's workspace ID", 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_NAME'    => array( esc_html_x( 'Poster name', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_EMAIL'   => array( esc_html_x( 'Poster email', 'Slack', 'uncanny-automator' ), 'email' ),
				'BOT_ID'       => array( esc_html_x( 'Bot ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'FILE_NAMES'   => array( esc_html_x( 'File names', 'Slack', 'uncanny-automator' ), 'text' ),
				'FILE_IDS'     => array( esc_html_x( 'File IDs', 'Slack', 'uncanny-automator' ), 'text' ),
				'POSTED_AT'    => array( esc_html_x( 'Posted at', 'Slack', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * Every token of define_message_tokens(), with its value from `$event`: '' when the event does not carry it.
	 *
	 * @param mixed  $event   The event the fanout passed.
	 * @param string $channel The channel's name ({@see Slack_App_Helpers::channel_name()}).
	 *
	 * @return array
	 */
	public static function hydrate_message_tokens( $event, $channel = '' ) {
		$event = is_array( $event ) ? $event : array();
		$files = is_array( $event['files'] ?? null ) ? array_filter( $event['files'], 'is_array' ) : array();
		$type  = self::text( $event, 'channel_type' );

		return array(
			'CHANNEL_ID'   => self::text( $event, 'channel_id' ),
			'CHANNEL_NAME' => self::channel_name( $channel ),
			'CHANNEL_TYPE' => self::channel_type( $type ),
			'SHARED'       => self::yes_no( $event, 'shared' ),
			'TEXT'         => self::text( $event, 'text' ),
			'MESSAGE_TS'   => self::text( $event, 'ts' ),
			'THREAD_TS'    => self::text( $event, 'thread_ts' ),
			'IS_REPLY'     => self::yes_no( $event, 'is_reply' ),
			'SUBTYPE'      => self::text( $event, 'subtype' ),
			'FROM_BOT'     => self::yes_no( $event, 'from_bot' ),
			'USER_ID'      => self::text( $event, 'user_id' ),
			'USER_TEAM_ID' => self::text( $event, 'user_team_id' ),
			'USER_NAME'    => self::text( $event, 'user_name' ),
			'USER_EMAIL'   => self::text( $event, 'user_email' ),
			'BOT_ID'       => self::text( $event, 'bot_id' ),
			'FILE_NAMES'   => implode( ', ', array_filter( array_map( array( self::class, 'file_name' ), $files ), 'strlen' ) ),
			'FILE_IDS'     => implode( ', ', array_filter( array_map( array( self::class, 'file_id' ), $files ), 'strlen' ) ),
			'POSTED_AT'    => self::time_text( self::text( $event, 'occurred_at' ) ),
		);
	}

	/**
	 * The reaction tokens.
	 *
	 * @return array
	 */
	public static function define_reaction_tokens() {
		return self::tokens(
			array(
				'CHANNEL_ID'        => array( esc_html_x( 'Channel ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'CHANNEL_NAME'      => array( esc_html_x( 'Channel name', 'Slack', 'uncanny-automator' ), 'text' ),
				'SHARED'            => array( esc_html_x( 'Shared with another company', 'Slack', 'uncanny-automator' ), 'text' ),
				'REACTION'          => array( esc_html_x( 'Reaction', 'Slack', 'uncanny-automator' ), 'text' ),
				'MESSAGE_TS'        => array( esc_html_x( 'Message timestamp', 'Slack', 'uncanny-automator' ), 'text' ),
				'MESSAGE_AUTHOR_ID' => array( esc_html_x( "Message author's ID", 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_ID'           => array( esc_html_x( 'Reactor ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_NAME'         => array( esc_html_x( 'Reactor name', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_EMAIL'        => array( esc_html_x( 'Reactor email', 'Slack', 'uncanny-automator' ), 'email' ),
				'REACTED_AT'        => array( esc_html_x( 'Reacted at', 'Slack', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * Every token of define_reaction_tokens(), with its value from `$event`.
	 *
	 * @param mixed  $event   The event the fanout passed.
	 * @param string $channel The channel's name ({@see Slack_App_Helpers::channel_name()}).
	 *
	 * @return array
	 */
	public static function hydrate_reaction_tokens( $event, $channel = '' ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'CHANNEL_ID'        => self::text( $event, 'channel_id' ),
			'CHANNEL_NAME'      => self::channel_name( $channel ),
			'SHARED'            => self::yes_no( $event, 'shared' ),
			'REACTION'          => self::text( $event, 'reaction' ),
			'MESSAGE_TS'        => self::text( $event, 'item_ts' ),
			'MESSAGE_AUTHOR_ID' => self::text( $event, 'item_user_id' ),
			'USER_ID'           => self::text( $event, 'user_id' ),
			'USER_NAME'         => self::text( $event, 'user_name' ),
			'USER_EMAIL'        => self::text( $event, 'user_email' ),
			'REACTED_AT'        => self::time_text( self::text( $event, 'occurred_at' ) ),
		);
	}

	/**
	 * The new person's tokens.
	 *
	 * @return array
	 */
	public static function define_person_tokens() {
		return self::tokens(
			array(
				'WORKSPACE_ID' => array( esc_html_x( 'Workspace ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_ID'      => array( esc_html_x( 'Person ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_HANDLE'  => array( esc_html_x( 'Person username', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_NAME'    => array( esc_html_x( 'Person name', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_EMAIL'   => array( esc_html_x( 'Person email', 'Slack', 'uncanny-automator' ), 'email' ),
				'JOINED_AT'    => array( esc_html_x( 'Joined at', 'Slack', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * Every token of define_person_tokens(), with its value from `$event`.
	 *
	 * @param mixed $event The event the fanout passed.
	 *
	 * @return array
	 */
	public static function hydrate_person_tokens( $event ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'WORKSPACE_ID' => self::text( $event, 'workspace_id' ),
			'USER_ID'      => self::text( $event, 'user_id' ),
			'USER_HANDLE'  => self::text( $event, 'user_handle' ),
			'USER_NAME'    => self::text( $event, 'user_name' ),
			'USER_EMAIL'   => self::text( $event, 'user_email' ),
			'JOINED_AT'    => self::time_text( self::text( $event, 'occurred_at' ) ),
		);
	}

	/**
	 * The tokens of a person joining a channel.
	 *
	 * @return array
	 */
	public static function define_channel_join_tokens() {
		return self::tokens(
			array(
				'CHANNEL_ID'   => array( esc_html_x( 'Channel ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'CHANNEL_NAME' => array( esc_html_x( 'Channel name', 'Slack', 'uncanny-automator' ), 'text' ),
				'SHARED'       => array( esc_html_x( 'Shared with another company', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_ID'      => array( esc_html_x( 'Person ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_TEAM_ID' => array( esc_html_x( "Person's workspace ID", 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_NAME'    => array( esc_html_x( 'Person name', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_EMAIL'   => array( esc_html_x( 'Person email', 'Slack', 'uncanny-automator' ), 'email' ),
				'INVITER_ID'   => array( esc_html_x( 'Inviter ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'JOINED_AT'    => array( esc_html_x( 'Joined at', 'Slack', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * Every token of define_channel_join_tokens(), with its value from `$event`: '' when the event does not carry
	 * it. The inviter's ID is empty when the person joined by themselves.
	 *
	 * @param mixed  $event   The event the fanout passed.
	 * @param string $channel The channel's name ({@see Slack_App_Helpers::channel_name()}).
	 *
	 * @return array
	 */
	public static function hydrate_channel_join_tokens( $event, $channel = '' ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'CHANNEL_ID'   => self::text( $event, 'channel_id' ),
			'CHANNEL_NAME' => self::channel_name( $channel ),
			'SHARED'       => self::yes_no( $event, 'shared' ),
			'USER_ID'      => self::text( $event, 'user_id' ),
			'USER_TEAM_ID' => self::text( $event, 'user_team_id' ),
			'USER_NAME'    => self::text( $event, 'user_name' ),
			'USER_EMAIL'   => self::text( $event, 'user_email' ),
			'INVITER_ID'   => self::text( $event, 'inviter_id' ),
			'JOINED_AT'    => self::time_text( self::text( $event, 'occurred_at' ) ),
		);
	}

	/**
	 * The tokens of a new channel.
	 *
	 * @return array
	 */
	public static function define_channel_created_tokens() {
		return self::tokens(
			array(
				'WORKSPACE_ID' => array( esc_html_x( 'Workspace ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'CHANNEL_ID'   => array( esc_html_x( 'Channel ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'CHANNEL_NAME' => array( esc_html_x( 'Channel name', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_ID'      => array( esc_html_x( 'Creator ID', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_NAME'    => array( esc_html_x( 'Creator name', 'Slack', 'uncanny-automator' ), 'text' ),
				'USER_EMAIL'   => array( esc_html_x( 'Creator email', 'Slack', 'uncanny-automator' ), 'email' ),
				'CREATED_AT'   => array( esc_html_x( 'Created at', 'Slack', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * Every token of define_channel_created_tokens(), with its value from `$event`: '' when the event does not carry
	 * it. The channel's name reads `#name`, as the other triggers' channel names do.
	 *
	 * @param mixed $event The event the fanout passed.
	 *
	 * @return array
	 */
	public static function hydrate_channel_created_tokens( $event ) {
		$event = is_array( $event ) ? $event : array();
		$name  = trim( self::text( $event, 'channel_name' ) );

		return array(
			'WORKSPACE_ID' => self::text( $event, 'workspace_id' ),
			'CHANNEL_ID'   => self::text( $event, 'channel_id' ),
			'CHANNEL_NAME' => '' !== $name ? '#' . ltrim( $name, '#' ) : '',
			'USER_ID'      => self::text( $event, 'user_id' ),
			'USER_NAME'    => self::text( $event, 'user_name' ),
			'USER_EMAIL'   => self::text( $event, 'user_email' ),
			'CREATED_AT'   => self::time_text( self::text( $event, 'occurred_at' ) ),
		);
	}

	/**
	 * Tokens as the framework lists them.
	 *
	 * @param array $tokens Name and type, by token id.
	 *
	 * @return array
	 */
	private static function tokens( array $tokens ) {
		$defined = array();
		foreach ( $tokens as $id => $token ) {
			$defined[] = array(
				'tokenId'   => $id,
				'tokenName' => $token[0],
				'tokenType' => $token[1],
			);
		}

		return $defined;
	}

	/**
	 * A channel's name (`#general`), as the trigger's helpers gave it.
	 *
	 * @param mixed $channel The name.
	 *
	 * @return string
	 */
	private static function channel_name( $channel ) {
		return is_string( $channel ) ? trim( $channel ) : '';
	}

	/**
	 * A message's channel type, as the settings page names it.
	 *
	 * @param string $type `channel` or `group`.
	 *
	 * @return string
	 */
	private static function channel_type( $type ) {
		if ( 'channel' === $type ) {
			return 'public';
		}

		return 'group' === $type ? 'private' : '';
	}

	/**
	 * A time the platform wrote (RFC 3339, UTC) in the site's date and time format and time zone.
	 *
	 * @param string $value The time.
	 *
	 * @return string
	 */
	private static function time_text( $value ) {
		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );

		return false === $timestamp ? $value : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * A yes-or-no field as `yes` or `no`.
	 *
	 * @param array  $event The event.
	 * @param string $key   The field.
	 *
	 * @return string
	 */
	private static function yes_no( array $event, $key ) {
		return true === ( $event[ $key ] ?? false ) ? 'yes' : 'no';
	}

	/**
	 * One file's name.
	 *
	 * @param array $file A file of the message.
	 *
	 * @return string
	 */
	private static function file_name( array $file ) {
		return self::text( $file, 'name' );
	}

	/**
	 * One file's id.
	 *
	 * @param array $file A file of the message.
	 *
	 * @return string
	 */
	private static function file_id( array $file ) {
		return self::text( $file, 'id' );
	}

	/**
	 * A text field, '' when absent.
	 *
	 * @param array  $event The event.
	 * @param string $key   The field.
	 *
	 * @return string
	 */
	private static function text( array $event, $key ) {
		return is_string( $event[ $key ] ?? null ) ? $event[ $key ] : '';
	}
}
