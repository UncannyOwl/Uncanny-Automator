<?php

namespace Uncanny_Automator\Integrations\Drip;

use Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App_Integrations\App_One_Login;
use Uncanny_Automator\App_Integrations\Trigger_Item_State;
use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\App_Trigger_Settings;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;

/**
 * Drip_Settings
 *
 * The connected panel holds the take-over's notice, Enable triggers (above
 * the list, off by default) and the Drip accounts the login reaches, each
 * with the live actions and triggers that use it. Sign-in goes through the
 * platform once the take-over is open and the site holds no `/v2` sign-in.
 *
 * @package Uncanny_Automator
 *
 * @property Drip_App_Helpers $helpers
 * @property Drip_Api_Caller $api
 * @property Drip_Webhooks $webhooks
 */
class Drip_Settings extends App_Integration_Settings {

	use OAuth_App_Integration, OAuth_App_Integration_V3 {
		OAuth_App_Integration_V3::handle_oauth_init insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::process_oauth_authentication insteadof OAuth_App_Integration;
		OAuth_App_Integration::validate_vault_signature insteadof OAuth_App_Integration_V3;
		OAuth_App_Integration::handle_oauth_init as private legacy_oauth_init;
		OAuth_App_Integration::process_oauth_authentication as private legacy_oauth_authentication;
		OAuth_App_Integration_V3::handle_oauth_init as private platform_oauth_init;
		OAuth_App_Integration_V3::process_oauth_authentication as private platform_oauth_authentication;
	}
	use App_Trigger_Settings;

	/**
	 * What this sign-in's login is, once kept ({@see App_One_Login}): kept, ended by a disconnect of the login it
	 * replaced (the owner signs in again), or checked against the platform's list. '' outside a sign-in.
	 *
	 * @var string
	 */
	private $landed_as = '';

	/**
	 * The trigger intent; built on first use.
	 *
	 * @var Drip_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * The take-over; built on first use.
	 *
	 * @var Drip_Account_Adoption|null
	 */
	private $account_adoption = null;

	/**
	 * Returns the watched accounts; the live triggers' by default.
	 *
	 * @var callable|null
	 */
	private $watched = null;

	////////////////////////////////////////////////////////////
	// Required abstract methods
	////////////////////////////////////////////////////////////

	/**
	 * Get formatted account information for connected user info display.
	 *
	 * @return array Formatted account information for UI display.
	 */
	protected function get_formatted_account_info() {
		$account = $this->helpers->get_account_info();
		$name    = (string) ( $account['name'] ?? '' );
		$url     = (string) ( $account['url'] ?? '' );

		// The platform connection: its Drip login first, then the default account.
		if ( array_key_exists( 'login', $account ) ) {
			return $this->platform_account_info( (string) $account['login'], $name, $url );
		}

		$info = array(
			'avatar_type'    => 'icon',
			'avatar_value'   => $this->get_icon(),
			'main_info'      => '' !== $url ? $url : esc_html_x( 'Drip Account', 'Drip', 'uncanny-automator' ),
			'main_info_icon' => false,
		);

		if ( '' !== $url ) {
			$info['additional'] = sprintf(
				// translators: %s: URL address
				esc_html_x( 'Account URL: %s', 'Drip', 'uncanny-automator' ),
				$url
			);
		}

		return $info;
	}

	/**
	 * The platform connection's account panel, the one place that says who
	 * is connected: Drip's icon, the Drip login, and under it the default
	 * account's name linked to its URL when the site knows it.
	 *
	 * @since 8.3.0
	 *
	 * @param string $login The Drip login (the connection's label).
	 * @param string $name  The default account's name; '' when unknown.
	 * @param string $url   The default account's URL; '' when unknown.
	 *
	 * @return array
	 */
	private function platform_account_info( $login, $name, $url ) {
		$info = array(
			'avatar_type'  => 'icon',
			'avatar_value' => $this->get_icon(),
			'main_info'    => esc_html( '' !== $login ? $login : $name ),
		);
		if ( '' === $info['main_info'] ) {
			$info['main_info'] = esc_html_x( 'Drip account', 'Drip', 'uncanny-automator' );
		}

		if ( '' !== $name ) {
			$info['additional'] = sprintf(
				// translators: %s: the Drip account's name, linked to the account
				esc_html_x( 'Default account: %s', 'Drip', 'uncanny-automator' ),
				$this->account_link( $name, $url )
			);
		} else {
			// The platform gave this login no default account: an action left on "Default account" is refused.
			$info['additional'] = esc_html_x( 'No default account: choose the Drip account in each action.', 'Drip', 'uncanny-automator' );
		}

		return $info;
	}

	////////////////////////////////////////////////////////////
	// Abstract method overrides
	////////////////////////////////////////////////////////////

	/**
	 * Validate integration credentials.
	 *
	 * Drip predates the vault signature pattern so we validate
	 * the OAuth token properties directly.
	 *
	 * @param array $credentials The decoded OAuth credentials.
	 *
	 * @return array
	 * @throws \Exception If credentials are invalid.
	 */
	protected function validate_integration_credentials( $credentials ) {

		if ( empty( $credentials ) || ! is_array( $credentials ) || empty( $credentials['access_token'] ) ) {
			throw new \Exception(
				esc_html_x( 'Invalid credentials.', 'Drip', 'uncanny-automator' )
			);
		}

		return $credentials;
	}

	/**
	 * After disconnect — delete all cached option data for this integration.
	 *
	 * @param array $response The current response array.
	 * @param array $data The posted data.
	 *
	 * @return array
	 */
	/**
	 * A connection the platform revoked reads as disconnected, so the page offers the sign-in again.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->show_connect_arrow = true;

		if ( $this->is_connected && $this->helpers->route()->is_revoked() ) {
			$this->set_is_connected( false );
			$this->set_status( '' );
		}
	}

	/**
	 * @return string
	 */
	protected function triggers_on_alert() {
		return esc_html_x( 'Drip triggers are now enabled.', 'Drip', 'uncanny-automator' );
	}

	/**
	 * The connection this request disconnects ({@see drip_connection()}); false until read.
	 *
	 * @var \Uncanny_Automator\App\Infrastructure\Connections\Connection|null|false
	 */
	private $disconnect_target = false;

	/**
	 * End the platform connection through Drip's own route, so its hooks at
	 * Drip and its triggers are ended with it.
	 *
	 * @param array $response The response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the platform did not disconnect.
	 */
	protected function before_disconnect( $response = array(), $data = array() ) {
		$this->drip_connection();
		$this->disconnect_v3_connection();

		return parent::before_disconnect( $response, $data );
	}

	/**
	 * `DELETE /v3/drip/connection`, whenever the site holds a platform connection: it ends Drip's hooks with the
	 * connection, whichever route the actions take (the `automator_drip_v3_actions` off-switch moves only the actions).
	 * Drip's route decides which connection is Drip's (the take-over's while the `/v2` sign-in is held, else the
	 * default), so once this ran the framework's own disconnect ends nothing, even when the route resolved none: its
	 * fallback, the default row, can be another Drip login. Once per request: Reconnect reaches here twice.
	 *
	 * @return void
	 * @throws Exception When the platform did not disconnect.
	 */
	private function disconnect_v3_connection() {
		if ( $this->v3_disconnect_settled ) {
			return;
		}

		$connection = $this->drip_connection();
		$service    = \Uncanny_Automator\App\Infrastructure\automator_disconnect_service();

		if ( null === $connection ) {
			// No connection of Drip's own: nothing to end, and the default row is not Drip's to guess.
			$this->v3_disconnect_settled = true;
			return;
		}

		if ( null === $service ) {
			return;
		}

		$result = $service->disconnect_through( $connection->connection_id(), Drip_Api_Caller::V3_ENDPOINT . '/connection' );
		if ( $result->is_failure() ) {
			throw new Exception(
				sprintf(
					/* translators: 1: app name, 2: HTTP status */
					esc_html_x( '%1$s could not be disconnected (HTTP %2$d). Please try again.', 'Drip', 'uncanny-automator' ),
					esc_html( $this->get_name() ),
					absint( $result->http_status() )
				)
			);
		}

		$this->v3_disconnect_settled = true;
	}

	/**
	 * The connection this request disconnects, read once, strictly, before anything in it changes: ending the
	 * connection acts on it alone. Settling a take-over's cancellation
	 * can end the take-over's row, and the route would then resolve another Drip login as the default; a store that
	 * can't be read would pass for no connection, and the local settings would go while the connection stays.
	 *
	 * @return \Uncanny_Automator\App\Infrastructure\Connections\Connection|null
	 * @throws Exception When the connection can't be read: nothing has changed, and the owner tries again.
	 */
	private function drip_connection() {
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
				esc_html_x( '%s could not be disconnected: its connection could not be read. Nothing was changed. Please try again.', 'Drip', 'uncanny-automator' ),
				esc_html( $this->get_name() )
			)
		);
	}

	/**
	 * The platform confirmed the disconnect: cancel the take-over before the sign-in is deleted.
	 *
	 * @param array $response The response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function after_platform_disconnect( $response = array(), $data = array() ) {
		$this->account_adoption()->before_disconnect();

		return parent::after_platform_disconnect( $response, $data );
	}

	/**
	 * Reconnect: settle the old take-over and end the connection through Drip's own route before the take-over is
	 * cancelled, as Disconnect does: once cancelled, the adopted connection no longer routes to `/v3`, and Drip's hooks
	 * would be left behind.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param object           $manager The settings manager.
	 *
	 * @return mixed
	 */
	public function process_rest_request( $request, $manager ) {
		if ( 'reconnect' === (string) $request->get_param( 'action' ) && $manager->check_rest_permissions( $request ) ) {
			$this->drip_connection();
			$this->account_adoption()->before_reconnect();
			$this->disconnect_v3_connection();
			$this->account_adoption()->before_disconnect();
			$this->account_adoption()->require_cancelled();
		}

		return parent::process_rest_request( $request, $manager );
	}

	/**
	 * Start a sign-in: through the platform once the take-over is open and no `/v2` sign-in is held.
	 *
	 * @param array  $data    The posted data.
	 * @param object $manager The settings manager.
	 *
	 * @return mixed
	 */
	protected function handle_oauth_init( $data, $manager ) {
		$this->account_adoption()->before_new_consent();

		if ( $this->signs_in_through_platform() ) {
			return $this->platform_oauth_init( $data, $manager );
		}

		return $this->legacy_oauth_init( $data, $manager );
	}

	/**
	 * Whether a new sign-in goes through the platform.
	 *
	 * @return bool
	 */
	private function signs_in_through_platform() {
		return ! $this->helpers->route()->has_local_token()
			&& Capability_Discovery::ADOPTION_OPEN === ( new Capability_Discovery() )->adoption_state( 'drip' );
	}

	/**
	 * Finish a sign-in, by the road it started on.
	 *
	 * @param object $manager The settings manager.
	 *
	 * @return mixed
	 */
	public function process_oauth_authentication( $manager ) {
		if ( '' === (string) get_transient( $this->v3_state_transient_key( $this->get_v3_oauth_slug() ) ) ) {
			return $this->legacy_oauth_authentication( $manager );
		}

		try {
			return $this->platform_oauth_authentication( $manager );
		} finally {
			$this->landed_as = '';
		}
	}

	/**
	 * The platform sign-in's row is stored the way one Drip login per site needs (the lead, 2026-12-02): under
	 * Drip's lock, never while a DELETE for an earlier login is being sent, then the login that landed is kept and
	 * every other one ended once ({@see Drip_One_Login}). A store that can't take the lock, or that left no row of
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
		try {
			$this->landed_as = Drip_One_Login::keeper()->keep( (string) $connection_id, $store );
		} catch ( \RuntimeException $e ) {
			$message = esc_html_x( "Automator couldn't save this Drip connection. Connect Drip again.", 'Drip', 'uncanny-automator' );
			$this->register_oauth_error_alert( $message );
			throw new Exception( esc_html( $message ) );
		}
	}

	/**
	 * The connected alert, unless the login has to be connected again (a `/v2` sign-in is never asked).
	 *
	 * @since 8.3.0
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
	 * A platform sign-in landed and was kept ({@see store_v3_oauth_connection()}): what was kept of another login
	 * goes, and the watched accounts are sent again. When the Disconnect of an earlier login ended the login that
	 * came back, the owner is asked, once, to connect again; while the platform's list hasn't said, the page says
	 * the login is being checked, and the triggers wait for the check ({@see check_pending_sign_in()}).
	 *
	 * @param string $slug        The platform slug.
	 * @param string $identity_id The identity.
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

		$this->on_login_connected();
	}

	/**
	 * A login connected and kept: its account list is read again and the watched accounts are sent again.
	 *
	 * @return void
	 */
	private function on_login_connected() {
		$this->helpers->observe_sign_in();
		$this->trigger_intent()->on_connected();
	}

	/**
	 * The sentence for a login a Disconnect ended while it was being connected.
	 *
	 * @return string Escaped.
	 */
	private function sign_in_again_text() {
		return esc_html_x( 'Drip disconnected this login while it was being connected. Connect Drip again.', 'Drip', 'uncanny-automator' );
	}

	/**
	 * The login a sign-in brought back while a Disconnect was sent to it is checked against the platform's list on
	 * each load of the page, until the list answers: held, the login counts as connected; not held, the owner
	 * connects again; no answer, the page says it is still checking.
	 *
	 * @return void
	 */
	private function check_pending_sign_in() {
		$state = Drip_One_Login::keeper()->check_pending();

		if ( App_One_Login::KEPT === $state ) {
			$this->on_login_connected();
			return;
		}

		if ( App_One_Login::SIGN_IN_AGAIN === $state ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Reconnection required', 'Drip', 'uncanny-automator' ),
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
					'heading' => esc_html_x( 'Checking your Drip connection', 'Drip', 'uncanny-automator' ),
					'content' => esc_html_x( "Automator is checking that Drip still holds this login. Reload this page in a minute. Drip triggers turn on once it's confirmed.", 'Drip', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
	}

	/**
	 * Each Drip login this site signed in to before that the platform still holds, read from its row each time, so
	 * the warning goes once the row is gone ({@see Drip_One_Login}). Its Disconnect was sent once at the login; the
	 * button sends it once more.
	 *
	 * @return void
	 */
	private function output_one_login_refusal() {
		$this->check_pending_sign_in();

		$logins = Drip_One_Login::keeper()->still_connected();
		if ( array() === $logins ) {
			return;
		}

		foreach ( $logins as $login ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Another Drip login is still connected', 'Drip', 'uncanny-automator' ),
					'content' => $this->still_connected_text( $login['name'] ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$this->output_action_button(
			'disconnect_replaced_drip_logins',
			esc_html_x( 'Disconnect it', 'Drip', 'uncanny-automator' ),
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
			return esc_html_x( "A Drip login this site signed in to earlier is still connected and couldn't be disconnected. Disconnect it to keep one Drip login.", 'Drip', 'uncanny-automator' );
		}

		/* translators: %s: The Drip login's name. */
		return sprintf( esc_html_x( "%s is still connected to this site and couldn't be disconnected. Disconnect it to keep one Drip login.", 'Drip', 'uncanny-automator' ), esc_html( $name ) );
	}

	/**
	 * Disconnect it: every login a newer one replaced that the platform still holds is sent Drip's Disconnect once,
	 * under Drip's lock ({@see Drip_One_Login}). Only 200 and 404 end one; the page names any left.
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_disconnect_replaced_drip_logins( $response = array(), $data = array() ) {
		unset( $data );

		if ( array() === Drip_One_Login::keeper()->end_replaced() ) {
			$this->register_success_alert( esc_html_x( 'The other Drip login was disconnected.', 'Drip', 'uncanny-automator' ) );
		} else {
			$this->register_error_alert( esc_html_x( "Drip couldn't disconnect the other login. Try again in a few minutes, or contact support.", 'Drip', 'uncanny-automator' ) );
		}

		$response['reload'] = true;

		return $response;
	}

	/**
	 * A `/v2` sign-in landed: the take-over starts for it, and the watched accounts are sent again.
	 *
	 * @param array $response    The response.
	 * @param array $credentials The credentials.
	 *
	 * @return array
	 */
	protected function authorize_account( $response, $credentials ) {
		$this->helpers->forget_lists();
		$this->account_adoption()->after_reconnect();
		$this->trigger_intent()->on_connected();

		return $response;
	}

	/**
	 * Read the account list again.
	 *
	 * @param array $response The response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function handle_accounts_sync( $response = array(), $data = array() ) {
		$this->helpers->forget_lists();

		// Each list is read on its own: a `/v2` failure while the actions are sent back there still lets the
		// platform's list (the one the watched accounts are checked against) refresh. On `/v3` they are one list.
		$kinds   = $this->helpers->route()->uses_v3() ? array( 'accounts' ) : array( 'accounts', 'platform_accounts' );
		$failure = null;
		foreach ( $kinds as $kind ) {
			try {
				$this->helpers->read_list( null, $kind );
			} catch ( Exception $e ) {
				$failure = $failure ?? $e;
			}
		}

		if ( null !== $failure ) {
			$this->register_alert( $this->get_error_alert( esc_html( $failure->getMessage() ), esc_html_x( "Automator couldn't read your Drip accounts", 'Drip', 'uncanny-automator' ) ) );
		}

		$response['reload'] = true;

		return $response;
	}

	////////////////////////////////////////////////////////////
	// What the trigger settings need from Drip
	////////////////////////////////////////////////////////////

	/**
	 * @param array $account A watched account.
	 *
	 * @return string
	 */
	protected function watched_target_item( array $account ) {
		return (string) ( $account['account'] ?? '' );
	}

	/**
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$collect = $this->watched ?? static function () {
			return ( new Drip_Trigger_Targets() )->collect_accounts();
		};

		return $collect();
	}

	/**
	 * @return Drip_Watch_Status
	 */
	protected function watched_target_words() {
		return new Drip_Watch_Status();
	}

	/**
	 * @param array $account A watched account.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $account ) {
		return ( new Drip_Watch_Status() )->visible( $account['name'] );
	}

	/**
	 * @param array                                                                          $account A watched account.
	 * @param \Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status|null $status  What the platform said of it.
	 * @param array                                                                          $last    The last outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $account, $status, array $last ) {
		$words = new Drip_Watch_Status();

		if ( $account['refused'] ) {
			return $words->out_of_bounds();
		}
		if ( ! empty( $account['not_reachable'] ) ) {
			return $words->not_reachable();
		}
		if ( $account['over_limit'] ) {
			return $words->over_limit();
		}
		if ( null !== $status ) {
			return $words->line( $status );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}

	/**
	 * @return Drip_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Drip_Trigger_Intent( null, null, null, null, null, null, $this->account_adoption() );
		}

		return $this->trigger_intent;
	}

	/**
	 * @return Drip_Account_Adoption
	 */
	private function account_adoption() {
		if ( null === $this->account_adoption ) {
			$this->account_adoption = new Drip_Account_Adoption();
		}

		return $this->account_adoption;
	}

	/**
	 * Disconnect: forget what was kept of the login.
	 *
	 * @param array $response The response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function after_disconnect( $response = array(), $data = array() ) {
		$this->helpers->forget_lists();
		$this->delete_option_data( $this->helpers->get_option_prefix() );
		return $response;
	}

	////////////////////////////////////////////////////////////
	// Template method overrides
	////////////////////////////////////////////////////////////

	/**
	 * The page before sign-in.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		$this->output_revoked_notice();
		$this->output_one_login_refusal();
		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to Drip to supercharge your marketing automation and email campaigns. Once configured, Automator recipes can create and manage subscribers, add and remove tags, plus much more.', 'Drip', 'uncanny-automator' )
		);
		$this->output_available_items();
	}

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
				'heading' => esc_html_x( 'Reconnection required', 'Drip', 'uncanny-automator' ),
				'content' => esc_html_x( 'Drip no longer accepts the login this site was connected to. Connect Drip again to reconnect it.', 'Drip', 'uncanny-automator' ),
				'class'   => 'uap-spacing-bottom',
			)
		);
	}

	/**
	 * The connected panel: the take-over's notice, Enable triggers, then the accounts.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_one_login_refusal();
		$this->output_take_over_notice();
		$this->output_trigger_switch();
		$this->output_account_list();
	}

	/**
	 * What the take-over says while triggers have no connection.
	 *
	 * @return void
	 */
	private function output_take_over_notice() {
		if ( null !== $this->trigger_intent()->connection() ) {
			return;
		}

		$said = $this->account_adoption()->refusal();
		$said = '' !== $said ? $said : $this->account_adoption()->waiting();
		if ( '' !== $said ) {
			$this->alert_html(
				array(
					'content' => $said,
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
	}

	/**
	 * The Drip accounts the login reaches: no list for a login with one
	 * account (the panel below names it), a short list for several, the
	 * default one marked and each watched one with its line.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_account_list() {
		try {
			$accounts = $this->helpers->read_list( null, 'accounts' );
		} catch ( Exception $e ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( "Automator couldn't read your Drip accounts", 'Drip', 'uncanny-automator' ),
					'content' => esc_html( $e->getMessage() ),
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		$states = $this->trigger_item_states();

		if ( array() === $accounts ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'No Drip accounts found.', 'Drip', 'uncanny-automator' ),
					'content' => esc_html_x( 'Check that your Drip login can open an account, then refresh the list.', 'Drip', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		if ( 2 > count( $accounts ) ) {
			$this->output_account_lines( $states );
			return;
		}

		$this->output_cohort_header(
			array(
				'title'       => esc_html_x( 'Drip accounts', 'Drip', 'uncanny-automator' ),
				'count'       => count( $accounts ),
				'description' => esc_html_x( 'Actions with no account chosen use the default account.', 'Drip', 'uncanny-automator' ),
				'buttons'     => function () {
					$this->output_action_button(
						'accounts_sync',
						esc_html_x( 'Refresh accounts', 'Drip', 'uncanny-automator' ),
						array(
							'color' => 'secondary',
							'icon'  => 'rotate',
						)
					);
				},
			)
		);
		$this->output_settings_table(
			array(
				array(
					'key'    => 'account',
					'header' => esc_html_x( 'Account', 'Drip', 'uncanny-automator' ),
				),
			),
			$this->account_rows( $accounts, $states ),
			'table',
			false
		);
		$this->output_panel_separator();
	}

	/**
	 * The list's rows: each account's name linked to its URL, a Default chip
	 * on the default one, its line under it; an account a recipe watches that
	 * the login doesn't list comes last.
	 *
	 * @since 8.3.0
	 *
	 * @param array[] $accounts The accounts: id, name, url.
	 * @param array[] $states   What the triggers say, by account ID.
	 *
	 * @return array[]
	 */
	private function account_rows( array $accounts, array $states ) {
		$default = (string) ( $this->helpers->get_account_info()['id'] ?? '' );
		$rows    = array();

		foreach ( $accounts as $account ) {
			$id      = (string) $account['id'];
			$options = array(
				array(
					'type' => 'text',
					'data' => $this->account_link( (string) $account['name'], (string) $account['url'] ),
				),
			);
			if ( '' !== $default && $default === $id ) {
				$options[] = array(
					'type' => 'chip',
					'data' => array(
						'label' => esc_html_x( 'Default', 'Drip', 'uncanny-automator' ),
						'color' => 'info',
					),
				);
			}

			$rows[] = $this->account_row( $id, $options, $states[ $id ] ?? array() );
			unset( $states[ $id ] );
		}

		foreach ( $this->shown_states( $states ) as $id => $state ) {
			$rows[] = $this->account_row(
				(string) $id,
				array(
					array(
						'type' => 'text',
						'data' => esc_html( (string) $state['name'] ),
					),
				),
				$state
			);
		}

		return $rows;
	}

	/**
	 * One row of the list.
	 *
	 * @since 8.3.0
	 *
	 * @param string  $id      The account ID.
	 * @param array[] $options What the account's cell shows.
	 * @param array   $state   What the triggers say of it; empty when nothing watches it.
	 *
	 * @return array
	 */
	private function account_row( $id, array $options, array $state ) {
		$row = array(
			'id'      => $id,
			'columns' => array(
				'account' => array(
					'options' => $options,
					'layout'  => 'horizontal',
				),
			),
		);

		$line = $this->account_line( $state );
		if ( '' !== $line ) {
			$row['description'] = $line;
		}

		return $row;
	}

	/**
	 * With no list drawn, what the triggers say of the accounts they watch:
	 * a notice for each one that needs the owner.
	 *
	 * @since 8.3.0
	 *
	 * @param array[] $states What the triggers say, by account ID.
	 *
	 * @return void
	 */
	private function output_account_lines( array $states ) {
		foreach ( $this->shown_states( $states ) as $state ) {
			if ( array() === $state['lines'] ) {
				continue;
			}
			$this->alert_html(
				array(
					'type'    => 'warning',
					'content' => $this->account_line( $state ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
	}

	/**
	 * The states worth a line: those of accounts a live trigger watches.
	 *
	 * @since 8.3.0
	 *
	 * @param array[] $states What the triggers say, by account ID.
	 *
	 * @return array[]
	 */
	private function shown_states( array $states ) {
		return array_filter(
			$states,
			static function ( $state ) {
				return Trigger_Item_State::OFF !== $state['state'];
			}
		);
	}

	/**
	 * The line under a watched account: what needs the owner, else what the
	 * platform says of it; '' when nothing watches it.
	 *
	 * @since 8.3.0
	 *
	 * @param array $state What the triggers say of the account; empty when nothing watches it.
	 *
	 * @return string
	 */
	private function account_line( array $state ) {
		if ( array() === $state || Trigger_Item_State::OFF === $state['state'] ) {
			return '';
		}

		$lines = array_column( $state['lines'], 1 );

		return array() !== $lines ? implode( ' ', $lines ) : (string) $state['tooltip'];
	}

	/**
	 * An account's name, linked to its URL when Drip gives one.
	 *
	 * @since 8.3.0
	 *
	 * @param string $name The account's name, as Drip gives it.
	 * @param string $url  The account's URL; '' when unknown.
	 *
	 * @return string Escaped HTML.
	 */
	private function account_link( $name, $url ) {
		$name = esc_html( ( new Drip_Watch_Status() )->visible( $name ) );
		if ( '' === $url ) {
			return $name;
		}

		return sprintf( '<a href="%1$s" target="_blank">%2$s</a>', esc_url( $url ), $name );
	}
}
