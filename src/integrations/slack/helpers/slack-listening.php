<?php
/**
 * Slack Listening
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

/**
 * What the site listens to in Slack: the eight switches under Enable triggers
 * (the lead, 2026-11-27: "we listen to selective items"). None is on when the
 * page is first opened, and the site keeps them; the platform keeps no
 * setting of its own for them. Slack's approve screen asks for every
 * permission once whatever they say: they decide only what the site's targets
 * ask the platform to keep and deliver.
 *
 * | Switch                        | What a target asks for                          |
 * |-------------------------------|-------------------------------------------------|
 * | Messages in public channels   | `message.channels` in a channel's event types   |
 * | Messages in private channels  | `message.groups` in a channel's event types     |
 * | Reactions                     | `reaction_added` in a channel's event types     |
 * | People joining channels       | `member_joined_channel` in a channel's event types |
 * | Files shared                  | `file_shares: true` on a channel, with its message kind |
 * | New people joining            | the workspace target, `team_join`               |
 * | New channels                  | the workspace target, `channel_created`         |
 * | The poster's name and email   | `author_details: true` on every target          |
 *
 * Turning one off sends the targets again without it.
 *
 * @since 8.3.0
 */
final class Slack_Listening {

	/** The option each switch is kept in, by its key, in the page's order. */
	const OPTIONS = array(
		'public_messages'  => 'automator_slack_listen_public_messages',
		'private_messages' => 'automator_slack_listen_private_messages',
		'reactions'        => 'automator_slack_listen_reactions',
		'channel_joins'    => 'automator_slack_listen_channel_joins',
		'file_shares'      => 'automator_slack_listen_file_shares',
		'new_people'       => 'automator_slack_listen_new_people',
		'new_channels'     => 'automator_slack_listen_new_channels',
		'author_details'   => 'automator_slack_listen_author_details',
	);

	/** The message kind each message switch lets through, as the platform's manifest names it. */
	const MESSAGE_KINDS = array(
		'public_messages'  => 'message.channels',
		'private_messages' => 'message.groups',
	);

	/** Slack's `channel_type` of a message each message switch lets through. */
	const CHANNEL_TYPES = array(
		'channel' => 'public_messages',
		'group'   => 'private_messages',
	);

	/**
	 * Each switch's label, in the page's order.
	 *
	 * @return array<string, string>
	 */
	public static function labels() {
		return array(
			'public_messages'  => esc_html_x( 'Messages in public channels', 'Slack', 'uncanny-automator' ),
			'private_messages' => esc_html_x( 'Messages in private channels', 'Slack', 'uncanny-automator' ),
			'reactions'        => esc_html_x( 'Reactions', 'Slack', 'uncanny-automator' ),
			'channel_joins'    => esc_html_x( 'People joining channels', 'Slack', 'uncanny-automator' ),
			'file_shares'      => esc_html_x( 'Files shared', 'Slack', 'uncanny-automator' ),
			'new_people'       => esc_html_x( 'New people joining', 'Slack', 'uncanny-automator' ),
			'new_channels'     => esc_html_x( 'New channels', 'Slack', 'uncanny-automator' ),
			'author_details'   => esc_html_x( "The poster's name and email", 'Slack', 'uncanny-automator' ),
		);
	}

	/**
	 * Whether a switch is on.
	 *
	 * @param string $key A key of OPTIONS.
	 *
	 * @return bool
	 */
	public function is_on( $key ) {
		if ( ! isset( self::OPTIONS[ $key ] ) ) {
			return false;
		}

		return filter_var( automator_get_option( self::OPTIONS[ $key ], false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Turn a switch on or off.
	 *
	 * @param string $key A key of OPTIONS.
	 * @param bool   $on  Whether it is on.
	 *
	 * @return bool Whether it changed.
	 */
	public function set( $key, $on ) {
		if ( ! isset( self::OPTIONS[ $key ] ) || $this->is_on( $key ) === (bool) $on ) {
			return false;
		}

		automator_update_option( self::OPTIONS[ $key ], (bool) $on, false );

		return true;
	}

	/**
	 * Every switch's state, by its key.
	 *
	 * @return array<string, bool>
	 */
	public function states() {
		$states = array();
		foreach ( array_keys( self::OPTIONS ) as $key ) {
			$states[ $key ] = $this->is_on( $key );
		}

		return $states;
	}

	/**
	 * The message kinds the switches let through, sorted.
	 *
	 * @return string[]
	 */
	public function message_kinds() {
		$kinds = array();
		foreach ( self::MESSAGE_KINDS as $key => $kind ) {
			if ( $this->is_on( $key ) ) {
				$kinds[] = $kind;
			}
		}
		sort( $kinds, SORT_STRING );

		return $kinds;
	}

	/**
	 * Whether a delivered message's channel type is one the switches let through.
	 *
	 * @param mixed $channel_type The message's `channel_type`: `channel` (public) or `group` (private).
	 *
	 * @return bool
	 */
	public function lets_message_through( $channel_type ) {
		return is_string( $channel_type ) && isset( self::CHANNEL_TYPES[ $channel_type ] ) && $this->is_on( self::CHANNEL_TYPES[ $channel_type ] );
	}
}
