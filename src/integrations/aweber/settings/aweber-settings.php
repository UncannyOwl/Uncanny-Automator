<?php
/**
 * Creates the settings page
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\Aweber;

use Exception;
use Uncanny_Automator\App\Infrastructure\Connections\Owed_Work;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\App_One_Login;
use Uncanny_Automator\App_Integrations\Trigger_Item_State;
use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\App_Trigger_Settings;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;
use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * Aweber_Settings
 *
 * The connected panel holds the login a newer sign-in replaced (with a button
 * that disconnects it), Enable triggers (off by default), what the trigger
 * says of the AWeber account, and the webhook URL the owner pastes into
 * AWeber, which has no API that sets where it posts (Automator-Platform
 * `app/Integrations/AWeber/README.md`, "The front door").
 *
 * Two sign-ins. AWeber posts webhooks only for a grant made after they were
 * switched on for our app, so nothing takes the `/v2` tokens over: a site that
 * still holds them keeps the `/v2` sign-in, and on such a site Enable triggers
 * is the platform's own AWeber sign-in; a sign-in that comes back turns the
 * switch on. Connect on a site with neither signs in through the platform
 * while it takes AWeber's triggers, and whenever the `aweber` row is revoked.
 * A refused sign-in keeps whatever the site had, its `/v2` sign-in included.
 *
 * @property Aweber_App_Helpers $helpers
 * @property Aweber_Api_Caller  $api
 * @property Aweber_Webhooks    $webhooks
 */
class Aweber_Settings extends App_Integration_Settings {

	// Alerts and the connect button come from the older OAuth trait; each sign-in method is the one of the sign-in
	// the request started: the platform's own AWeber sign-in, or the `/v2` one.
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
	}

	/**
	 * The transient that remembers, for the admin who started it, that a
	 * sign-in Enable triggers started turns the triggers on when it comes back.
	 * It holds the state that start sent, so only that start's return turns
	 * them on.
	 */
	const ENABLE_AFTER_SIGN_IN = 'automator_aweber_enable_triggers_after_sign_in_';

	/**
	 * The option that keeps a verified Enable triggers opt-in for the connection it is for, written before the login
	 * is kept: a login still being checked ({@see App_One_Login::CHECKING}) turns the triggers on when a check
	 * confirms it, whichever request confirms it first.
	 */
	const ENABLE_WHEN_CONFIRMED = 'automator_aweber_enable_triggers_when_confirmed';

	/**
	 * Whether the platform sign-in coming back is the one Enable triggers
	 * started: its state is the one the marker holds.
	 *
	 * @var bool
	 */
	private $enable_after_sign_in = false;

	/**
	 * What the platform sign-in that is being stored became ({@see App_One_Login}); '' outside one.
	 *
	 * @var string
	 */
	private $landed_as = '';

	/**
	 * The trigger intent; built on first use, set by tests.
	 *
	 * @var Aweber_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * Returns the watched targets; the live trigger's by default, set by tests.
	 *
	 * @var callable|null
	 */
	private $watched = null;

	/**
	 * The connection this request disconnects ({@see aweber_connection()}); false until read.
	 *
	 * @var \Uncanny_Automator\App\Infrastructure\Connections\Connection|null|false
	 */
	private $disconnect_target = false;

	/**
	 * Whether the OAuth return being read is the platform sign-in's; the `/v2` sign-in's alerts are its own.
	 *
	 * @var bool
	 */
	private $platform_return = false;

	/**
	 * The connection the platform sign-in being stored landed on; '' outside one.
	 *
	 * @var string
	 */
	private $landed_connection = '';

	////////////////////////////////////////////////////////////
	// Framework methods
	////////////////////////////////////////////////////////////

	/**
	 * The `/v2` sign-in's parameters. While the default `/v3` connection is revoked (AWeber no longer accepts its
	 * token), the page is drawn disconnected, even while the site still holds its `/v2` tokens: it says AWeber needs
	 * reconnecting and offers Connect, whose sign-in replaces the old one.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Map to AWeber's existing OAuth params.
		$this->oauth_action       = 'authorize';
		$this->redirect_param     = 'user_url';
		$this->show_connect_arrow = true;

		if ( $this->is_connected && $this->helpers->route()->is_revoked() ) {
			$this->set_is_connected( false );
			$this->set_status( '' );
		}
	}

	/**
	 * Validate integration credentials
	 * Maps AWeber's response format to framework expectations.
	 *
	 * @param array $credentials
	 *
	 * @return array
	 * @throws Exception
	 */
	protected function validate_integration_credentials( $credentials ) {

		// Validate required credential properties.
		$access_token  = $credentials['access_token'] ?? '';
		$refresh_token = $credentials['refresh_token'] ?? '';
		$expires_in    = $credentials['expires_in'] ?? '';

		if ( empty( $access_token ) || empty( $refresh_token ) || empty( $expires_in ) ) {
			throw new Exception( 'Missing or invalid credentials. Please reconnect your account.' );
		}

		// Return credentials with date_added for token expiration tracking.
		return array(
			'access_token'  => $access_token,
			'refresh_token' => $refresh_token,
			'expires_in'    => $expires_in,
			'date_added'    => time(),
		);
	}

	/**
	 * Account info after connection: on the platform, the account AWeber names (the connection's label, from
	 * connection sync); on `/v2`, a generic connected status.
	 *
	 * @return array
	 */
	protected function get_formatted_account_info() {
		$connection = $this->helpers->route()->connection();
		$label      = null !== $connection ? trim( (string) $connection->label() ) : '';

		if ( '' !== $label ) {
			return array(
				'avatar_type'  => 'text',
				'avatar_value' => strtoupper( substr( $label, 0, 1 ) ),
				'main_info'    => $label,
				'additional'   => esc_html_x( 'Connected', 'AWeber', 'uncanny-automator' ),
			);
		}

		return array(
			'avatar_type' => 'letter',
			'avatar_text' => 'A',
			'main_info'   => esc_html_x( 'AWeber account', 'AWeber', 'uncanny-automator' ),
			'additional'  => esc_html_x( 'Connected', 'AWeber', 'uncanny-automator' ),
		);
	}

	/**
	 * @return string
	 */
	protected function triggers_on_alert() {
		return esc_html_x( 'AWeber triggers are now enabled. Publish a recipe with an AWeber trigger, then come back to this page for the webhook URL to paste into AWeber.', 'AWeber', 'uncanny-automator' );
	}

	////////////////////////////////////////////////////////////
	// Sign-in
	////////////////////////////////////////////////////////////

	/**
	 * Connect signs in through the platform's own AWeber sign-in on a site that holds no `/v2` tokens, while the
	 * platform takes AWeber's triggers, and whenever the `aweber` row is revoked; otherwise through the `/v2`
	 * sign-in, as before.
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
	 * Whether Connect signs in through the platform: always while the site's `aweber` row is revoked; otherwise with
	 * no `/v2` tokens, while the platform takes AWeber's triggers (the cached listing, read again at most once every
	 * five minutes while it does not show them).
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	private function signs_in_through_platform() {
		$route = $this->helpers->route();

		// Only the platform's sign-in restores an account AWeber refused there: the /v2 token is refused too.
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
	 * The OAuth return: the platform sign-in's while the state its start left for this admin is pending, else the
	 * `/v2` sign-in's. Each path verifies its own return. A platform sign-in that came back refused is told in the
	 * plugin's words and changes nothing the site holds; it no longer turns the triggers on.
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

		// The marker counts only for the start that set it: the pending state, which the return must then verify.
		// It is used up only once verified ({@see after_v3_oauth_connected()}).
		$marker = get_transient( $this->enable_after_sign_in_key() );

		$this->enable_after_sign_in = is_string( $marker ) && '' !== $marker && hash_equals( $pending, $marker );
		$this->platform_return      = true;

		try {
			return $this->platform_oauth_authentication( $manager );
		} finally {
			$this->enable_after_sign_in = false;
			$this->platform_return      = false;
			$this->landed_as            = '';
			$this->landed_connection    = '';
		}
	}

	/**
	 * The platform sign-in's row is stored the way one AWeber login per site needs (the lead, 2026-12-02): under
	 * AWeber's lock, never while a DELETE for an earlier login is being sent, then the login that landed is kept and
	 * every other one ended once ({@see Aweber_One_Login}). A store that can't take the lock, or that left no row of
	 * the connection to keep, ends nothing, and the owner is asked to connect again.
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
		$this->landed_connection = (string) $connection_id;

		// A verified Enable triggers opt-in is kept for this connection before the login is: another request (a
		// settings load) may confirm the login the moment keep() marks it as being checked, and it finds it there.
		if ( $this->enable_after_sign_in ) {
			automator_update_option( self::ENABLE_WHEN_CONFIRMED, (string) $connection_id, false );
		}

		try {
			$this->landed_as = Aweber_One_Login::keeper()->keep( (string) $connection_id, $store );
		} catch ( \RuntimeException $e ) {
			automator_delete_option( self::ENABLE_WHEN_CONFIRMED );
			$message = esc_html_x( "Automator couldn't save this AWeber connection. Connect AWeber again.", 'AWeber', 'uncanny-automator' );
			$this->register_oauth_error_alert( $message );
			throw new Exception( esc_html( $message ) );
		}
	}

	/**
	 * The connected alert: always for the `/v2` sign-in, as before; for the platform sign-in, only for a login kept,
	 * never one being checked or to connect again.
	 *
	 * @param array $credentials Unused.
	 *
	 * @return void
	 */
	public function register_oauth_success_alert( $credentials = array() ) {
		if ( $this->platform_return && App_One_Login::KEPT !== $this->landed_as ) {
			return;
		}

		$this->register_alert( $this->get_connected_alert() );
	}

	/**
	 * The platform sign-in stored the site's `aweber` row: connection sync brings the account's name and uuid, the
	 * trigger's intent is brought to the switch, and a sign-in Enable triggers started turns the triggers on, unless
	 * the platform refuses them (then the switch stays off and says why). When the Disconnect of an earlier login
	 * ended the login that came back, the owner is asked, once, to connect again; while the platform's list hasn't
	 * said, the page says the login is being checked.
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug        The app's platform slug.
	 * @param string $identity_id The account's identity id.
	 *
	 * @return void
	 */
	protected function after_v3_oauth_connected( $slug, $identity_id ) {
		unset( $slug, $identity_id );

		if ( App_One_Login::SIGN_IN_AGAIN === $this->landed_as ) {
			// Said once, instead of the connected alert; the triggers wait for the sign-in that holds.
			automator_delete_option( self::ENABLE_WHEN_CONFIRMED );
			$this->register_oauth_error_alert( $this->sign_in_again_text() );
			return;
		}

		if ( App_One_Login::CHECKING === $this->landed_as ) {
			// The settings page checks again on each load ({@see check_pending_sign_in()}); an Enable triggers opt-in
			// waits for that check, stored for this connection before the login was kept.
			if ( $this->enable_after_sign_in ) {
				delete_transient( $this->enable_after_sign_in_key() );
			}
			return;
		}

		$intent = $this->trigger_intent();
		$intent->on_connected();

		if ( ! $this->enable_after_sign_in ) {
			return;
		}

		// Verified: the return of Enable triggers' own start. Used up, then acted on.
		delete_transient( $this->enable_after_sign_in_key() );
		automator_delete_option( self::ENABLE_WHEN_CONFIRMED );

		try {
			$intent->turn_on();
			automator_update_option( $this->webhooks->get_webhooks_enabled_option_name(), true );
			$this->register_success_alert( $this->triggers_on_alert() );
		} catch ( Exception $e ) {
			$this->register_error_alert( $e->getMessage() );
		}
	}

	/**
	 * The sentence for a login a Disconnect ended while it was being connected.
	 *
	 * @return string Escaped.
	 */
	private function sign_in_again_text() {
		return esc_html_x( 'AWeber disconnected this account while it was being connected. Connect AWeber again.', 'AWeber', 'uncanny-automator' );
	}

	/**
	 * The login a sign-in brought back while a Disconnect was sent to it is checked against the platform's list on
	 * each load of the page, until the list answers.
	 *
	 * @return void
	 */
	private function check_pending_sign_in() {
		$state = Aweber_One_Login::keeper()->check_pending();

		if ( App_One_Login::KEPT === $state ) {
			$this->trigger_intent()->on_connected();
			$this->turn_on_when_confirmed();
			return;
		}

		if ( App_One_Login::SIGN_IN_AGAIN === $state ) {
			automator_delete_option( self::ENABLE_WHEN_CONFIRMED );
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Reconnection required', 'AWeber', 'uncanny-automator' ),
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
					'heading' => esc_html_x( 'Checking your AWeber connection', 'AWeber', 'uncanny-automator' ),
					'content' => esc_html_x( "Automator is checking that AWeber still holds this account. Reload this page in a minute. AWeber triggers turn on once it's confirmed.", 'AWeber', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
	}

	/**
	 * The login a check just confirmed is the one an Enable triggers sign-in was waiting on: the triggers turn on, as
	 * the page said they would. An opt-in for another connection (a later sign-in replaced it) is dropped.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function turn_on_when_confirmed() {
		$waiting = (string) automator_get_option( self::ENABLE_WHEN_CONFIRMED, '', true );
		if ( '' === $waiting ) {
			return;
		}

		automator_delete_option( self::ENABLE_WHEN_CONFIRMED );

		$connection = $this->trigger_intent()->connection();
		if ( null === $connection || $waiting !== $connection->connection_id() ) {
			return;
		}

		try {
			$this->trigger_intent()->turn_on();
			automator_update_option( $this->webhooks->get_webhooks_enabled_option_name(), true );
			$this->alert_html(
				array(
					'type'    => 'success',
					'content' => $this->triggers_on_alert(),
					'class'   => 'uap-spacing-bottom',
				)
			);
		} catch ( Exception $e ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'content' => esc_html( $e->getMessage() ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
	}

	/**
	 * Enable triggers, toggled. On a site with no `aweber` row (its owner still on the `/v2` sign-in) turning it on
	 * is the platform's AWeber sign-in: nothing is saved, the browser goes to AWeber's approve screen, and the sign-in
	 * that comes back turns the triggers on. Everything else is the shared switch's save.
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

		return $this->save_trigger_switch( $response, $data );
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
	// Disconnect and Reconnect
	////////////////////////////////////////////////////////////

	/**
	 * End the platform connection through AWeber's own route (`DELETE /v3/aweber/connection`), which ends its
	 * subscriptions in the same save (Automator-Platform `AbstractDisconnectController`): nothing is withdrawn first,
	 * so a DELETE the platform refuses leaves the watched account watched while Enable triggers says on.
	 *
	 * @param array $response The response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the platform did not disconnect.
	 */
	protected function before_disconnect( $response = array(), $data = array() ) {
		$this->disconnect_v3_connection();

		return parent::before_disconnect( $response, $data );
	}

	/**
	 * `DELETE /v3/aweber/connection`, whenever the site holds a platform connection. A connection AWeber revoked since
	 * the page loaded is still the site's AWeber connection, which AWeber's route can no longer authenticate: it goes
	 * through the platform's generic Disconnect, so no row of it is left behind. Once this ran the framework's own
	 * disconnect ends nothing. Once per request: Reconnect reaches here twice.
	 *
	 * @return void
	 * @throws Exception When the platform did not disconnect, or the connection can't be read.
	 */
	private function disconnect_v3_connection() {
		if ( $this->v3_disconnect_settled ) {
			return;
		}

		$service = automator_disconnect_service();
		if ( null === $service ) {
			return;
		}

		$connection = $this->aweber_connection();
		if ( null !== $connection ) {
			$result = $service->disconnect_through( $connection->connection_id(), Aweber_Api_Caller::V3_ENDPOINT . '/connection' );
		} else {
			$revoked = $this->revoked_connection();
			if ( null === $revoked ) {
				// No connection of AWeber's own: nothing to end.
				$this->v3_disconnect_settled = true;
				return;
			}
			$result = $service->disconnect( $revoked->connection_id() );
		}

		if ( $result->is_failure() ) {
			throw new Exception(
				sprintf(
					/* translators: 1: app name, 2: HTTP status */
					esc_html_x( '%1$s could not be disconnected (HTTP %2$d). Please try again.', 'AWeber', 'uncanny-automator' ),
					esc_html( $this->get_name() ),
					absint( $result->http_status() )
				)
			);
		}

		$this->v3_disconnect_settled = true;
	}

	/**
	 * The site's default AWeber row when AWeber revoked it, read strictly.
	 *
	 * @return \Uncanny_Automator\App\Infrastructure\Connections\Connection|null
	 * @throws Exception When the registry can't be read.
	 */
	private function revoked_connection() {
		$registry = automator_connection_registry();
		if ( null === $registry ) {
			throw $this->unreadable();
		}

		$lookup = $registry->lookup_default( 'aweber' );
		if ( \Uncanny_Automator\App\Infrastructure\Connections\Default_Connection_Lookup::STATE_LOOKUP_FAILED === $lookup->state() ) {
			throw $this->unreadable();
		}

		return $lookup->revoked_connection();
	}

	/**
	 * The connection this request disconnects, read once, strictly, before anything in it changes: every later step
	 * acts on it alone. A store that can't be read would pass for no connection, and the local settings would go
	 * while the connection stays.
	 *
	 * @return \Uncanny_Automator\App\Infrastructure\Connections\Connection|null
	 * @throws Exception When the connection can't be read: nothing has changed, and the owner tries again.
	 */
	private function aweber_connection() {
		if ( false === $this->disconnect_target ) {
			try {
				$this->disconnect_target = $this->helpers->route()->strict_connection();
			} catch ( \RuntimeException $error ) {
				throw $this->unreadable();
			}
		}

		return $this->disconnect_target;
	}

	/**
	 * The refusal a disconnect stops with when its connection can't be read.
	 *
	 * @return Exception
	 */
	private function unreadable() {
		return new Exception(
			sprintf(
				/* translators: %s: app name */
				esc_html_x( '%s could not be disconnected: its connection could not be read. Nothing was changed. Please try again.', 'AWeber', 'uncanny-automator' ),
				esc_html( $this->get_name() )
			)
		);
	}

	/**
	 * Reconnect: end the connection through AWeber's own route first, as Disconnect does.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param object           $manager The settings manager.
	 *
	 * @return mixed
	 */
	public function process_rest_request( $request, $manager ) {
		if ( 'reconnect' === (string) $request->get_param( 'action' ) && $manager->check_rest_permissions( $request ) ) {
			$this->disconnect_v3_connection();
		}

		return parent::process_rest_request( $request, $manager );
	}

	/**
	 * Once disconnected, the trigger's owed work is dropped: there is no connection left to send it on, and a new
	 * sign-in sends the intent again.
	 *
	 * @param array $response The current response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function after_disconnect( $response = array(), $data = array() ) {
		( new Owed_Work( 'aweber_trigger_intent', 'automator_aweber_trigger_intent' ) )->settle();
		automator_delete_option( self::ENABLE_WHEN_CONFIRMED );

		return parent::after_disconnect( $response, $data );
	}

	////////////////////////////////////////////////////////////
	// What the trigger settings need from AWeber
	////////////////////////////////////////////////////////////

	/**
	 * Both targets of the account are one item: the account.
	 *
	 * @param array $target A watched target.
	 *
	 * @return string
	 */
	protected function watched_target_item( array $target ) {
		return 'account';
	}

	/**
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$collect = $this->watched ?? static function () {
			return ( new Aweber_Trigger_Targets() )->collect_watched();
		};

		return $collect();
	}

	/**
	 * @return Aweber_Watch_Status
	 */
	protected function watched_target_words() {
		return new Aweber_Watch_Status();
	}

	/**
	 * @param array $target A watched target.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $target ) {
		return esc_html_x( 'AWeber account', 'AWeber', 'uncanny-automator' );
	}

	/**
	 * @param array                      $target A watched target.
	 * @param Trigger_Target_Status|null $status What the platform said of it.
	 * @param array                      $last   The last outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $target, $status, array $last ) {
		$words = new Aweber_Watch_Status();

		if ( '' === (string) ( $target['account'] ?? '' ) ) {
			return $words->waiting_for_account();
		}
		if ( ! empty( $target['refused'] ) ) {
			return $words->out_of_bounds();
		}
		if ( null !== $status ) {
			return $words->line( $status );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}

	/**
	 * @return Aweber_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Aweber_Trigger_Intent();
		}

		return $this->trigger_intent;
	}

	////////////////////////////////////////////////////////////
	// Templating
	////////////////////////////////////////////////////////////

	/**
	 * Output main disconnected content.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		$this->output_revoked_notice();
		$this->output_one_login_refusal();

		// Output the standard disconnected integration header with subtitle and description.
		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to AWeber to streamline automations that incorporate list management, email marketing, customer profile, and activity on your WordPress site.', 'AWeber', 'uncanny-automator' )
		);

		// Automatically generated list of available triggers and actions scanned from Premium_Integration_Items trait.
		$this->output_available_items();
	}

	/**
	 * The connected panel: another login still connected, Enable triggers, what the trigger says of the account and
	 * the webhook URL to paste into AWeber, then the note on several accounts.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_one_login_refusal();

		if ( $this->output_trigger_switch() ) {
			$this->output_sign_in_again_notice();
			$this->output_publish_first_notice();
			$this->output_account_lines();
			$this->output_webhook_address();
		}

		?>
		<uo-alert type="info" heading="<?php echo esc_attr_x( 'Uncanny Automator supports connecting multiple AWeber accounts at a time.', 'AWeber', 'uncanny-automator' ); ?>" class="uap-spacing-top uap-spacing-bottom">
			<?php echo esc_html_x( 'Uncanny Automator helps you link many AWeber accounts at once. You can pick a different account for each action that needs account details. This gives you more choices and control.', 'AWeber', 'uncanny-automator' ); ?>
		</uo-alert>
		<?php
	}

	/**
	 * While the default `/v3` connection is revoked, why the page asks to connect again.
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
				'heading' => esc_html_x( 'Reconnection required', 'AWeber', 'uncanny-automator' ),
				'content' => esc_html_x( 'AWeber no longer accepts the account this site was connected to. Connect AWeber again to reconnect it.', 'AWeber', 'uncanny-automator' ),
				'class'   => 'uap-spacing-bottom',
			)
		);
	}

	/**
	 * On a site still on the `/v2` sign-in, what turning the triggers on does: AWeber sends webhooks only for a
	 * sign-in made after they were switched on, so it asks the owner to sign in to AWeber again.
	 *
	 * @return void
	 */
	private function output_sign_in_again_notice() {
		if ( null !== $this->trigger_intent()->connection() ) {
			return;
		}

		$this->alert_html(
			array(
				'content' => esc_html_x( "Turning on triggers asks you to sign in to AWeber again: AWeber sends new subscribers only to a sign-in made for triggers. Your AWeber actions keep working.", 'AWeber', 'uncanny-automator' ),
				'class'   => 'uap-spacing-top',
			)
		);
	}

	/**
	 * With the triggers on and no live AWeber trigger, the platform watches nothing yet and names no address: the
	 * owner publishes a recipe first, then the webhook URL shows here.
	 *
	 * @return void
	 */
	private function output_publish_first_notice() {
		$intent = $this->trigger_intent();
		if ( ! $intent->switch_on() || null === $intent->connection() || array() !== $this->watched_targets() ) {
			return;
		}

		$this->alert_html(
			array(
				'content' => esc_html_x( 'Publish a recipe with an AWeber trigger. The webhook URL to paste into AWeber then shows on this page.', 'AWeber', 'uncanny-automator' ),
				'class'   => 'uap-spacing-top',
			)
		);
	}

	/**
	 * Each login this site signed in to before that the platform still holds, read from its row each time, so the
	 * warning goes once the row is gone ({@see Aweber_One_Login}). Its Disconnect was sent once at the sign-in; the
	 * button sends it once more.
	 *
	 * @return void
	 */
	private function output_one_login_refusal() {
		$this->check_pending_sign_in();

		$logins = Aweber_One_Login::keeper()->still_connected();
		if ( array() === $logins ) {
			return;
		}

		foreach ( $logins as $login ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Another AWeber account is still connected', 'AWeber', 'uncanny-automator' ),
					'content' => $this->still_connected_text( $login['name'] ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$this->output_action_button(
			'disconnect_replaced_aweber_logins',
			esc_html_x( 'Disconnect it', 'AWeber', 'uncanny-automator' ),
			array(
				'color' => 'secondary',
				'class' => 'uap-spacing-bottom',
			)
		);
	}

	/**
	 * The warning's sentence for one login still connected.
	 *
	 * @param string $name The login's name, or ''.
	 *
	 * @return string Escaped.
	 */
	private function still_connected_text( $name ) {
		if ( '' === $name ) {
			return esc_html_x( "An AWeber account this site signed in to earlier is still connected and couldn't be disconnected. Disconnect it to keep one AWeber account.", 'AWeber', 'uncanny-automator' );
		}

		/* translators: %s: The AWeber account's name. */
		return sprintf( esc_html_x( "%s is still connected to this site and couldn't be disconnected. Disconnect it to keep one AWeber account.", 'AWeber', 'uncanny-automator' ), esc_html( $name ) );
	}

	/**
	 * Disconnect it: every login a newer sign-in replaced that the platform still holds is sent the platform's
	 * Disconnect once, under AWeber's lock ({@see Aweber_One_Login}). Only 200 and 404 end one; the page names any
	 * left.
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_disconnect_replaced_aweber_logins( $response = array(), $data = array() ) {
		unset( $data );

		if ( array() === Aweber_One_Login::keeper()->end_replaced() ) {
			$this->register_success_alert( esc_html_x( 'The other AWeber account was disconnected.', 'AWeber', 'uncanny-automator' ) );
		} else {
			$this->register_error_alert( esc_html_x( "AWeber couldn't disconnect the other account. Try again in a few minutes, or contact support.", 'AWeber', 'uncanny-automator' ) );
		}

		$response['reload'] = true;

		return $response;
	}

	/**
	 * With the triggers on, what they say of the account they watch: a notice for each state that needs the owner.
	 *
	 * @return void
	 */
	private function output_account_lines() {
		$states = array_filter(
			$this->trigger_item_states(),
			static function ( $state ) {
				return Trigger_Item_State::OFF !== $state['state'];
			}
		);

		foreach ( $states as $state ) {
			$lines = array_values( array_unique( array_column( $state['lines'], 1 ) ) );
			if ( array() === $lines ) {
				continue;
			}

			$this->alert_html(
				array(
					'type'    => 'warning',
					'content' => implode( ' ', $lines ),
					'class'   => 'uap-spacing-top',
				)
			);
		}
	}

	/**
	 * The webhook URL the owner pastes into AWeber's "Webhook URL" box, as the platform's status gives it: AWeber
	 * has no API that sets where it posts. Shown while the triggers are on and the platform names it.
	 *
	 * @return void
	 */
	private function output_webhook_address() {
		$address = $this->webhook_address();
		if ( '' === $address ) {
			return;
		}

		$this->output_webhook_instructions(
			array(
				'heading'  => esc_attr_x( 'Set up AWeber webhooks', 'AWeber', 'uncanny-automator' ),
				'sections' => array(
					array(
						'type'  => 'steps',
						'items' => array(
							esc_html_x( 'Copy the webhook URL below.', 'AWeber', 'uncanny-automator' ),
							esc_html_x( 'In AWeber, paste it into the Webhook URL box and save.', 'AWeber', 'uncanny-automator' ),
							esc_html_x( 'Add a subscriber to a list to check that Automator receives it.', 'AWeber', 'uncanny-automator' ),
						),
					),
					array(
						'type'   => 'field',
						'config' => array(
							'value'             => $address,
							'label'             => esc_attr_x( 'Webhook URL', 'AWeber', 'uncanny-automator' ),
							'disabled'          => true,
							'copy-to-clipboard' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * The address the platform's status names, '' while the switch is off, no target is watched or the platform
	 * names none.
	 *
	 * @return string
	 */
	private function webhook_address() {
		$intent = $this->trigger_intent();
		if ( ! $intent->switch_on() || $intent->connection_revoked() ) {
			return '';
		}

		foreach ( $intent->target_statuses() as $status ) {
			if ( '' !== $status->address() ) {
				return $status->address();
			}
		}

		return '';
	}
}
