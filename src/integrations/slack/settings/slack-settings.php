<?php

namespace Uncanny_Automator\Integrations\Slack;

use Exception;
use Uncanny_Automator\App\Infrastructure\Connections\Owed_Work;
use Uncanny_Automator\App_Integrations\App_One_Login;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\App_Trigger_Settings;
use Uncanny_Automator\Settings\Google_Resource_Table;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;

/**
 * Class Slack_Settings
 *
 * Slack's settings page, top to bottom (the platform's
 * `app/Integrations/Slack/README.md`, "Slack's settings page"): the
 * workspace; Enable triggers, where the platform takes Slack's triggers; the
 * eight listening switches, while the triggers are on; the channel list, on a
 * site signed in on the platform, each channel shared with another company
 * said so and a Join button where the bot isn't in it; then the bot's name and
 * icon, as before.
 *
 * Two sign-ins. A site that still holds its `/v2` bot token, or that the
 * platform takes no Slack triggers for, keeps the `/v2` sign-in; on such a
 * site Enable triggers is the platform's own Slack sign-in (one approve screen
 * with every permission), since reading messages is a permission the `/v2`
 * sign-in never asked for, and a sign-in that comes back turns the switch on.
 * Connect on a site with neither signs in through the platform while it takes
 * Slack's triggers. A refused sign-in keeps whatever the site had, its `/v2`
 * connection included.
 *
 * @package Uncanny_Automator
 *
 * @property Slack_App_Helpers $helpers
 * @property Slack_Api_Caller  $api
 * @property Slack_Webhooks    $webhooks
 */
class Slack_Settings extends App_Integration_Settings {

	// Alerts and the connect button come from the older OAuth trait; each sign-in method is the one of the sign-in
	// the request started: the platform's own Slack sign-in, or the `/v2` one.
	use OAuth_App_Integration, OAuth_App_Integration_V3 {
		OAuth_App_Integration_V3::handle_oauth_init insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::process_oauth_authentication insteadof OAuth_App_Integration;
		OAuth_App_Integration::validate_vault_signature insteadof OAuth_App_Integration_V3;
		OAuth_App_Integration::handle_oauth_init as private legacy_oauth_init;
		OAuth_App_Integration::process_oauth_authentication as private legacy_oauth_authentication;
		OAuth_App_Integration_V3::handle_oauth_init as private platform_oauth_init;
		OAuth_App_Integration_V3::process_oauth_authentication as private platform_oauth_authentication;
	}
	use App_Trigger_Settings {
		App_Trigger_Settings::handle_toggle_triggers as private save_trigger_switch;
		App_Trigger_Settings::before_save_settings as private trigger_switch_save_checks;
	}
	use Google_Resource_Table;

	/**
	 * The save action of each listening switch.
	 */
	const LISTENING_ACTION = 'toggle_slack_listening';

	/**
	 * The transient that remembers, for the admin who started it, that a
	 * sign-in Enable triggers started turns the triggers on when it comes back.
	 * It holds the state that start sent, so only that start's return turns
	 * them on.
	 */
	const ENABLE_AFTER_SIGN_IN = 'automator_slack_enable_triggers_after_sign_in_';

	/**
	 * Whether the save running is Enable triggers' own, the one save that writes the switch.
	 *
	 * @var bool
	 */
	private $saving_switch = false;

	/**
	 * Whether the platform sign-in coming back is the one Enable triggers
	 * started: its state is the one the marker holds.
	 *
	 * @var bool
	 */
	private $enable_after_sign_in = false;

	/**
	 * What this sign-in's login is, once kept ({@see App_One_Login}): kept,
	 * ended by a disconnect of the login it replaced (the owner signs in
	 * again), or checked against the platform's list. '' outside a sign-in.
	 *
	 * @var string
	 */
	private $landed_as = '';

	/**
	 * The triggers' intent; built on first use, set by tests.
	 *
	 * @var Slack_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * What the site listens to; built on first use, set by tests.
	 *
	 * @var Slack_Listening|null
	 */
	private $listening = null;

	/**
	 * Returns what the live triggers watch, by client_target_key, as
	 * Slack_Trigger_Targets::collect_watched() does; set by tests.
	 *
	 * @var callable|null
	 */
	private $watched = null;

	/**
	 * The bot name
	 *
	 * @var string
	 */
	private $bot_name;

	/**
	 * The bot icon url
	 *
	 * @var string
	 */
	private $bot_icon;

	////////////////////////////////////////////////////////////
	// Required abstract method
	////////////////////////////////////////////////////////////

	/**
	 * Get formatted account information for connected user info display
	 *
	 * @return array
	 */
	protected function get_formatted_account_info() {
		$account = $this->helpers->get_account_info();
		return array(
			'avatar_type'    => 'text',
			'avatar_value'   => strtoupper( (string) substr( (string) $account['name'], 0, 1 ) ),
			'main_info'      => sprintf(
				// translators: %1$s The name of the Slack channel
				esc_html_x( '%1$s (workspace)', 'Slack', 'uncanny-automator' ),
				esc_html( $account['name'] )
			),
			'main_info_icon' => true,
			'additional'     => sprintf(
				// translators: 1. ID
				esc_html_x( 'ID: %1$s', 'Slack', 'uncanny-automator' ),
				$account['id']
			),
		);
	}

	////////////////////////////////////////////////////////////
	// Abstract methods
	////////////////////////////////////////////////////////////

	/**
	 * While the default `/v3` connection is revoked (Slack no longer accepts
	 * its workspace's token), the page is drawn disconnected, even while the
	 * site still holds its `/v2` token: it says Slack needs reconnecting and
	 * offers Connect, whose sign-in replaces the old one. The app itself stays
	 * connected, so its actions still reach `/v3` and say to reconnect.
	 *
	 * @return void
	 */
	public function set_properties() {
		if ( $this->is_connected && $this->helpers->route()->is_revoked() ) {
			$this->set_is_connected( false );
			$this->set_status( '' );
		}
	}

	/**
	 * Set additonal non-standard properties.
	 *
	 * @return void
	 */
	public function set_disconnected_properties() {
		$this->oauth_action       = 'slack_authorization_request';
		$this->show_connect_arrow = true;
	}

	/**
	 * Set connected properties.
	 *
	 * @return void
	 */
	public function set_connected_properties() {
		// Get bot name and icon from uap_options if set.
		$this->bot_name = $this->helpers->get_bot_name();
		$this->bot_icon = $this->helpers->get_bot_icon();

		// Set custom assets for our Bot Preview.
		$this->set_css( '/slack/settings/assets/style.css' );
		$this->set_js( '/slack/settings/assets/script.js' );
	}

	/**
	 * Register connected options.
	 *
	 * @return void
	 */
	public function register_connected_options() {
		$this->register_option( $this->helpers->get_const( 'BOT_NAME' ) );
		$this->register_option( $this->helpers->get_const( 'BOT_ICON' ) );
		$this->register_webhook_options();
	}

	/**
	 * Maybe filter OAuth args.
	 *
	 * @param array $args - The args to filter.
	 * @param array $data - The data from rest request.
	 *
	 * @return array $args
	 */
	protected function maybe_filter_oauth_args( $args, $data = array() ) {
		$args['api_ver'] = '2.0';
		// REVIEW : Why not set on server?
		$args['scope'] = implode(
			',',
			array(
				'channels:read',
				'groups:read',
				'channels:manage',
				'groups:write',
				'chat:write',
				'users:read',
				'chat:write.customize',
			)
		);

		return $args;
	}

	/**
	 * Validate integration credentials.
	 *
	 * @param array $credentials - payload from the OAuth response.
	 *
	 * @return array
	 */
	public function validate_integration_credentials( $credentials ) {
		// Empty checks already happen in abstract, overriding here to omit standard vault signature check.

		// Recursively convert the array into an object.
		$credentials = json_decode( wp_json_encode( $credentials ) );
		return $credentials;
	}

	////////////////////////////////////////////////////////////
	// Sign-in
	////////////////////////////////////////////////////////////

	/**
	 * Connect signs in through the platform's own Slack sign-in on a site that
	 * holds no `/v2` token, while the platform takes Slack's triggers;
	 * otherwise through the `/v2` sign-in, as before.
	 *
	 * @since 8.3.0
	 *
	 * @param array $data    The posted data.
	 * @param mixed $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the sign-in can't start.
	 */
	protected function handle_oauth_init( $data, $manager ) {
		// A Connect start supersedes an Enable triggers start: its sign-in leaves the triggers off.
		delete_transient( $this->enable_after_sign_in_key() );

		if ( $this->signs_in_through_platform() ) {
			return $this->platform_oauth_init( $data, $manager );
		}

		// A platform start left pending (an Enable triggers or Connect never finished) would claim
		// this sign-in's return ({@see process_oauth_authentication()}): the `/v2` start supersedes it.
		delete_transient( $this->v3_state_transient_key( $this->get_v3_oauth_slug() ) );

		return $this->legacy_oauth_init( $data, $manager );
	}

	/**
	 * Whether Connect signs in through the platform: always while the site's
	 * `slack` row is revoked; otherwise with no `/v2` token, while the
	 * platform takes Slack's triggers (the cached listing, read again at most
	 * once every five minutes while it does not show them).
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	private function signs_in_through_platform() {
		$route = $this->helpers->route();

		// Only the platform's sign-in restores a workspace Slack refused there: the /v2 token is refused too.
		if ( $route->is_revoked() ) {
			return true;
		}

		if ( $route->has_local_token() ) {
			return false;
		}

		$intent = $this->trigger_intent();
		$intent->refresh_availability();

		return $intent->available();
	}

	/**
	 * The OAuth return: the platform sign-in's while the state its start left
	 * for this admin is pending, else the `/v2` sign-in's. Each path verifies
	 * its own return. A platform sign-in that came back refused (cancelled, an
	 * Enterprise Grid organization, a permission left out, or Slack's own
	 * error) is told in the plugin's words
	 * and changes nothing the site holds; it no longer turns the triggers on.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the return cannot be stored.
	 */
	public function process_oauth_authentication( $manager ) {
		$pending = (string) get_transient( $this->v3_state_transient_key( $this->get_v3_oauth_slug() ) );
		if ( '' === $pending ) {
			return $this->legacy_oauth_authentication( $manager );
		}

		// The marker counts only for the start that set it: the pending state, which the return must
		// then verify. It is used up only once verified ({@see after_v3_oauth_connected()}): a return
		// that fails its check leaves it for its own. A refused return uses up the pending state, so
		// the marker can match no later return.
		$marker = get_transient( $this->enable_after_sign_in_key() );

		$this->enable_after_sign_in = is_string( $marker ) && '' !== $marker && hash_equals( $pending, $marker );

		try {
			return $this->platform_oauth_authentication( $manager );
		} finally {
			$this->enable_after_sign_in = false;
			$this->landed_as            = '';
		}
	}

	/**
	 * The platform sign-in's row is stored the way one Slack login per site
	 * needs (the lead, 2026-12-02): under Slack's lock, never while a DELETE
	 * for an earlier login is being sent, then the login that landed is kept
	 * and every other one ended once ({@see Slack_One_Login}). A store that
	 * can't take the lock, or that left no row of the connection to keep,
	 * ends nothing, and the owner is asked to connect again.
	 *
	 * @since 8.3.0
	 *
	 * @param string   $connection_id The connection that landed.
	 * @param callable $store         The sign-in's store of its row.
	 *
	 * @return void
	 * @throws Exception When the lock can't be taken, or the row isn't stored: nothing is ended.
	 */
	protected function store_v3_oauth_connection( $connection_id, callable $store ) {
		try {
			$this->landed_as = Slack_One_Login::keeper()->keep( (string) $connection_id, $store );
		} catch ( \RuntimeException $e ) {
			$message = esc_html_x( "Automator couldn't save this Slack connection. Connect Slack again.", 'Slack', 'uncanny-automator' );
			$this->register_oauth_error_alert( $message );
			throw new Exception( esc_html( $message ) );
		}
	}

	/**
	 * The connected alert, unless the workspace has to be connected again (a `/v2` sign-in is never asked).
	 *
	 * @param array $credentials Unused.
	 *
	 * @return void
	 */
	public function register_oauth_success_alert( $credentials = array() ) {
		// A `/v2` sign-in never meets the platform's keeper, so `landed_as` stays '' and it is connected.
		if ( '' !== $this->landed_as && App_One_Login::KEPT !== $this->landed_as ) {
			return;
		}

		$this->register_alert( $this->get_connected_alert() );
	}

	/**
	 * The platform sign-in stored the site's `slack` row. The lists the site
	 * read through `/v2` are forgotten, connection sync brings the workspace's
	 * name and id, the triggers' intent is brought to the switch, and a
	 * sign-in Enable triggers started turns the triggers on, unless the
	 * platform refuses them (then the switch stays off and says why). When the
	 * Disconnect of an earlier login ended the workspace that came back, the
	 * owner is asked, once, to connect again; while the platform's list hasn't
	 * said, the page says the workspace is being checked, and the triggers
	 * wait for the check ({@see store_v3_oauth_connection()}, {@see check_pending_sign_in()}).
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug        The app's platform slug.
	 * @param string $identity_id The workspace's identity id.
	 *
	 * @return void
	 */
	protected function after_v3_oauth_connected( $slug, $identity_id ) {
		unset( $slug, $identity_id );

		if ( App_One_Login::SIGN_IN_AGAIN === $this->landed_as ) {
			// Said once, instead of the connected alert; the triggers wait for the sign-in that holds.
			$this->register_oauth_error_alert( $this->sign_in_again_text() );
			return;
		}

		if ( App_One_Login::CHECKING === $this->landed_as ) {
			// The settings page checks again on each load ({@see check_pending_sign_in()}).
			return;
		}

		$intent = $this->on_workspace_connected();

		if ( ! $this->enable_after_sign_in ) {
			return;
		}

		// Verified: the return of Enable triggers' own start. Used up, then acted on.
		delete_transient( $this->enable_after_sign_in_key() );

		try {
			$intent->turn_on();
			automator_update_option( $this->webhooks->get_webhooks_enabled_option_name(), true );
			$this->register_success_alert( $this->triggers_on_alert() );
		} catch ( Exception $e ) {
			$this->register_error_alert( $e->getMessage() );
		}
	}

	/**
	 * A workspace connected and kept: the lists the site read through `/v2`
	 * are forgotten, and the triggers' intent is brought to the switch.
	 *
	 * @since 8.3.0
	 *
	 * @return Slack_Trigger_Intent
	 */
	private function on_workspace_connected() {
		$this->helpers->forget_trigger_channels();
		$intent = $this->trigger_intent();
		$intent->on_connected();

		return $intent;
	}

	/**
	 * The sentence for a workspace a Disconnect ended while it was being connected.
	 *
	 * @since 8.3.0
	 *
	 * @return string Escaped.
	 */
	private function sign_in_again_text() {
		return esc_html_x( 'Slack disconnected this workspace while it was being connected. Connect Slack again.', 'Slack', 'uncanny-automator' );
	}

	/**
	 * The workspace a sign-in brought back while a Disconnect was sent to it
	 * is checked against the platform's list on each load of the page, until
	 * the list answers: held, the workspace counts as connected (the triggers'
	 * intent is brought to the switch); not held, the owner connects again;
	 * no answer, the page says it is still checking.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function check_pending_sign_in() {
		$state = Slack_One_Login::keeper()->check_pending();

		if ( App_One_Login::KEPT === $state ) {
			$this->on_workspace_connected();
			return;
		}

		if ( App_One_Login::SIGN_IN_AGAIN === $state ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Reconnection required', 'Slack', 'uncanny-automator' ),
					'content' => $this->sign_in_again_text(),
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		if ( App_One_Login::CHECKING === $state ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Checking your Slack connection', 'Slack', 'uncanny-automator' ),
					'content' => esc_html_x( "Automator is checking that Slack still holds this workspace. Reload this page in a minute. Slack triggers turn on once it's confirmed.", 'Slack', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
	}

	/**
	 * Enable triggers, toggled. On a site with no `slack` row (its owner still
	 * on the `/v2` sign-in) turning it on is the platform's Slack sign-in:
	 * nothing is saved, the browser goes to Slack's approve screen, and the
	 * sign-in that comes back turns the triggers on. Everything else is the
	 * shared switch's save.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the save, or the sign-in's start, is refused.
	 */
	public function handle_toggle_triggers( $response = array(), $data = array() ) {
		$posted = (bool) $this->get_data_option( $this->webhooks->get_webhooks_enabled_option_name(), $data );

		if ( $posted && ! $this->trigger_intent()->switch_on() && null === $this->trigger_intent()->connection() ) {
			delete_transient( $this->enable_after_sign_in_key() );
			$this->oauth_v3_started_state = '';
			$started                      = $this->platform_oauth_init( $data, null );

			// The marker holds the state this start sent, never the admin's latest one (a Connect
			// started meanwhile in another tab): only this start's return turns the triggers on.
			if ( '' !== $this->oauth_v3_started_state ) {
				set_transient( $this->enable_after_sign_in_key(), $this->oauth_v3_started_state, $this->oauth_v3_state_ttl_seconds );
			}

			return $started;
		}

		$this->saving_switch = true;
		try {
			return $this->save_trigger_switch( $response, $data );
		} finally {
			$this->saving_switch = false;
		}
	}

	/**
	 * The switch's save checks run for Enable triggers' own save alone: a
	 * save of the bot's name or icon never writes the switch, so a tab that
	 * still shows it off can't withdraw every target.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the switch's save is refused.
	 */
	protected function before_save_settings( $response = array(), $data = array() ) {
		if ( ! $this->saving_switch ) {
			return $response;
		}

		return $this->trigger_switch_save_checks( $response, $data );
	}

	/**
	 * The settings a general save writes: every registered one but the
	 * trigger switch, which Enable triggers saves on its own.
	 *
	 * @since 8.3.0
	 *
	 * @param array|null $data The posted data.
	 *
	 * @return array
	 */
	protected function validate_registered_options( $data = null ) {
		$options = parent::validate_registered_options( $data );
		unset( $options[ $this->webhooks->get_webhooks_enabled_option_name() ] );

		return $options;
	}

	/**
	 * The admin's own transient for a sign-in Enable triggers started.
	 *
	 * @return string
	 */
	private function enable_after_sign_in_key() {
		return self::ENABLE_AFTER_SIGN_IN . get_current_user_id();
	}

	////////////////////////////////////////////////////////////
	// Triggers
	////////////////////////////////////////////////////////////

	/**
	 * A save that turned the switch on reloads the page, which draws the
	 * listening switches and says so in the framework's success alert.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function triggers_on_alert() {
		return esc_html_x( 'Slack triggers are now enabled. Choose below what Automator listens to.', 'Slack', 'uncanny-automator' );
	}

	/**
	 * A listening switch, toggled: it is saved, the platform is sent the
	 * targets again while the triggers are on, and the page reloads to draw
	 * what each channel needs.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_toggle_slack_listening( $response = array(), $data = array() ) {
		$changed = false;
		foreach ( Slack_Listening::OPTIONS as $key => $option ) {
			if ( array_key_exists( $option, (array) $data ) ) {
				$changed = $this->listening()->set( $key, filter_var( $data[ $option ], FILTER_VALIDATE_BOOLEAN ) ) || $changed;
			}
		}

		if ( $changed ) {
			$this->trigger_intent()->on_recipe_changed();
			$this->register_success_alert( ( new Slack_Watch_Status() )->takes_a_while() );
		}

		$response['reload'] = true;

		return $response;
	}

	/**
	 * Join: the bot joins a public channel it isn't in, so Slack sends that channel's events.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_join_slack_channel( $response = array(), $data = array() ) {
		$channel = sanitize_text_field( (string) $this->maybe_get_posted_row_id( $data ) );

		try {
			if ( 1 !== preg_match( '/\A[CG][A-Z0-9]{2,31}\z/', $channel ) ) {
				throw new Exception( esc_html_x( "This channel isn't recognized. Refresh the channels, then try again.", 'Slack', 'uncanny-automator' ) );
			}
			$this->api->conversations_join( $channel );
			$this->helpers->forget_trigger_channels();
			$this->register_success_alert( esc_html_x( 'The bot joined the channel.', 'Slack', 'uncanny-automator' ) );
		} catch ( Exception $e ) {
			$this->register_error_alert( $e->getMessage(), esc_html_x( "The bot couldn't join the channel", 'Slack', 'uncanny-automator' ) );
		}

		$response['reload'] = true;

		return $response;
	}

	/**
	 * Refresh channels: the list is read again from Slack.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_refresh_slack_channels( $response = array(), $data = array() ) {
		unset( $data );
		$this->helpers->forget_trigger_channels();
		$response['reload'] = true;

		return $response;
	}

	/**
	 * A disconnect withdraws nothing itself: the platform's Disconnect
	 * (`DELETE /app/v1/connections/{id}`) clears the connection's
	 * subscriptions in the same save. A withdrawal first could succeed while
	 * the Disconnect then fails, leaving Slack connected with Enable triggers
	 * on and nothing subscribed.
	 *
	 * Once disconnected, the triggers' owed work is dropped (there is no
	 * connection left to send it on; a new sign-in sends the intent again),
	 * and what the site listened to and the lists it read are forgotten: the
	 * next sign-in starts over.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The current response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function after_disconnect( $response = array(), $data = array() ) {
		( new Owed_Work( 'slack_trigger_intent', 'automator_slack_trigger_intent' ) )->settle();
		foreach ( Slack_Listening::OPTIONS as $option ) {
			automator_delete_option( $option );
		}
		$this->helpers->forget_trigger_channels();

		return parent::after_disconnect( $response, $data );
	}

	/**
	 * What the live triggers watch, by client_target_key.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$collect = $this->watched ?? static function () {
			return ( new Slack_Trigger_Targets() )->collect_watched();
		};

		return $collect();
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Slack_Watch_Status
	 */
	protected function watched_target_words() {
		return new Slack_Watch_Status();
	}

	/**
	 * @since 8.3.0
	 *
	 * @param array $target The target, as collect_watched() gives it.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $target ) {
		return ( new Slack_Watch_Status() )->visible( $target['name'] );
	}

	/**
	 * Why a target can't be watched (an id the platform's bounds refuse, a
	 * switch its recipes need that is off, the workspace not read yet, the
	 * set's limit); otherwise what the platform's status says, or, while it
	 * reports none, what the last sync says.
	 *
	 * @since 8.3.0
	 *
	 * @param array                      $target The target, as collect_watched() gives it.
	 * @param Trigger_Target_Status|null $status The platform's status for it.
	 * @param array                      $last   The last sync's outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $target, $status, array $last ) {
		$words = new Slack_Watch_Status();
		if ( $target['refused'] ) {
			return $words->out_of_bounds();
		}
		if ( array() !== $target['needs'] ) {
			return $words->needs( $target['needs'], $target['kind'] );
		}
		if ( $target['no_workspace'] ) {
			return $words->no_workspace();
		}
		if ( $target['over_limit'] ) {
			return $words->over_limit();
		}
		if ( null !== $status ) {
			return $words->line( $status, $target['kind'] );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}

	/**
	 * @return Slack_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Slack_Trigger_Intent();
		}

		return $this->trigger_intent;
	}

	/**
	 * @return Slack_Listening
	 */
	private function listening() {
		if ( null === $this->listening ) {
			$this->listening = new Slack_Listening();
		}

		return $this->listening;
	}

	////////////////////////////////////////////////////////////
	// Abstract Templating methods
	////////////////////////////////////////////////////////////

	/**
	 * Output main disconnected content.
	 *
	 * @return void - Outputs the generated HTML.
	 */
	public function output_main_disconnected_content() {
		$this->output_revoked_notice();
		$this->output_one_login_refusal();

		// Output the standard disconnected header with description
		$this->output_disconnected_header(
			esc_html_x( 'Integrate your WordPress site directly with Slack. Send messages to Slack channels or users when users make a purchase, fill out a form, complete a course, or complete any combination of supported triggers.', 'Slack', 'uncanny-automator' )
		);

		// Output available recipe items.
		$this->output_available_items();
	}

	/**
	 * Output main connected content.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_one_login_refusal();

		// Enable triggers first: a long channel list must never push it out of sight (the lead).
		if ( $this->output_trigger_switch() ) {
			$this->output_listening();
		}

		$this->output_channel_list();

		$this->output_bot_setup();
		$this->output_panel_separator();
		// Output the single account message
		$this->alert_html(
			array(
				'type'    => 'info',
				'heading' => esc_html_x( 'Uncanny Automator only supports connecting to one Slack workspace.', 'Slack', 'uncanny-automator' ),
				'content' => esc_html_x( 'If you create recipes and then change the connected Slack workspace, your previous recipes may no longer work.', 'Slack', 'uncanny-automator' ),
			)
		);
	}

	////////////////////////////////////////////////////////////
	// Integration Templating methods
	////////////////////////////////////////////////////////////

	/**
	 * While the default `/v3` connection is revoked, why the page asks to connect again.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_revoked_notice() {
		if ( ! $this->helpers->route()->is_revoked() ) {
			return;
		}

		$this->alert_html(
			array(
				'type'    => 'warning',
				'heading' => esc_html_x( 'Reconnection required', 'Slack', 'uncanny-automator' ),
				'content' => esc_html_x( 'Slack no longer accepts the workspace this site was connected to. Connect Slack again to reconnect it.', 'Slack', 'uncanny-automator' ),
				'class'   => 'uap-spacing-bottom',
			)
		);
	}

	/**
	 * Each workspace this site signed in to before that the platform still
	 * holds, read from its row each time, so the warning goes once the row is
	 * gone ({@see Slack_One_Login}). Its Disconnect was sent once at the
	 * sign-in; the button sends it once more.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_one_login_refusal() {
		$this->check_pending_sign_in();

		$workspaces = Slack_One_Login::keeper()->still_connected();
		if ( array() === $workspaces ) {
			return;
		}

		foreach ( $workspaces as $workspace ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Another Slack workspace is still connected', 'Slack', 'uncanny-automator' ),
					'content' => $this->still_connected_text( $workspace['name'] ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$this->output_action_button(
			'disconnect_replaced_slack_workspaces',
			esc_html_x( 'Disconnect it', 'Slack', 'uncanny-automator' ),
			array(
				'color' => 'secondary',
				'class' => 'uap-spacing-bottom',
			)
		);
	}

	/**
	 * The warning's sentence for one workspace still connected.
	 *
	 * @since 8.3.0
	 *
	 * @param string $name The workspace's name, or ''.
	 *
	 * @return string Escaped.
	 */
	private function still_connected_text( $name ) {
		if ( '' === $name ) {
			return esc_html_x( "A Slack workspace this site signed in to earlier is still connected and couldn't be disconnected. Disconnect it to keep one Slack workspace.", 'Slack', 'uncanny-automator' );
		}

		/* translators: %s: The Slack workspace's name. */
		return sprintf( esc_html_x( "%s is still connected to this site and couldn't be disconnected. Disconnect it to keep one Slack workspace.", 'Slack', 'uncanny-automator' ), esc_html( $name ) );
	}

	/**
	 * Disconnect it: every workspace a newer sign-in replaced that the
	 * platform still holds is sent the platform's Disconnect once, under
	 * Slack's lock ({@see Slack_One_Login}). Only 200 and 404 end one; the
	 * page names any left.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_disconnect_replaced_slack_workspaces( $response = array(), $data = array() ) {
		unset( $data );

		if ( array() === Slack_One_Login::keeper()->end_replaced() ) {
			$this->register_success_alert( esc_html_x( 'The other Slack workspace was disconnected.', 'Slack', 'uncanny-automator' ) );
		} else {
			$this->register_error_alert( esc_html_x( "Slack couldn't disconnect the other workspace. Try again in a few minutes, or contact support.", 'Slack', 'uncanny-automator' ) );
		}

		$response['reload'] = true;

		return $response;
	}

	/**
	 * What the site listens to: the eight switches, each saved the moment it
	 * is toggled, and the workspace's line when its new-member trigger can't
	 * be watched. Drawn only while the triggers are on, on a site signed in on
	 * the platform.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_listening() {
		if ( ! $this->trigger_intent()->switch_on() || null === $this->trigger_intent()->connection() ) {
			return;
		}

		$words = new Slack_Watch_Status();

		$this->output_panel_subtitle( esc_html_x( 'What Automator listens to', 'Slack', 'uncanny-automator' ), 'uap-spacing-top' );

		$states = $this->listening()->states();
		foreach ( Slack_Listening::labels() as $key => $label ) {
			$this->output_setting_row(
				function () use ( $key, $label, $states ) {
					$this->output_switch(
						array(
							'id'               => Slack_Listening::OPTIONS[ $key ],
							'name'             => Slack_Listening::OPTIONS[ $key ],
							'label-on'         => $label,
							'label-off'        => $label,
							'checked'          => $states[ $key ],
							'data-save-action' => self::LISTENING_ACTION,
						)
					);
				}
			);
		}

		$this->output_workspace_line( $words );

		$this->alert_html(
			array(
				'type'    => 'info',
				'content' => $words->takes_a_while(),
				'class'   => 'uap-spacing-top uap-spacing-bottom',
			)
		);
	}

	/**
	 * The new-member trigger's line, when a live recipe has it and the workspace can't be watched as it is.
	 *
	 * @param Slack_Watch_Status $words Slack's words.
	 *
	 * @return void
	 */
	private function output_workspace_line( Slack_Watch_Status $words ) {
		unset( $words );

		foreach ( $this->trigger_item_states() as $state ) {
			if ( 'workspace' !== $state['kind'] ) {
				continue;
			}

			$lines = array_column( $state['lines'], 1 );
			$line  = array() !== $lines ? implode( ' ', $lines ) : $state['tooltip'];
			if ( '' !== $line ) {
				$this->alert_html(
					array(
						'type'    => 'warning',
						'content' => $line,
						'class'   => 'uap-spacing-top',
					)
				);
			}
		}
	}

	/**
	 * The channel list, on a site signed in on the platform: the channels a
	 * trigger can watch as a cohort of {@see Google_Resource_Table}, Refresh
	 * channels in its header.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_channel_list() {
		if ( null === $this->helpers->route()->connection() ) {
			return;
		}

		try {
			$channels = $this->helpers->get_trigger_channels();
		} catch ( Exception $e ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( "Automator couldn't read your Slack channels", 'Slack', 'uncanny-automator' ),
					'content' => esc_html( $e->getMessage() ),
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		$this->output_google_resource_cohort( $this->channel_cohort( $channels ) );
		$this->output_panel_separator();
	}

	/**
	 * The channels as a cohort: each one a row with its labels, the actions
	 * and triggers that use it and the recipes behind them; a channel the bot
	 * isn't in has Join, and says Slack sends nothing of it while a live
	 * trigger watches it.
	 *
	 * @since 8.3.0
	 *
	 * @param array[] $channels The channels a trigger can watch.
	 *
	 * @return array
	 */
	private function channel_cohort( array $channels ) {
		$words  = new Slack_Watch_Status();
		$states = $this->trigger_item_states();
		$items  = array();

		foreach ( $channels as $channel ) {
			$id   = (string) $channel['id'];
			$item = array(
				'id'   => $id,
				'name' => $words->visible( '#' . $channel['name'] ),
			);

			$kinds = array();
			if ( ! empty( $channel['is_private'] ) ) {
				$kinds[] = esc_html_x( 'Private', 'Slack', 'uncanny-automator' );
			}
			if ( ! empty( $channel['is_ext_shared'] ) ) {
				$kinds[] = esc_html_x( 'Shared with another company', 'Slack', 'uncanny-automator' );
			}
			if ( array() !== $kinds ) {
				$item['kind'] = implode( ' · ', $kinds );
			}

			if ( empty( $channel['is_member'] ) ) {
				$item['button'] = true;
				if ( isset( $states[ $id ] ) && array() !== $states[ $id ]['recipes'] ) {
					$item['note']      = $words->not_member();
					$item['attention'] = true;
				}
			}

			$items[] = $item;
		}

		return array(
			'id'          => 'channels',
			'title'       => esc_html_x( 'Channels', 'Slack', 'uncanny-automator' ),
			'description' => esc_html_x( 'Every public channel, and the private channels the bot is in. Slack sends events only from channels the bot is in.', 'Slack', 'uncanny-automator' ),
			'column'      => esc_html_x( 'Channel', 'Slack', 'uncanny-automator' ),
			'icon'        => 'SLACK',
			'items'       => $this->google_resource_items(
				$items,
				$states,
				static function ( array $state ) {
					return 'workspace' !== $state['kind'];
				}
			),
			'actions'     => array(
				'SLACKSENDMESSAGE'      => array(
					'label' => esc_html_x( 'Send a message', 'Slack', 'uncanny-automator' ),
					'meta'  => 'SLACKCHANNEL',
				),
				'SLACKADDUSERTOCHANNEL' => array(
					'label' => esc_html_x( 'Add people', 'Slack', 'uncanny-automator' ),
					'meta'  => 'SLACKCHANNEL',
				),
			),
			'triggers'    => $this->triggers_offered(),
			'button'      => array(
				'action' => 'join_slack_channel',
				'label'  => esc_html_x( 'Join', 'Slack', 'uncanny-automator' ),
			),
			'buttons'     => function () {
				$this->output_action_button(
					'refresh_slack_channels',
					esc_html_x( 'Refresh channels', 'Slack', 'uncanny-automator' ),
					array(
						'color' => 'secondary',
						'icon'  => 'rotate',
					)
				);
			},
			'empty'       => array(
				'type'    => 'warning',
				'heading' => esc_html_x( 'No channels found.', 'Slack', 'uncanny-automator' ),
				'content' => esc_html_x( 'Add the bot to a channel in Slack, then refresh the list.', 'Slack', 'uncanny-automator' ),
			),
			'sentences'   => array(
				'revoked' => $words->revoked_all( 'channel' ),
			),
		);
	}

	/**
	 * Output the bot setup.
	 *
	 * @return void - Outputs the generated HTML.
	 */
	public function output_bot_setup() {
		?>
		<div class="uap-slack-fields">
			<div class="uap-slack-fields-left">
				<?php
				// Output Bot fields.
				$this->output_bot_fields();
				?>
			</div><!-- .uap-slack-fields-left -->
			<div class="uap-slack-fields-right">
				<?php
				// Output Bot preview.
				$this->output_bot_preview();
				?>
			</div><!-- .uap-slack-fields-right -->
		</div>
		<?php
	}

	/**
	 * Output the bot fields.
	 *
	 * @return void
	 */
	public function output_bot_fields() {
		$this->output_panel_subtitle(
			esc_html_x( 'Bot setup', 'Slack', 'uncanny-automator' )
		);

		$this->text_input_html(
			array(
				'id'    => 'uap_automator_slack_api_bot_name',
				'value' => $this->bot_name,
				'label' => esc_html_x( 'Bot name', 'Slack', 'uncanny-automator' ),
				'class' => 'uap-spacing-top',
			)
		);
		$this->text_input_html(
			array(
				'id'          => 'uap_automator_alck_api_bot_icon',
				'value'       => $this->bot_icon,
				'label'       => esc_html_x( 'Bot icon', 'Slack', 'uncanny-automator' ),
				'helper'      => esc_html_x( 'The bot icon should be a minimum of 512x512 pixels, but no larger than 1024x1024 pixels.', 'Slack', 'uncanny-automator' ),
				'placeholder' => esc_html_x( 'https://...', 'Slack', 'uncanny-automator' ),
				'class'       => 'uap-spacing-top',
			)
		);
	}

	/**
	 * Output the bot preview.
	 *
	 * @return void - Outputs the generated HTML.
	*/
	public function output_bot_preview() {

		// Get name or use default.
		$bot_name = ! empty( $this->bot_name )
			? $this->bot_name
			: 'Uncanny Automator';

		// The Slack icon. This is a preview, and it's not really the icon Automator sends to Slack
		// The one sent is bigger (this is 80x80, the one sent is 1024x1024)
		$default_icon = plugins_url( 'assets/slack-avatar-2x.png', __FILE__ );

		// Get icon or use default.
		$bot_icon = ! empty( $this->bot_icon )
			? $this->bot_icon
			: $default_icon;

		// Output subtitle.
		$this->output_panel_subtitle(
			esc_html_x( 'Preview', 'Slack', 'uncanny-automator' )
		);

		// Add wrapper for the preview generator.
		echo '<div id="uap-slack-preview-generator" data-icon="' . esc_url( $default_icon ) . '">';

		// Output the light and dark mode previews.
		$this->output_preview_html( 'light', $bot_name, $bot_icon );
		$this->output_preview_html( 'dark', $bot_name, $bot_icon );

		// Close the preview generator wrapper.
		echo '</div>';
	}

	/**
	 * Generate the preview HTML for a specific mode.
	 *
	 * @param string $mode The preview mode ('light' or 'dark').
	 * @param string $bot_name The bot name.
	 * @param string $bot_icon The bot icon.
	 *
	 * @return void - Outputs the generated HTML.
	 */
	private function output_preview_html( $mode, $bot_name, $bot_icon ) {
		$is_dark    = 'dark' === $mode;
		$mode_class = $is_dark ? ' uap-slack-preview--dark' : '';
		$icon_id    = sprintf( 'uap-slack-preview-%s-icon', $mode );
		$name_id    = sprintf( 'uap-slack-preview-%s-name', $mode );

		?>
		<div class="uap-slack-preview<?php echo esc_attr( $mode_class ); ?> uap-spacing-top">
			<div class="uap-slack-preview-avatar">
				<img src="<?php echo esc_url( $bot_icon ); ?>" id="<?php echo esc_attr( $icon_id ); ?>">
			</div>
			<div class="uap-slack-preview-details">
				<span class="uap-slack-preview-details__name" id="<?php echo esc_attr( $name_id ); ?>">
					<?php echo esc_html( $bot_name ); ?>
				</span>
				<span class="uap-slack-preview-details__tag">
					<?php echo esc_html_x( 'APP', 'Slack', 'uncanny-automator' ); ?>
				</span>
				<span class="uap-slack-preview-details__date">
					<?php echo esc_attr( date_i18n( 'g:i A' ) ); ?>
				</span>
			</div>
			<div class="uap-slack-preview-body">
				<?php echo esc_html_x( 'Hello, world!', 'Slack', 'uncanny-automator' ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * After save settings.
	 *
	 * @param array $response The response array.
	 * @param array $options The options array.
	 *
	 * @return array
	 */
	protected function after_save_settings( $response = array(), $options = array() ) {
		// Add success message to response.
		$response['alert'] = $this->get_success_alert(
			esc_html_x( 'Slack settings updated', 'Slack', 'uncanny-automator' ),
		);
		return $response;
	}
}