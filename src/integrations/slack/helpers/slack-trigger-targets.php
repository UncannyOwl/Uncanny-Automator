<?php
/**
 * Slack Trigger Targets
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * The complete list of what this site asks the platform to watch in Slack,
 * built from every live Slack trigger and the eight listening switches
 * ({@see Slack_Listening}). Slack is never asked here.
 *
 * One target a channel (the platform refuses a second target of one channel
 * with the same configuration, `409 TARGET_CONFLICT`), merging every live
 * recipe on it:
 *
 * - its event types are the kinds its recipes need, each kept only while its
 *   switch is on: the two message triggers need the message kinds the message
 *   switches let through (`message.channels`, `message.groups`), the reaction
 *   trigger `reaction_added`, the channel-join trigger `member_joined_channel`,
 *   and the file trigger the message kind of its channel's privacy (both when
 *   the site can't tell), whatever the message switches say;
 * - `bot_messages` is true when any of its message recipes wants bot messages;
 * - `keywords` and `mentions` are the union of its mention-or-keyword
 *   recipes', and both empty when any recipe wants every message, or when the
 *   union is more than the platform takes: the `keywords_per_target`,
 *   `mentions_per_target` and `keyword_characters` its listing states for
 *   Slack ({@see Capability_Discovery::trigger_limit()}), and while the
 *   listing does not state all three, every union is more, as an undeclared
 *   capability is never assumed. The site then filters every message itself;
 * - `file_shares` is true while a live file trigger is on the channel and
 *   Files shared is on, except where the platform would then stop delivering
 *   messages a recipe wants (every message, or the site filters every
 *   message): there it stays false and the site filters the files itself.
 *   With it true and keywords or mentions set, the platform delivers a message
 *   that holds one of them or shares a file, so every mention-or-keyword
 *   recipe still filters by its own text;
 * - `author_details` is the "poster's name and email" switch.
 *
 * The workspace target is `team_join` for the new-member trigger and
 * `channel_created` for the new-channel trigger, one target with the kinds
 * its live recipes need, on the connection's own workspace
 * (`external_user_id` of the site's `slack` row), with `author_details` from
 * the same switch.
 *
 * A need whose switch is off saves nothing for it, and the channel says which
 * switch to turn on; a channel whose recipes need nothing that is on is left
 * out. Each target's key is `slack-channel-` and the channel's id (or
 * `slack-workspace-` and the workspace's); the list is sorted by key and stops
 * at the `targets_per_intent`, `events_per_target` and `events_per_intent` the
 * platform's listing states for Slack ({@see Trigger_Target_Limits}).
 *
 * @since 8.3.0
 */
final class Slack_Trigger_Targets {

	/** The message, reaction, channel-join and file triggers watch a channel. */
	const CHANNEL_CODES = array( 'SLACK_MESSAGE_POSTED', 'SLACK_MESSAGE_MENTION_KEYWORD', 'SLACK_REACTION_ADDED', 'SLACK_CHANNEL_JOINED', 'SLACK_FILE_SHARED' );

	/** The new-member trigger and the new-channel trigger watch the workspace. */
	const WORKSPACE_CODES = array( 'SLACK_PERSON_JOINED', 'SLACK_CHANNEL_CREATED' );

	/** @var Slack_Listening */
	private $listening;

	/** @var callable(): string */
	private $workspace;

	/** @var bool Whether the last build() left the workspace target out for want of the workspace's id. */
	private $workspace_left_out = false;

	/** @var callable( string ): string */
	private $privacy;

	/** @var callable( string ): void */
	private $log;

	/** @var Capability_Discovery The platform's listing, which states Slack's trigger limits. */
	private $capabilities;

	/**
	 * @param Slack_Listening|null      $listening    What the site listens to.
	 * @param callable|null             $workspace    Returns the connection's workspace id, '' while unknown.
	 * @param callable|null             $privacy      Returns a channel's privacy as the site last read it: `public`, `private` or ''.
	 * @param callable|null             $log          Receives one line for each need left out.
	 * @param Capability_Discovery|null $capabilities The platform's listing, for its trigger limits.
	 */
	public function __construct( $listening = null, $workspace = null, $privacy = null, $log = null, ?Capability_Discovery $capabilities = null ) {
		$this->listening    = $listening ?? new Slack_Listening();
		$this->workspace    = $workspace ?? static function () {
			return ( new Slack_App_Helpers( Slack_Integration::get_config() ) )->workspace_id();
		};
		$this->privacy      = $privacy ?? static function ( $channel ) {
			return ( new Slack_App_Helpers( Slack_Integration::get_config() ) )->channel_privacy( $channel );
		};
		$this->log          = $log ?? static function ( $message ) {
			automator_log( $message, 'Slack_Trigger_Targets', true );
		};
		$this->capabilities = $capabilities ?? new Capability_Discovery();
	}

	/**
	 * The complete target list from the live recipes.
	 *
	 * @return array
	 */
	public function collect() {
		return $this->build( $this->live_recipes() );
	}

	/**
	 * Whether the list the last build() made left the workspace target out
	 * while a live new person trigger wants it: New people joining is on and
	 * the connection's `external_user_id` was not known when the list was
	 * made. Read from that build, never again later: an id that lands after
	 * the list was made does not put the target in a list already sent.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function left_out_the_workspace() {
		return $this->workspace_left_out;
	}

	/**
	 * What the live recipes watch, for the settings page.
	 *
	 * @return array<string, array>
	 */
	public function collect_watched() {
		return $this->watched( $this->live_recipes() );
	}

	/**
	 * The target list for recipes as recipes_from_trigger_code() returns them, by trigger code.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array
	 */
	public function build( array $recipes_by_code ) {
		$groups = $this->groups( $recipes_by_code );

		$this->workspace_left_out = false;
		foreach ( $groups as $group ) {
			if ( 'workspace' === $group['kind'] && '' === $group['id'] && $group['heard'] ) {
				$this->workspace_left_out = true;
			}
		}

		$set = $this->complete_set( $groups );
		foreach ( $set['left_out'] as $line ) {
			( $this->log )( $line );
		}

		return $set['targets'];
	}

	/**
	 * Each channel and the workspace the same recipes watch, by client_target_key and sorted as build() sorts: its
	 * `name` (the one the builder saved, else its id), `item` (its Slack id, the row it belongs to on the settings
	 * page), `kind` (`channel` or `workspace`), `recipes` (the live recipes on it), `needs` (the switches its recipes
	 * need that are off) and `needs_setting` (whether any is), `refused` (an id the platform's bounds refuse),
	 * `over_limit` (past the set's limit), `no_workspace` (the workspace target while the connection's workspace is
	 * not known yet) and `site_filters` (its keywords and people are more than the platform filters by, so the site
	 * filters every message itself).
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, array>
	 */
	public function watched( array $recipes_by_code ) {
		$groups     = $this->groups( $recipes_by_code );
		$set        = $this->complete_set( $groups );
		$over_limit = array_flip( $set['over_limit'] );
		$refused    = array_flip( $set['refused'] );

		$watched = array();
		foreach ( $groups as $key => $group ) {
			$watched[ $key ] = array(
				'name'          => $group['name'],
				'item'          => $group['id'],
				'kind'          => $group['kind'],
				'recipes'       => $group['recipes'],
				'needs'         => $group['needs'],
				'needs_setting' => array() !== $group['needs'],
				'refused'       => isset( $refused[ $key ] ),
				'over_limit'    => isset( $over_limit[ $key ] ),
				'no_workspace'  => 'workspace' === $group['kind'] && '' === $group['id'],
				'site_filters'  => $group['site_filters'],
			);
		}
		ksort( $watched, SORT_STRING );

		return $watched;
	}

	/**
	 * The live recipes of each Slack trigger code.
	 *
	 * @return array
	 */
	private function live_recipes() {
		$recipes = array();
		foreach ( array_merge( self::CHANNEL_CODES, self::WORKSPACE_CODES ) as $code ) {
			$recipes[ $code ] = Automator()->get->recipes_from_trigger_code( $code );
		}

		return $recipes;
	}

	/**
	 * The live triggers grouped by what they watch, each group with what it needs and the target it makes, or none
	 * when none of its needs is on.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, array>
	 */
	private function groups( array $recipes_by_code ) {
		$groups = array();
		foreach ( self::CHANNEL_CODES as $code ) {
			foreach ( (array) ( $recipes_by_code[ $code ] ?? array() ) as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$this->add_channel_trigger( $groups, $code, $trigger, absint( $recipe['ID'] ?? 0 ) );
				}
			}
		}

		foreach ( self::WORKSPACE_CODES as $code ) {
			foreach ( (array) ( $recipes_by_code[ $code ] ?? array() ) as $recipe ) {
				if ( array() !== (array) ( $recipe['triggers'] ?? array() ) ) {
					$this->add_workspace_trigger( $groups, $code, absint( $recipe['ID'] ?? 0 ) );
				}
			}
		}

		foreach ( $groups as $key => $group ) {
			$groups[ $key ] = $this->settle( $group );
		}
		ksort( $groups, SORT_STRING );

		return $groups;
	}

	/**
	 * Add one channel trigger to its channel's group. A trigger with no channel is left out: there is no "Any channel".
	 *
	 * @param array  $groups  Groups by key.
	 * @param string $code    The trigger's code.
	 * @param mixed  $trigger One live trigger.
	 * @param int    $recipe  Its recipe's id.
	 *
	 * @return void
	 */
	private function add_channel_trigger( array &$groups, $code, $trigger, $recipe ) {
		$meta    = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$channel = is_string( $meta['SLACKCHANNEL'] ?? null ) ? trim( $meta['SLACKCHANNEL'] ) : '';
		if ( '' === $channel || '-1' === $channel ) {
			return;
		}

		$key = 'slack-channel-' . $channel;
		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = $this->new_group( 'channel', $channel, $channel );
		}
		$group = &$groups[ $key ];

		if ( 0 < $recipe ) {
			$group['recipes'][ $recipe ] = $recipe;
		}
		if ( is_string( $meta['SLACKCHANNEL_readable'] ?? null ) && '' !== trim( $meta['SLACKCHANNEL_readable'] ) ) {
			$group['name'] = trim( $meta['SLACKCHANNEL_readable'] );
		}

		if ( 'SLACK_REACTION_ADDED' === $code ) {
			$group['reactions'] = true;
			return;
		}

		if ( 'SLACK_CHANNEL_JOINED' === $code ) {
			$group['joins'] = true;
			return;
		}

		if ( 'SLACK_FILE_SHARED' === $code ) {
			$group['files'] = true;
			return;
		}

		$group['messages'] = true;
		$group['bots']     = $group['bots'] || 'yes' === ( $meta['SLACK_BOT_MESSAGES'] ?? 'no' );

		$keywords = Slack_App_Helpers::keywords_of( $meta['SLACK_KEYWORDS'] ?? '' );
		$mentions = Slack_App_Helpers::mentions_of( $meta['SLACK_MENTIONS'] ?? '' );
		if ( 'SLACK_MESSAGE_POSTED' === $code || ( array() === $keywords && array() === $mentions ) ) {
			$group['every_message'] = true;
			return;
		}

		$group['keywords'] = array_merge( $group['keywords'], $keywords );
		$group['mentions'] = array_merge( $group['mentions'], $mentions );
	}

	/**
	 * Add one new-member or new-channel trigger to the workspace's group.
	 *
	 * @param array  $groups Groups by key.
	 * @param string $code   The trigger's code.
	 * @param int    $recipe Its recipe's id.
	 *
	 * @return void
	 */
	private function add_workspace_trigger( array &$groups, $code, $recipe ) {
		$workspace = (string) ( $this->workspace )();
		$key       = '' !== $workspace ? 'slack-workspace-' . $workspace : 'slack-workspace';

		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = $this->new_group( 'workspace', $workspace, esc_html_x( 'New people joining', 'Slack', 'uncanny-automator' ) );
		}
		if ( 0 < $recipe ) {
			$groups[ $key ]['recipes'][ $recipe ] = $recipe;
		}

		if ( 'SLACK_CHANNEL_CREATED' === $code ) {
			$groups[ $key ]['channels'] = true;
			return;
		}

		$groups[ $key ]['members'] = true;
	}

	/**
	 * An empty group.
	 *
	 * @param string $kind `channel` or `workspace`.
	 * @param string $id   Its Slack id.
	 * @param string $name What the page calls it.
	 *
	 * @return array
	 */
	private function new_group( $kind, $id, $name ) {
		return array(
			'kind'          => $kind,
			'id'            => $id,
			'name'          => $name,
			'recipes'       => array(),
			'messages'      => false,
			'reactions'     => false,
			'joins'         => false,
			'files'         => false,
			'members'       => false,
			'channels'      => false,
			'heard'         => false,
			'bots'          => false,
			'every_message' => false,
			'keywords'      => array(),
			'mentions'      => array(),
			'needs'         => array(),
			'site_filters'  => false,
			'target'        => null,
		);
	}

	/**
	 * A group's needs that are off, and the target its needs that are on make (none when none is).
	 *
	 * @param array $group One group.
	 *
	 * @return array
	 */
	private function settle( array $group ) {
		$ids = array_values( $group['recipes'] );
		sort( $ids, SORT_NUMERIC );
		$group['recipes'] = $ids;

		if ( 'workspace' === $group['kind'] ) {
			return $this->settle_workspace( $group );
		}

		$events        = array();
		$message_needs = array();
		if ( $group['messages'] ) {
			$kinds          = $this->listening->message_kinds();
			$events         = $kinds;
			$message_needs  = $this->message_needs( $group['id'], $kinds );
			$group['needs'] = $message_needs;
		}
		if ( $group['reactions'] ) {
			if ( $this->listening->is_on( 'reactions' ) ) {
				$events[] = 'reaction_added';
			} else {
				$group['needs'][] = 'reactions';
			}
		}
		if ( $group['joins'] ) {
			if ( $this->listening->is_on( 'channel_joins' ) ) {
				$events[] = 'member_joined_channel';
			} else {
				$group['needs'][] = 'channel_joins';
			}
		}

		$files_heard = $group['files'] && $this->listening->is_on( 'file_shares' );
		if ( $group['files'] && ! $files_heard ) {
			$group['needs'][] = 'file_shares';
		}
		if ( $files_heard ) {
			$events = array_merge( $events, $this->file_kinds( $group['id'] ) );
		}

		if ( array() === $events ) {
			return $group;
		}

		// A message recipe whose switch is off hears nothing: it must not make the platform deliver every message to a file trigger.
		$messages_heard = $group['messages'] && ( ! $files_heard || array() === $message_needs );

		list( $keywords, $mentions, $site_filters, $file_shares ) = $this->filters( $group, $messages_heard, $files_heard );
		$group['site_filters']                                    = $site_filters;

		$events = array_values( array_unique( $events ) );
		sort( $events, SORT_STRING );
		$group['target'] = array(
			'client_target_key' => 'slack-channel-' . $group['id'],
			'configuration'     => array(
				'schema_version' => 1,
				'kind'           => 'channel',
				'slack_id'       => $group['id'],
				'bot_messages'   => $group['bots'],
				'keywords'       => $keywords,
				'mentions'       => $mentions,
				'file_shares'    => $file_shares,
				'author_details' => $this->listening->is_on( 'author_details' ),
			),
			'event_types'       => $events,
		);

		return $group;
	}

	/**
	 * The workspace's group: its target while a switch its live recipes need is on and the workspace is known.
	 *
	 * @param array $group The workspace's group.
	 *
	 * @return array
	 */
	private function settle_workspace( array $group ) {
		$events = array();
		if ( $group['members'] ) {
			if ( $this->listening->is_on( 'new_people' ) ) {
				$events[] = 'team_join';
			} else {
				$group['needs'][] = 'new_people';
			}
		}
		if ( $group['channels'] ) {
			if ( $this->listening->is_on( 'new_channels' ) ) {
				$events[] = 'channel_created';
			} else {
				$group['needs'][] = 'new_channels';
			}
		}

		if ( array() === $events ) {
			return $group;
		}

		$group['heard'] = true;
		if ( '' === $group['id'] ) {
			return $group;
		}

		sort( $events, SORT_STRING );
		$group['target'] = array(
			'client_target_key' => 'slack-workspace-' . $group['id'],
			'configuration'     => array(
				'schema_version' => 1,
				'kind'           => 'workspace',
				'slack_id'       => $group['id'],
				'author_details' => $this->listening->is_on( 'author_details' ),
			),
			'event_types'       => $events,
		);

		return $group;
	}

	/**
	 * The message kinds a file trigger needs on its channel: the kind of the channel's privacy, both while the site
	 * can't tell (the platform sends a message only for its channel's type).
	 *
	 * @param string $channel The channel's id.
	 *
	 * @return string[]
	 */
	private function file_kinds( $channel ) {
		$privacy = (string) ( $this->privacy )( $channel );

		if ( 'public' === $privacy ) {
			return array( 'message.channels' );
		}

		return 'private' === $privacy ? array( 'message.groups' ) : array( 'message.channels', 'message.groups' );
	}

	/**
	 * The message switches a channel's message recipes need that are off: the one its privacy needs when the site
	 * knows it, else both, while neither is on.
	 *
	 * @param string   $channel The channel's id.
	 * @param string[] $kinds   The message kinds the switches let through.
	 *
	 * @return string[]
	 */
	private function message_needs( $channel, array $kinds ) {
		$privacy = (string) ( $this->privacy )( $channel );

		if ( 'public' === $privacy ) {
			return in_array( 'message.channels', $kinds, true ) ? array() : array( 'public_messages' );
		}
		if ( 'private' === $privacy ) {
			return in_array( 'message.groups', $kinds, true ) ? array() : array( 'private_messages' );
		}

		return array() === $kinds ? array( 'public_messages', 'private_messages' ) : array();
	}

	/**
	 * A channel's keywords and people for the platform, whether the site filters every message itself instead, and
	 * whether the platform delivers a message that shares a file: both lists empty when a recipe wants every message, or
	 * when the union is more than the platform takes. With a file trigger beside such a recipe the platform must
	 * deliver every message, so `file_shares` stays false and the site filters the files; beside keywords or
	 * mentions it is true and the platform delivers what holds one of them or shares a file; with no message recipe
	 * it is true and the platform delivers the files alone.
	 *
	 * @param array $group          One channel's group.
	 * @param bool  $messages_heard Whether the group's message recipes are heard (their switch is on).
	 * @param bool  $files_heard    Whether a live file trigger is on the channel with Files shared on.
	 *
	 * @return array{0: string[], 1: string[], 2: bool, 3: bool}
	 */
	private function filters( array $group, $messages_heard, $files_heard ) {
		if ( ! $group['messages'] || ! $messages_heard ) {
			return array( array(), array(), false, $files_heard );
		}

		if ( $group['every_message'] ) {
			return array( array(), array(), false, false );
		}

		$keywords = array_values( array_unique( $group['keywords'] ) );
		$mentions = array_values( array_unique( $group['mentions'] ) );

		if ( ! $this->platform_filters( $keywords, $mentions ) ) {
			return array( array(), array(), true, false );
		}

		sort( $keywords, SORT_STRING );
		sort( $mentions, SORT_STRING );

		return array( $keywords, $mentions, false, $files_heard );
	}

	/**
	 * Whether the platform takes a channel's keywords and people as its filter: each is one it takes, a keyword no
	 * longer than the listed `keyword_characters`, and neither list longer than the listed `keywords_per_target` and
	 * `mentions_per_target`. False while the listing does not state all three.
	 *
	 * @param string[] $keywords The keywords, each once.
	 * @param string[] $mentions The people, each once.
	 *
	 * @return bool
	 */
	private function platform_filters( array $keywords, array $mentions ) {
		$most_keywords = $this->capabilities->trigger_limit( 'slack', 'keywords_per_target' );
		$most_mentions = $this->capabilities->trigger_limit( 'slack', 'mentions_per_target' );
		$characters    = $this->capabilities->trigger_limit( 'slack', 'keyword_characters' );

		if ( null === $most_keywords || null === $most_mentions || null === $characters || $most_keywords < count( $keywords ) || $most_mentions < count( $mentions ) ) {
			return false;
		}

		foreach ( $keywords as $keyword ) {
			if ( ! Slack_Channel_Target_Shape::is_keyword( $keyword ) || $characters < mb_strlen( $keyword, 'UTF-8' ) ) {
				return false;
			}
		}

		return count( $mentions ) === count( array_filter( $mentions, array( Slack_Channel_Target_Shape::class, 'is_person' ) ) );
	}

	/**
	 * The complete set the groups make: the targets, sorted and within the platform's bounds; the keys of the targets
	 * past the set's limit and of those the bounds refuse; and one line for each need or target left out, for the log.
	 *
	 * @param array $groups The groups, sorted by key.
	 *
	 * @return array{targets: array, over_limit: string[], refused: string[], left_out: string[]}
	 */
	private function complete_set( array $groups ) {
		$targets  = array();
		$refused  = array();
		$left_out = array();
		foreach ( $groups as $key => $group ) {
			if ( array() !== $group['needs'] ) {
				$left_out[] = sprintf( 'Slack target %1$s: %2$s left out while its switch is off.', $key, implode( ', ', $group['needs'] ) );
			}
			if ( null === $group['target'] ) {
				continue;
			}
			try {
				Trigger_Intent_Snapshot::canonical_targets( array( $group['target'] ) );
			} catch ( \InvalidArgumentException $refusal ) {
				$refused[]  = $key;
				$left_out[] = sprintf( 'Slack target %1$s left out: %2$s', $key, $refusal->getMessage() );
				continue;
			}
			$targets[ $key ] = $group['target'];
		}

		$set = ( new Trigger_Target_Limits( 'slack', $this->capabilities ) )->keep( array_values( $targets ), 'Slack' );

		return array(
			'targets'    => $set['targets'],
			'over_limit' => $set['over_limit'],
			'refused'    => $refused,
			'left_out'   => array_merge( $left_out, $set['left_out'] ),
		);
	}
}
