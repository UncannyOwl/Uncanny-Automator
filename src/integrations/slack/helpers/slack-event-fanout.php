<?php
/**
 * Slack Event Fanout
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Fires one WordPress hook per Slack event the platform delivers, one hook per
 * kind, so each trigger listens only to its own.
 *
 * The platform delivers a `vendor_event` whose `data` is
 * `{ schema_version: 1, events: [ <one event> ] }` (`Triggers/SlackEventBody`
 * on the platform; `app/Integrations/Slack/README.md`, "What a site
 * receives"), the event named in `event_type`, Slack's own name:
 *
 * - `message`, with its `channel_type` (`channel` public, `group` private),
 *   whichever subscription it came by: `automator_slack_message_posted`, while
 *   the switch for its channel's type is on; and, when it carries files too,
 *   `automator_slack_file_shared`, while Files shared is on (the message
 *   switch for its channel's type does not matter: a site may listen to the
 *   files of a channel and to none of its messages);
 * - `reaction_added`: `automator_slack_reaction_added`, while Reactions is on;
 * - `member_joined_channel`: `automator_slack_channel_joined`, while People
 *   joining channels is on;
 * - `team_join`: `automator_slack_person_joined`, while New people joining is on;
 * - `channel_created`: `automator_slack_channel_created`, while New channels is on.
 *
 * An event delivered for a connection that is not the one in use now (queued
 * before a disconnect or a sign-in to another workspace) is dropped here,
 * decided by the delivery's outer `connection_id`, never by a team field in
 * `data` (only team_join carries the workspace; a message's `user_team_id` is
 * the poster's). A switch turned off after the platform sent the event drops
 * it here too. Another
 * `schema_version`, kind or channel type fires nothing and writes a forced log
 * line. Each hook passes ( $event, $event_id, $connection_id ): an array and
 * two strings, which survive the trigger queue. The triggers then filter each
 * event per recipe (channel, bot or not, keyword, mention).
 *
 * On the Logs page a delivery counts its events by kind ("1 message posted",
 * "1 reaction added", "1 person joined", "1 person joined a channel", "1 channel
 * created") and names each by its channel, as a live trigger saved the
 * channel's name, or by the new person's name, or by the new channel's name.
 *
 * @since 8.3.0
 */
final class Slack_Event_Fanout extends App_Event_Fanout {

	/** The kinds the triggers take, as the platform names them. */
	private const KINDS = array( 'message', 'reaction_added', 'team_join', 'member_joined_channel', 'channel_created' );

	/** The switch each kind other than a message needs on. */
	private const SWITCHES = array(
		'reaction_added'        => 'reactions',
		'team_join'             => 'new_people',
		'member_joined_channel' => 'channel_joins',
		'channel_created'       => 'new_channels',
	);

	/** @var callable( string ): void */
	private $log;

	/** @var Slack_Listening */
	private $listening;

	/** @var array<string, string>|null The names the live triggers saved for their channels, read once. */
	private $names = null;

	/** @var callable(): string */
	private $in_use;

	/**
	 * @param callable|null        $log       Receives one line for an event that is not dispatched.
	 * @param Slack_Listening|null $listening What the site listens to.
	 * @param callable|null        $in_use    Returns the platform connection in use now, by id; '' for none.
	 */
	public function __construct( ?callable $log = null, ?Slack_Listening $listening = null, ?callable $in_use = null ) {
		$this->log       = $log ?? static function ( $message ) {
			automator_log( $message, 'Slack_Event_Fanout', true );
		};
		$this->listening = $listening ?? new Slack_Listening();
		$this->in_use    = $in_use ?? static function () {
			$connection = ( new Slack_Route() )->connection();

			return null !== $connection ? $connection->connection_id() : '';
		};
	}

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'slack';
	}

	/**
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'SLACK';
	}

	/**
	 * @param array<string, mixed> $event One Slack event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return in_array( $type, self::KINDS, true ) ? $type : '';
	}

	/**
	 * "1 message posted", "2 reactions added", "1 person joined".
	 *
	 * @param string $kind  An event type summary_kind() gave.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		switch ( $kind ) {
			case 'message':
				/* translators: %d: How many Slack messages were posted. */
				return sprintf( esc_html( _nx( '%d message posted', '%d messages posted', $count, 'Slack', 'uncanny-automator' ) ), $count );
			case 'reaction_added':
				/* translators: %d: How many Slack reactions were added. */
				return sprintf( esc_html( _nx( '%d reaction added', '%d reactions added', $count, 'Slack', 'uncanny-automator' ) ), $count );
			case 'team_join':
				/* translators: %d: How many people joined the Slack workspace. */
				return sprintf( esc_html( _nx( '%d person joined', '%d people joined', $count, 'Slack', 'uncanny-automator' ) ), $count );
			case 'member_joined_channel':
				/* translators: %d: How many people joined a Slack channel. */
				return sprintf( esc_html( _nx( '%d person joined a channel', '%d people joined a channel', $count, 'Slack', 'uncanny-automator' ) ), $count );
			case 'channel_created':
				/* translators: %d: How many Slack channels were created. */
				return sprintf( esc_html( _nx( '%d channel created', '%d channels created', $count, 'Slack', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * A message's, a reaction's or a join's channel, as a live trigger saved its
	 * name, else its id; a new person's name, else their handle; a new channel's
	 * name, else its id.
	 *
	 * @param array<string, mixed> $event One Slack event of a kind the fanout words.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		if ( 'team_join' === ( $event['event_type'] ?? null ) ) {
			$name = is_string( $event['user_name'] ?? null ) ? trim( $event['user_name'] ) : '';

			return '' !== $name ? $name : ( is_string( $event['user_handle'] ?? null ) ? trim( $event['user_handle'] ) : '' );
		}

		if ( 'channel_created' === ( $event['event_type'] ?? null ) ) {
			$name = is_string( $event['channel_name'] ?? null ) ? trim( $event['channel_name'] ) : '';
			if ( '' !== $name ) {
				return '#' . ltrim( $name, '#' );
			}
		}

		$channel = is_string( $event['channel_id'] ?? null ) ? trim( $event['channel_id'] ) : '';
		if ( '' === $channel ) {
			return '';
		}

		return $this->names()[ $channel ] ?? $channel;
	}

	/**
	 * The names the live triggers saved for their channels, by channel id.
	 *
	 * @return array<string, string>
	 */
	private function names() {
		if ( null === $this->names ) {
			$this->names = array();
			foreach ( ( new Slack_Trigger_Targets( $this->listening ) )->collect_watched() as $watched ) {
				if ( 'channel' === $watched['kind'] ) {
					$this->names[ $watched['item'] ] = $watched['name'];
				}
			}
		}

		return $this->names;
	}

	/**
	 * @param array<string, mixed> $event    One Slack event.
	 * @param array<string, mixed> $envelope The delivered payload: event_id, connection_id and data.
	 *
	 * @return void
	 */
	protected function dispatch_event( array $event, array $envelope ): void {

		$event_id      = isset( $envelope['event_id'] ) && is_string( $envelope['event_id'] ) ? $envelope['event_id'] : '';
		$connection_id = isset( $envelope['connection_id'] ) && is_string( $envelope['connection_id'] ) ? $envelope['connection_id'] : '';
		$schema        = $envelope['data']['schema_version'] ?? null;

		if ( 1 !== $schema ) {
			( $this->log )( sprintf( 'Slack event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$in_use = (string) ( $this->in_use )();
		if ( '' === $connection_id || $connection_id !== $in_use ) {
			( $this->log )( sprintf( 'Slack event %s skipped: it was delivered for a connection that is not the connection in use.', $event_id ) );
			return;
		}

		$type = $event['event_type'] ?? null;
		if ( ! in_array( $type, self::KINDS, true ) ) {
			( $this->log )( sprintf( 'Slack event %s skipped: event_type %s is not a Slack trigger event.', $event_id, wp_json_encode( $type ) ) );
			return;
		}

		$heard = $this->heard( $type, $event );
		if ( '' !== $heard ) {
			( $this->log )( sprintf( 'Slack event %1$s skipped: %2$s', $event_id, $heard ) );
			return;
		}

		if ( 'message' === $type ) {
			$this->dispatch_message( $event, $event_id, $connection_id );
			return;
		}

		if ( 'reaction_added' === $type ) {
			do_action( 'automator_slack_reaction_added', $event, $event_id, $connection_id );
			return;
		}

		if ( 'member_joined_channel' === $type ) {
			do_action( 'automator_slack_channel_joined', $event, $event_id, $connection_id );
			return;
		}

		if ( 'channel_created' === $type ) {
			do_action( 'automator_slack_channel_created', $event, $event_id, $connection_id );
			return;
		}

		do_action( 'automator_slack_person_joined', $event, $event_id, $connection_id );
	}

	/**
	 * A delivered message: the message hook while the switch for its channel's
	 * type is on, and the file hook too when it carries files while Files
	 * shared is on.
	 *
	 * @param array<string, mixed> $event         The message.
	 * @param string               $event_id      The delivery's event id.
	 * @param string               $connection_id The connection it came on.
	 *
	 * @return void
	 */
	private function dispatch_message( array $event, $event_id, $connection_id ) {
		if ( $this->listening->lets_message_through( $event['channel_type'] ?? null ) ) {
			do_action( 'automator_slack_message_posted', $event, $event_id, $connection_id );
		}

		if ( $this->carries_files( $event ) && $this->listening->is_on( 'file_shares' ) ) {
			do_action( 'automator_slack_file_shared', $event, $event_id, $connection_id );
		}
	}

	/**
	 * Whether a message shares at least one file.
	 *
	 * @param array<string, mixed> $event The message.
	 *
	 * @return bool
	 */
	private function carries_files( array $event ) {
		return array() !== array_filter( is_array( $event['files'] ?? null ) ? $event['files'] : array(), 'is_array' );
	}

	/**
	 * Why an event of a kind the triggers take is not dispatched: the switch
	 * that lets it through is off, or a message's channel type is none; '' when
	 * it is dispatched.
	 *
	 * @param string               $type  The event's kind.
	 * @param array<string, mixed> $event The event.
	 *
	 * @return string
	 */
	private function heard( $type, array $event ) {
		if ( 'message' === $type ) {
			$channel_type = $event['channel_type'] ?? null;
			if ( ! is_string( $channel_type ) || ! isset( Slack_Listening::CHANNEL_TYPES[ $channel_type ] ) ) {
				return sprintf( 'channel_type %s is not one the triggers take.', wp_json_encode( $channel_type ) );
			}

			if ( $this->listening->lets_message_through( $channel_type ) || ( $this->carries_files( $event ) && $this->listening->is_on( 'file_shares' ) ) ) {
				return '';
			}

			return sprintf( 'messages of channel_type %s are switched off.', $channel_type );
		}

		$switch = self::SWITCHES[ $type ];

		return $this->listening->is_on( $switch ) ? '' : sprintf( '%s is switched off.', $switch );
	}
}
