<?php

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\App_Integrations\App_Local_Token;
use Uncanny_Automator\App_Integrations\App_V3_Route;
use Uncanny_Automator\App_Integrations\App_V3_Route_Helpers;
use Exception;

/**
 * Class Slack_Helpers
 *
 * @package Uncanny_Automator
 *
 * @property Slack_API_Caller $api
 *
 * @method Slack_Route route()
 */
class Slack_App_Helpers extends App_Helpers {

	use App_V3_Route_Helpers;

	/**
	 * The bot name uap_option key.
	 *
	 * @var string
	 */
	const BOT_NAME = 'uap_automator_slack_api_bot_name';

	/**
	 * The bot icon uap_option key.
	 *
	 * @var string
	 */
	const BOT_ICON = 'uap_automator_alck_api_bot_icon';

	/**
	 * The channels a trigger can watch, as the site last read them: transient key.
	 *
	 * @var string
	 */
	const CHANNELS_KEY = 'automator_slack_channel_list';

	/**
	 * The workspace's people, as the site last read them: transient key.
	 *
	 * @var string
	 */
	const MEMBERS_KEY = 'automator_slack_member_list';

	/**
	 * The label store's field list for the workspace's channel names.
	 *
	 * @var string
	 */
	const CHANNEL_LABELS = 'channels';

	////////////////////////////////////////////////////////////
	// Abstract methods
	////////////////////////////////////////////////////////////

	/**
	 * Set the properties for the Slack integration.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->set_credentials_option_name( '_uncannyowl_slack_settings' );
	}

	/**
	 * Validate credentials.
	 *
	 * @param array $credentials The credentials.
	 * @param array $args Optional arguments.
	 *
	 * @return array $credentials
	 * @throws Exception If the credentials are not valid.
	 */
	public function validate_credentials( $credentials, $args = array() ) {
		if ( empty( $credentials ) ) {
			throw new Exception( 'Slack is not connected' );
		}
		return $credentials;
	}

	/**
	 * The connected workspace: its name and id. On `/v3` they are the
	 * platform's, from the site's `slack` row as connection sync keeps it
	 * (`external_user_label`, and `external_user_id`, the workspace's `T…`
	 * id); on `/v2` they are Slack's own answer the site stored at sign-in.
	 *
	 * @return array{name: string, id: string}
	 */
	public function get_account_info() {
		$route = $this->route();

		if ( $route->uses_v3() ) {
			$connection = $route->connection();
			$metadata   = null !== $connection ? $connection->metadata() : array();
			$label      = is_string( $metadata['external_user_label'] ?? null ) ? $metadata['external_user_label'] : '';

			return array(
				'name' => '' !== $label ? $label : ( null !== $connection ? (string) $connection->label() : '' ),
				'id'   => $this->workspace_id(),
			);
		}

		try {
			$credentials = $this->get_credentials();
		} catch ( Exception $e ) {
			$credentials = array();
		}

		$info = isset( $credentials->team ) ? $credentials->team : (object) array();

		return array(
			// Get the Slack workspace name
			'name' => $info->name ?? '',
			// Get the Slack workspace ID
			'id'   => $info->id ?? '',
		);
	}

	/**
	 * The workspace the site's platform connection is signed in to, its `T…`
	 * (or Enterprise Grid `E…`) id: the connection entry's `external_user_id`,
	 * which the platform sends for Slack alone and connection sync keeps on
	 * the row. '' while the site holds no such connection, or sync has not
	 * read it yet. Never asked of Slack.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function workspace_id() {
		$connection = $this->route()->connection();
		$metadata   = null !== $connection ? $connection->metadata() : array();
		$id         = is_string( $metadata['external_user_id'] ?? null ) ? $metadata['external_user_id'] : '';

		return 1 === preg_match( '/\A[TE][A-Z0-9]{2,31}\z/', $id ) ? $id : '';
	}

	/**
	 * Which Slack connection the site holds, and where its calls go.
	 *
	 * @since 8.3.0
	 *
	 * @return App_V3_Route
	 */
	protected function new_route(): App_V3_Route {
		return new Slack_Route();
	}

	/**
	 * The `/v2` bot token, as the gate that deletes it once Slack is proven on
	 * `/v3` sees it.
	 *
	 * @since 8.3.0
	 *
	 * @return App_Local_Token
	 */
	protected function new_local_token(): App_Local_Token {
		return new Slack_Local_Token( $this, $this->api );
	}

	////////////////////////////////////////////////////////////
	// Integration specific methods
	////////////////////////////////////////////////////////////

	/**
	 * Get the bot name
	 *
	 * @return string
	 */
	public function get_bot_name() {
		return automator_get_option( self::BOT_NAME, '' );
	}

	/**
	 * Get the bot icon
	 *
	 * @return string
	 */
	public function get_bot_icon() {
		return automator_get_option( self::BOT_ICON, '' );
	}

	/**
	 * Method maybe_customize_bot
	 *
	 * @param array $mesage
	 *
	 * @return array $mesage
	 */
	public function maybe_customize_bot( $message ) {

		$name = $this->get_bot_name();
		if ( empty( $message['username'] ) && ! empty( $name ) ) {
			$message['username'] = $name;
		}

		$icon = $this->get_bot_icon();
		if ( empty( $message['icon_url'] ) && ! empty( $icon ) ) {
			$message['icon_url'] = $icon;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public hook name, kept for compatibility.
		return apply_filters( 'uap_slack_maybe_customize_bot', $message );
	}

	/**
	 * Get the configuration for the channel select field.
	 *
	 * @return array
	 */
	public function get_channel_select_config() {
		return array(
			'option_code'            => 'SLACKCHANNEL',
			'label'                  => esc_attr_x( 'Channel', 'Slack', 'uncanny-automator' ),
			'input_type'             => 'select',
			'required'               => true,
			'supports_custom_value'  => true,
			'show_label_in_sentence' => false,
			'description'            => esc_attr_x( 'Make sure that the bot is added to the selected channel!', 'Slack', 'uncanny-automator' ),
			'options'                => array(),
			'remote_data'            => $this->remote_data_load_config( 'bot_channels_strict' ),
		);
	}

	/**
	 * Get the configuration for the message textarea field.
	 *
	 * @return array
	 */
	public function get_message_textarea_config() {
		return array(
			'option_code'           => 'SLACKMESSAGE',
			'label'                 => esc_attr_x( 'Message', 'Slack', 'uncanny-automator' ),
			'input_type'            => 'textarea',
			'supports_custom_value' => true,
			'required'              => true,
			'placeholder'           => esc_attr_x( 'Enter the message', 'Slack', 'uncanny-automator' ),
			'description'           => esc_attr_x( '* Markdown is supported', 'Slack', 'uncanny-automator' ),
			'supports_markdown'     => true,
		);
	}

	/**
	 * Get the configuration for the bot name field.
	 *
	 * @return array
	 */
	public function get_bot_name_config() {
		return array(
			'option_code'           => 'BOT_NAME',
			'label'                 => esc_attr_x( 'Bot name', 'Slack', 'uncanny-automator' ),
			'input_type'            => 'text',
			'supports_custom_value' => true,
			'required'              => false,
			'default'               => $this->get_bot_name(),
		);
	}

	/**
	 * Get the configuration for the bot icon field.
	 *
	 * @return array
	 */
	public function get_bot_icon_config() {
		return array(
			'option_code'           => 'BOT_ICON',
			'label'                 => esc_attr_x( 'Bot icon', 'Slack', 'uncanny-automator' ),
			'input_type'            => 'url',
			'supports_custom_value' => true,
			'required'              => false,
			'default'               => $this->get_bot_icon(),
			'description'           => esc_attr_x( 'Enter the URL of the image you wish to share. The image must be publicly accessible and at minimum 512x512 pixels and at maximum 1024x1024 pixels.', 'Slack', 'uncanny-automator' ),
		);
	}

	/**
	 * The channels an action can post to or add people to: the ones the bot is
	 * in, by channel id, read on the actions' route.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_bot_channels_strict( $request ): array {
		unset( $request );

		try {
			$options = array();
			foreach ( $this->api->get_bot_channels() as $channel ) {
				$id = is_string( $channel['id'] ?? null ) ? $channel['id'] : '';
				if ( '' === $id ) {
					continue;
				}
				$label = '#' . ( is_string( $channel['name'] ?? null ) ? $channel['name'] : $id );
				if ( ! empty( $channel['is_private'] ) ) {
					/* translators: %s: A Slack channel's name, e.g. "#leads" */
					$label = sprintf( esc_html_x( '%s (private)', 'Slack', 'uncanny-automator' ), $label );
				}
				$options[] = array(
					'text'  => $label,
					'value' => $id,
				);
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The people an action can message or add to a channel, by Slack user id,
	 * read on the actions' route.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_users_strict( $request ): array {
		unset( $request );

		try {
			$options = array();
			foreach ( $this->api->get_users() as $member ) {
				$id = is_string( $member['id'] ?? null ) ? $member['id'] : '';
				if ( '' === $id ) {
					continue;
				}
				$options[] = array(
					'text'  => is_string( $member['name'] ?? null ) ? $member['name'] : $id,
					'value' => $id,
				);
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	////////////////////////////////////////////////////////////
	// Triggers
	////////////////////////////////////////////////////////////

	/**
	 * Whether Slack's triggers run: Enable triggers is on, read from its
	 * option as Google Calendar reads its own, so helpers built without the
	 * webhooks (a targeted load) answer the same. The platform's listing
	 * decides whether the switch can be turned on, never whether an event the
	 * platform already delivered runs: a cold or evicted listing cache must
	 * not drop it.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return filter_var( automator_get_option( 'automator_slack_triggers_enabled', false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The transients Slack's channels and people are kept in: every trip
	 * empties them (the connection changed, a Slack event was delivered, a
	 * call was refused for the workspace).
	 *
	 * @since 8.3.0
	 *
	 * @return array<int, string>
	 */
	public function get_picker_cache_transients() {
		return array( self::CHANNELS_KEY, self::MEMBERS_KEY );
	}

	/**
	 * The channels a trigger can watch: every public channel of the workspace
	 * and the private ones the bot is in, as Slack lists them, kept five
	 * minutes for the connection they were read on. Archived channels are left
	 * out: they send nothing. An empty list is never kept: a picker would show
	 * "No results found" until the five minutes ran out.
	 *
	 * @since 8.3.0
	 *
	 * @param bool $refresh Read them again.
	 *
	 * @return array[] Each channel's `id`, `name`, `is_private`, `is_member` and `is_ext_shared`.
	 * @throws Exception When Slack can't be read.
	 */
	public function get_trigger_channels( $refresh = false ) {
		$owner  = $this->list_owner();
		$cached = get_transient( self::CHANNELS_KEY );
		if ( ! $refresh && is_array( $cached ) && ( $cached['owner'] ?? null ) === $owner && is_array( $cached['channels'] ?? null ) ) {
			return $cached['channels'];
		}

		$channels = array();
		foreach ( $this->api->get_trigger_channels() as $channel ) {
			$id = is_string( $channel['id'] ?? null ) ? $channel['id'] : '';
			if ( '' === $id || ! empty( $channel['is_archived'] ) ) {
				continue;
			}
			$channels[] = array(
				'id'            => $id,
				'name'          => is_string( $channel['name'] ?? null ) ? $channel['name'] : $id,
				'is_private'    => ! empty( $channel['is_private'] ),
				'is_member'     => ! empty( $channel['is_member'] ),
				'is_ext_shared' => ! empty( $channel['is_ext_shared'] ),
			);
		}

		if ( array() === $channels ) {
			delete_transient( self::CHANNELS_KEY );

			return $channels;
		}

		// The names, for tokens, in the label store: no trip empties it.
		\Uncanny_Automator\App\Infrastructure\automator_vendor_field_labels()->remember( $this->get_platform_slug(), $this->label_connection_id(), self::CHANNEL_LABELS, array_column( $channels, 'name', 'id' ) );

		set_transient(
			self::CHANNELS_KEY,
			array(
				'owner'    => $owner,
				'channels' => $channels,
			),
			5 * MINUTE_IN_SECONDS
		);

		return $channels;
	}

	/**
	 * Forget the channels the site read, so the next read asks Slack.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function forget_trigger_channels() {
		delete_transient( self::CHANNELS_KEY );
	}

	/**
	 * A channel's privacy as the site last read it, never asking Slack:
	 * `public`, `private`, or '' when the site holds no list naming it.
	 *
	 * @since 8.3.0
	 *
	 * @param string $channel The channel's id.
	 *
	 * @return string
	 */
	public function channel_privacy( $channel ) {
		$cached = get_transient( self::CHANNELS_KEY );
		foreach ( (array) ( is_array( $cached ) ? ( $cached['channels'] ?? array() ) : array() ) as $listed ) {
			if ( is_array( $listed ) && ( $listed['id'] ?? null ) === $channel ) {
				return ! empty( $listed['is_private'] ) ? 'private' : 'public';
			}
		}

		return '';
	}

	/**
	 * A channel's privacy, asking Slack when the list the site last read
	 * doesn't name it (the list keeps five minutes): `public`, `private`, or
	 * '' when Slack can't be read or doesn't list the channel. A trigger's
	 * save is checked against it, so the same save gets the same answer
	 * whatever the site happens to hold.
	 *
	 * @since 8.3.0
	 *
	 * @param string $channel The channel's id.
	 *
	 * @return string
	 */
	public function channel_privacy_now( $channel ) {
		$privacy = $this->channel_privacy( $channel );
		if ( '' !== $privacy ) {
			return $privacy;
		}

		if ( null === $this->api ) {
			$this->api = new Slack_Api_Caller( $this );
		}

		try {
			$this->get_trigger_channels( true );
		} catch ( Exception $e ) {
			return '';
		}

		return $this->channel_privacy( $channel );
	}

	/**
	 * A channel's name for a token, `#name`: as the site's last read of the
	 * channels named it (the label store, which no trip empties), else from the
	 * list the site holds, else the name the trigger's field saved, without the
	 * labels the field adds; '' when none names it.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $channel The channel's id.
	 * @param array $trigger The trigger, with its meta.
	 *
	 * @return string
	 */
	public function channel_name( $channel, $trigger = array() ) {
		if ( is_string( $channel ) && '' !== $channel ) {
			$read = \Uncanny_Automator\App\Infrastructure\automator_vendor_field_labels()->labels( $this->get_platform_slug(), $this->label_connection_id(), self::CHANNEL_LABELS );
			if ( isset( $read[ $channel ] ) ) {
				return '#' . $read[ $channel ];
			}
		}

		$cached = get_transient( self::CHANNELS_KEY );
		foreach ( (array) ( is_array( $cached ) ? ( $cached['channels'] ?? array() ) : array() ) as $listed ) {
			if ( is_array( $listed ) && is_string( $channel ) && ( $listed['id'] ?? null ) === $channel && is_string( $listed['name'] ?? null ) ) {
				return '#' . $listed['name'];
			}
		}

		$saved = is_string( $trigger['meta']['SLACKCHANNEL_readable'] ?? null ) ? trim( $trigger['meta']['SLACKCHANNEL_readable'] ) : '';

		return 1 === preg_match( '/\A#[^\s(]+/u', $saved, $name ) ? $name[0] : $saved;
	}

	/**
	 * A channel as the trigger's Channel field offers it: `#name`, with
	 * "private", "shared" and that the bot isn't in it said. Slack sends no
	 * events from a channel the bot isn't in; picking one joins nothing.
	 *
	 * @since 8.3.0
	 *
	 * @param array $channel One channel of get_trigger_channels().
	 *
	 * @return string
	 */
	public function channel_label( array $channel ) {
		$label = '#' . (string) ( $channel['name'] ?? '' );
		if ( ! empty( $channel['is_private'] ) ) {
			/* translators: %s: A Slack channel's name, e.g. "#leads" */
			$label = sprintf( esc_html_x( '%s (private)', 'Slack', 'uncanny-automator' ), $label );
		}
		if ( ! empty( $channel['is_ext_shared'] ) ) {
			/* translators: %s: A Slack channel's name, e.g. "#partners" */
			$label = sprintf( esc_html_x( '%s (shared with another company)', 'Slack', 'uncanny-automator' ), $label );
		}
		if ( empty( $channel['is_member'] ) ) {
			/* translators: %s: A Slack channel's name, e.g. "#leads" */
			$label = sprintf( esc_html_x( '%s (bot not in it)', 'Slack', 'uncanny-automator' ), $label );
		}

		return $label;
	}

	/**
	 * The Channel field of the Slack triggers: the channels a trigger can
	 * watch. No "Any channel", since the platform watches one channel a
	 * target, and no custom value.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function channel_trigger_field() {
		return array(
			'option_code'           => 'SLACKCHANNEL',
			'label'                 => esc_html_x( 'Channel', 'Slack', 'uncanny-automator' ),
			'description'           => esc_html_x( "The bot must be in the channel. Join it from the Slack settings page if it isn't.", 'Slack', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_load_config( 'channels_strict' ),
		);
	}

	/**
	 * Whether another app's or a bot's message runs the recipe too, as Zapier asks it. No by default.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function bot_messages_field() {
		return array(
			'option_code'           => 'SLACK_BOT_MESSAGES',
			'label'                 => esc_html_x( 'Include messages from bots', 'Slack', 'uncanny-automator' ),
			'description'           => esc_html_x( "Messages from Automator's own bot never run a recipe.", 'Slack', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'default_value'         => 'no',
			'supports_custom_value' => false,
			'options'               => array(
				array(
					'text'  => esc_html_x( 'No', 'Slack', 'uncanny-automator' ),
					'value' => 'no',
				),
				array(
					'text'  => esc_html_x( 'Yes', 'Slack', 'uncanny-automator' ),
					'value' => 'yes',
				),
			),
		);
	}

	/**
	 * The keywords a message must hold one of, any letter case, comma-separated.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function keywords_field() {
		return array(
			'option_code'           => 'SLACK_KEYWORDS',
			'label'                 => esc_html_x( 'Keywords', 'Slack', 'uncanny-automator' ),
			'description'           => esc_html_x( 'Separate keywords with commas. A message with any of them runs the recipe, in any letter case.', 'Slack', 'uncanny-automator' ),
			'input_type'            => 'text',
			'required'              => false,
			'supports_custom_value' => false,
			'supports_tokens'       => false,
		);
	}

	/**
	 * The people a message must mention one of.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function mentions_field() {
		return array(
			'option_code'              => 'SLACK_MENTIONS',
			'label'                    => esc_html_x( 'Mentions', 'Slack', 'uncanny-automator' ),
			'description'              => esc_html_x( 'A message that mentions any of these people runs the recipe.', 'Slack', 'uncanny-automator' ),
			'input_type'               => 'select',
			'required'                 => false,
			'supports_multiple_values' => true,
			'supports_custom_value'    => false,
			'options'                  => array(),
			'remote_data'              => $this->remote_data_load_config( 'members_strict' ),
		);
	}

	/**
	 * The channels a trigger may watch, by id; a channel the trigger being
	 * edited saved, and the list no longer holds, stays offered under its
	 * saved name.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_channels_strict( $request ): array {
		try {
			$options = array();
			foreach ( $this->get_trigger_channels() as $channel ) {
				$options[] = array(
					'text'  => $this->channel_label( $channel ),
					'value' => $channel['id'],
				);
			}

			$saved = $this->saved_option( $request, 'SLACKCHANNEL', array_column( $options, 'value' ) );
			if ( null !== $saved ) {
				$options[] = $saved;
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The workspace's people a trigger may wait for a mention of: each
	 * person who is not a bot and not deactivated, by Slack user id.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_members_strict( $request ): array {
		unset( $request );

		try {
			$options = array();
			foreach ( $this->get_slack_members() as $member ) {
				$id = is_string( $member['id'] ?? null ) ? $member['id'] : '';
				if ( '' === $id || ! empty( $member['is_bot'] ) || ! empty( $member['deleted'] ) ) {
					continue;
				}
				$name      = is_string( $member['real_name'] ?? null ) && '' !== $member['real_name'] ? $member['real_name'] : (string) ( $member['name'] ?? $id );
				$options[] = array(
					'text'  => $name,
					'value' => $id,
				);
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The workspace's people, kept five minutes for the connection they were read on. An empty answer is never kept.
	 *
	 * @since 8.3.0
	 *
	 * @return array[]
	 * @throws Exception When Slack can't be read.
	 */
	private function get_slack_members() {
		$owner  = $this->list_owner();
		$cached = get_transient( self::MEMBERS_KEY );
		if ( is_array( $cached ) && ( $cached['owner'] ?? null ) === $owner && is_array( $cached['members'] ?? null ) ) {
			return $cached['members'];
		}

		$members = $this->api->get_members();

		if ( empty( $members ) ) {
			delete_transient( self::MEMBERS_KEY );

			return $members;
		}

		set_transient(
			self::MEMBERS_KEY,
			array(
				'owner'   => $owner,
				'members' => $members,
			),
			5 * MINUTE_IN_SECONDS
		);

		return $members;
	}

	/**
	 * Which sign-in a list was read through: the platform connection, else the `/v2` workspace.
	 *
	 * @return string
	 */
	private function list_owner() {
		$connection = $this->route()->connection();
		if ( null !== $connection ) {
			return 'v3:' . $connection->connection_id();
		}

		$account = $this->get_account_info();

		return 'v2:' . (string) ( $account['id'] ?? '' );
	}

	/**
	 * The value the item being edited saved in `$field`, when the list doesn't hold it, under its saved name.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request|null $request The remote-data request.
	 * @param string                                                                         $field   The field.
	 * @param string[]                                                                       $listed  The values already offered.
	 *
	 * @return array{text: string, value: string}|null
	 */
	private function saved_option( $request, $field, array $listed ) {
		$item = null !== $request ? $request->get_item_id() : 0;
		if ( 0 === $item ) {
			return null;
		}

		$id = (string) get_post_meta( $item, $field, true );
		if ( '' === $id || in_array( $id, $listed, true ) ) {
			return null;
		}

		$name = sanitize_text_field( (string) get_post_meta( $item, $field . '_readable', true ) );

		return array(
			'text'  => '' !== $name ? $name : $id,
			'value' => $id,
		);
	}

	/**
	 * A mention-or-keyword trigger's keywords: split on commas and line breaks, trimmed, in lower case, each once.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $value The field's saved value.
	 *
	 * @return string[]
	 */
	public static function keywords_of( $value ) {
		if ( ! is_string( $value ) ) {
			return array();
		}

		$keywords = array();
		foreach ( preg_split( '/[,\r\n]+/', $value ) as $keyword ) {
			$keyword = trim( $keyword );
			if ( '' === $keyword ) {
				continue;
			}

			$keyword = self::fold_case( $keyword );
			if ( '' !== $keyword ) {
				$keywords[ $keyword ] = $keyword;
			}
		}

		return array_values( $keywords );
	}

	/**
	 * Lower-case a UTF-8 string the one way keywords are stored and messages are matched.
	 *
	 * Uses mbstring when the server has it. Without it, falls back to {@see self::fold_case_without_mbstring()}.
	 *
	 * @since 8.3.0
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	public static function fold_case( $text ) {
		if ( function_exists( 'mb_strtolower' ) ) {
			return mb_strtolower( $text, 'UTF-8' );
		}

		return self::fold_case_without_mbstring( $text );
	}

	/**
	 * Lower-case a UTF-8 string without mbstring: ASCII, Latin-1, Latin Extended-A, Greek and Cyrillic.
	 *
	 * Text that is not valid UTF-8 only has its ASCII letters folded.
	 *
	 * @since 8.3.0
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	public static function fold_case_without_mbstring( $text ) {
		$text   = strtr( $text, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz' );
		$folded = preg_replace_callback(
			'/[\x{80}-\x{10FFFF}]/u',
			static function ( $matches ) {
				$point = self::code_point( $matches[0] );
				if ( 0x130 === $point ) {
					// Latin capital I with dot above: mbstring gives an i and a combining dot.
					return "i\xCC\x87";
				}

				$lower = self::lower_code_point( $point );

				return $lower === $point ? $matches[0] : self::utf8_of( $lower );
			},
			$text
		);

		return is_string( $folded ) ? $folded : $text;
	}

	/**
	 * The code point of one UTF-8 character.
	 *
	 * @since 8.3.0
	 *
	 * @param string $character One character.
	 *
	 * @return int
	 */
	private static function code_point( $character ) {
		$bytes = array_values( unpack( 'C*', $character ) );
		$count = count( $bytes );
		if ( 1 === $count ) {
			return $bytes[0];
		}

		$point = $bytes[0] & ( 0x7F >> $count );
		for ( $i = 1; $i < $count; $i++ ) {
			$point = ( $point << 6 ) | ( $bytes[ $i ] & 0x3F );
		}

		return $point;
	}

	/**
	 * The UTF-8 character of one code point (below U+10000 here: the folded blocks are all in the first plane).
	 *
	 * @since 8.3.0
	 *
	 * @param int $point The code point.
	 *
	 * @return string
	 */
	private static function utf8_of( $point ) {
		if ( $point < 0x80 ) {
			return chr( $point );
		}

		if ( $point < 0x800 ) {
			return chr( 0xC0 | ( $point >> 6 ) ) . chr( 0x80 | ( $point & 0x3F ) );
		}

		return chr( 0xE0 | ( $point >> 12 ) ) . chr( 0x80 | ( ( $point >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $point & 0x3F ) );
	}

	/**
	 * The lower-case code point of an upper-case one, or the same code point.
	 *
	 * @since 8.3.0
	 *
	 * @param int $point The code point.
	 *
	 * @return int
	 */
	private static function lower_code_point( $point ) {
		if ( ( $point >= 0xC0 && $point <= 0xDE && 0xD7 !== $point ) || ( $point >= 0x391 && $point <= 0x3A9 && 0x3A2 !== $point ) || ( $point >= 0x410 && $point <= 0x42F ) ) {
			return $point + 32;
		}

		if ( $point >= 0x400 && $point <= 0x40F ) {
			return $point + 80;
		}

		if ( 0x178 === $point ) {
			return 0xFF;
		}

		$paired = ( $point >= 0x100 && $point <= 0x137 && 0x130 !== $point ) || ( $point >= 0x14A && $point <= 0x177 );
		if ( $paired && 0 === $point % 2 ) {
			return $point + 1;
		}

		$offset_paired = ( $point >= 0x139 && $point <= 0x148 ) || ( $point >= 0x179 && $point <= 0x17E );
		if ( $offset_paired && 1 === $point % 2 ) {
			return $point + 1;
		}

		return $point;
	}

	/**
	 * A mention-or-keyword trigger's people: the Slack user ids its field saved, each once.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $value The field's saved value: a list, or the JSON list the builder stores.
	 *
	 * @return string[]
	 */
	public static function mentions_of( $value ) {
		if ( is_string( $value ) && 0 === strpos( trim( $value ), '[' ) ) {
			$value = json_decode( $value, true );
		}
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		$people = array();
		foreach ( is_array( $value ) ? $value : array() as $person ) {
			$person = is_string( $person ) ? trim( $person ) : '';
			if ( '' !== $person && '-1' !== $person ) {
				$people[ $person ] = $person;
			}
		}

		return array_values( $people );
	}

	/**
	 * Whether a delivered event came on the connection the site uses now: its
	 * hook's third argument, the delivery's outer `connection_id`. The fanout
	 * checks it when the event is dispatched; a trigger checks it again when it
	 * validates, so an event queued for a workspace the site has since replaced
	 * runs no recipe and fills no token in the new one.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function delivered_on_the_connection_in_use( $hook_args ) {
		$delivered = is_array( $hook_args ) && is_string( $hook_args[2] ?? null ) ? $hook_args[2] : '';
		if ( '' === $delivered ) {
			return false;
		}

		$in_use = $this->route()->connection();

		return null !== $in_use && $delivered === $in_use->connection_id();
	}

	/**
	 * Whether a delivered event is in the channel a trigger's Channel field names, byte for byte.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger The trigger, with its meta.
	 * @param mixed $event   The event the fanout passed.
	 *
	 * @return bool
	 */
	public function event_in_channel( $trigger, $event ) {
		$meta   = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$wanted = is_string( $meta['SLACKCHANNEL'] ?? null ) ? trim( $meta['SLACKCHANNEL'] ) : '';

		return is_array( $event ) && '' !== $wanted && ( $event['channel_id'] ?? null ) === $wanted;
	}

	/**
	 * Whether a delivered message runs a message trigger: in its channel; a
	 * bot's message only when the trigger includes bots; and, for the
	 * mention-or-keyword trigger, a message that holds one of its keywords
	 * (any letter case) or mentions one of its people (`<@U…>`), as the
	 * platform's own filter reads it.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger The trigger, with its meta.
	 * @param mixed $event   The event the fanout passed.
	 * @param bool  $filters Whether the trigger filters by keywords and people.
	 *
	 * @return bool
	 */
	public function message_runs( $trigger, $event, $filters ) {
		if ( ! $this->event_in_channel( $trigger, $event ) ) {
			return false;
		}

		$meta = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		if ( true === ( $event['from_bot'] ?? false ) && 'yes' !== ( $meta['SLACK_BOT_MESSAGES'] ?? 'no' ) ) {
			return false;
		}

		if ( ! $filters ) {
			return true;
		}

		$text     = is_string( $event['text'] ?? null ) ? $event['text'] : '';
		$keywords = self::keywords_of( $meta['SLACK_KEYWORDS'] ?? '' );
		$mentions = self::mentions_of( $meta['SLACK_MENTIONS'] ?? '' );
		if ( array() === $keywords && array() === $mentions ) {
			return false;
		}

		foreach ( $mentions as $person ) {
			if ( 1 === preg_match( '/<@' . preg_quote( $person, '/' ) . '(?:\|[^>]*)?>/', $text ) ) {
				return true;
			}
		}

		$folded = self::fold_case( $text );
		foreach ( $keywords as $keyword ) {
			if ( false !== strpos( $folded, $keyword ) ) {
				return true;
			}
		}

		return false;
	}
}
