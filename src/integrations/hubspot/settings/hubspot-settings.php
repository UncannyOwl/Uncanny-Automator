<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App_Integrations\App_One_Login;
use Uncanny_Automator\App_Integrations\Trigger_Item_State;
use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\App_Trigger_Settings;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;

/**
 * Class HubSpot_Settings
 *
 * The connected panel holds the take-over's notice, the login a newer sign-in
 * replaced (with a button that disconnects it), Enable triggers (off by
 * default) and what the triggers say of the HubSpot account. Sign-in goes
 * through the platform once the take-over is open and the site holds no `/v2`
 * sign-in; a site that holds one keeps its `/v2` sign-in and takes it over.
 *
 * @package Uncanny_Automator
 *
 * @property HubSpot_App_Helpers $helpers
 * @property HubSpot_Api_Caller $api
 * @property HubSpot_Webhooks $webhooks
 */
class HubSpot_Settings extends App_Integration_Settings {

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
	 * The trigger intent; built on first use.
	 *
	 * @var HubSpot_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * The take-over; built on first use.
	 *
	 * @var HubSpot_Account_Adoption|null
	 */
	private $account_adoption = null;

	/**
	 * Returns the watched accounts; the live triggers' by default.
	 *
	 * @var callable|null
	 */
	private $watched = null;

	/**
	 * What the platform sign-in that is being stored became ({@see App_One_Login}); '' outside one.
	 *
	 * @var string
	 */
	private $landed_as = '';

	/**
	 * The connection this request disconnects ({@see hubspot_connection()}); false until read.
	 *
	 * @var \Uncanny_Automator\App\Infrastructure\Connections\Connection|null|false
	 */
	private $disconnect_target = false;

	/**
	 * Whether the site had moved to the platform before this request changed anything ({@see site_moved()}); null
	 * until read.
	 *
	 * @var bool|null
	 */
	private $moved = null;

	////////////////////////////////////////////////////////////
	// Required abstract method
	////////////////////////////////////////////////////////////

	/**
	 * Get formatted account information for connected user info display.
	 *
	 * @return array Formatted account information for UI display.
	 */
	protected function get_formatted_account_info() {
		$account_info = $this->helpers->get_account_info();

		if ( empty( $account_info ) ) {
			return array();
		}

		// Get first letter for avatar.
		$avatar_text = '';
		if ( ! empty( $account_info['user'] ) ) {
			$avatar_text = strtoupper( substr( $account_info['user'], 0, 1 ) );
		}

		return array(
			'avatar_type'  => 'text',
			'avatar_value' => ! empty( $avatar_text ) ? $avatar_text : 'H',
			'main_info'    => $account_info['user'] ?? esc_html_x( 'HubSpot Account', 'HubSpot', 'uncanny-automator' ),
			'additional'   => ! empty( $account_info['hub_domain'] )
				? sprintf(
					// translators: %s: Hub domain
					esc_html_x( 'Hub Domain: %s', 'HubSpot', 'uncanny-automator' ),
					$account_info['hub_domain']
				)
				: '',
		);
	}

	////////////////////////////////////////////////////////////
	// Framework methods
	////////////////////////////////////////////////////////////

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
		return esc_html_x( 'HubSpot triggers are now enabled.', 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * A `/v2` sign-in landed: its account is stored for display, the take-over starts for it, and the watched account
	 * is sent again.
	 *
	 * @param array $response
	 * @param array $credentials
	 *
	 * @return array
	 * @throws Exception
	 */
	protected function authorize_account( $response, $credentials ) {
		// Fetch account info from HubSpot to validate connection.
		$account_info = $this->api->get_connected_account_info();

		if ( empty( $account_info ) ) {
			throw new Exception( esc_html_x( 'Unable to verify connected account.', 'HubSpot', 'uncanny-automator' ) );
		}

		// Store only the minimal details needed for display.
		$this->helpers->store_account_info(
			array(
				'user'       => $account_info['user'] ?? '',
				'hub_domain' => $account_info['hub_domain'] ?? '',
			)
		);

		$this->account_adoption()->after_reconnect();
		$this->trigger_intent()->on_connected();

		return $response;
	}

	/**
	 * Output main disconnected content.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		$this->output_revoked_notice();

		// Output the standard disconnected integration header with description.
		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to HubSpot to better segment and engage with your customers. Automatically add users to lists and update your HubSpot contacts based on user activity on your WordPress site.', 'HubSpot', 'uncanny-automator' )
		);

		// Automatically generated list of available triggers and actions.
		$this->output_available_items();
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
				'heading' => esc_html_x( 'Reconnection required', 'HubSpot', 'uncanny-automator' ),
				'content' => esc_html_x( 'HubSpot no longer accepts the login this site was connected to. Connect HubSpot again to reconnect it.', 'HubSpot', 'uncanny-automator' ),
				'class'   => 'uap-spacing-bottom',
			)
		);
	}

	////////////////////////////////////////////////////////////
	// Sign-in
	////////////////////////////////////////////////////////////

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
			&& Capability_Discovery::ADOPTION_OPEN === ( new Capability_Discovery() )->adoption_state( 'hubspot' );
	}

	/**
	 * Finish a sign-in, by the road it started on.
	 *
	 * @param object $manager The settings manager.
	 *
	 * @return mixed
	 */
	public function process_oauth_authentication( $manager ) {
		if ( '' !== (string) get_transient( $this->v3_state_transient_key( $this->get_v3_oauth_slug() ) ) ) {
			return $this->platform_oauth_authentication( $manager );
		}

		return $this->legacy_oauth_authentication( $manager );
	}

	/**
	 * The platform sign-in's row is stored the way one HubSpot login per site needs: under HubSpot's lock, never
	 * while a DELETE for an earlier login is being sent, then the login that landed is kept and every other one
	 * ended once ({@see HubSpot_One_Login}). A store that can't take the lock, or that left no row of the connection
	 * to keep, ends nothing, and the owner is asked to connect again.
	 *
	 * @param string   $connection_id The connection that landed.
	 * @param callable $store         The sign-in's store of its row.
	 *
	 * @return void
	 * @throws Exception When the lock can't be taken, or the row isn't stored: nothing is ended.
	 */
	protected function store_v3_oauth_connection( $connection_id, callable $store ) {
		try {
			$this->landed_as = HubSpot_One_Login::keeper()->keep( (string) $connection_id, $store );
		} catch ( \RuntimeException $e ) {
			$message = esc_html_x( "Automator couldn't save this HubSpot connection. Connect HubSpot again.", 'HubSpot', 'uncanny-automator' );
			$this->register_oauth_error_alert( $message );
			throw new Exception( esc_html( $message ) );
		}
	}

	/**
	 * The connected alert, unless the login has to be connected again (a `/v2` sign-in is never asked).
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
	 * A platform sign-in landed: what was kept of another login goes, and the watched account is sent again.
	 * Disconnect of an earlier login that ended the login that came back asks the owner, once, to connect again;
	 * while the platform's list hasn't said, the page says the login is being checked.
	 *
	 * @param string $slug        The platform slug.
	 * @param string $identity_id The identity.
	 *
	 * @return void
	 */
	protected function after_v3_oauth_connected( $slug, $identity_id ) {
		unset( $slug, $identity_id );

		if ( App_One_Login::SIGN_IN_AGAIN === $this->landed_as ) {
			$this->register_oauth_error_alert( $this->sign_in_again_text() );
			return;
		}

		if ( App_One_Login::CHECKING === $this->landed_as ) {
			// The settings page checks again on each load ({@see check_pending_sign_in()}).
			return;
		}

		$this->helpers->delete_account_info();
		$this->trigger_intent()->on_connected();
	}

	/**
	 * The sentence for a login a Disconnect ended while it was being connected.
	 *
	 * @return string Escaped.
	 */
	private function sign_in_again_text() {
		return esc_html_x( 'HubSpot disconnected this account while it was being connected. Connect HubSpot again.', 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * The login a sign-in brought back while a Disconnect was sent to it is checked against the platform's list on
	 * each load of the page, until the list answers.
	 *
	 * @return void
	 */
	private function check_pending_sign_in() {
		$state = HubSpot_One_Login::keeper()->check_pending();

		if ( App_One_Login::KEPT === $state ) {
			$this->helpers->delete_account_info();
			$this->trigger_intent()->on_connected();
			return;
		}

		if ( App_One_Login::SIGN_IN_AGAIN === $state ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Reconnection required', 'HubSpot', 'uncanny-automator' ),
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
					'heading' => esc_html_x( 'Checking your HubSpot connection', 'HubSpot', 'uncanny-automator' ),
					'content' => esc_html_x( "Automator is checking that HubSpot still holds this account. Reload this page in a minute. HubSpot triggers turn on once it's confirmed.", 'HubSpot', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
	}

	////////////////////////////////////////////////////////////
	// Disconnect and Reconnect
	////////////////////////////////////////////////////////////

	/**
	 * End the platform connection through HubSpot's own route, so its subscriptions and triggers end with it.
	 *
	 * @param array $response The response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the platform did not disconnect.
	 */
	protected function before_disconnect( $response = array(), $data = array() ) {
		// Read first: ending the connection below changes what the registry says of the site.
		$this->site_moved();
		$this->hubspot_connection();
		$this->disconnect_v3_connection();

		return parent::before_disconnect( $response, $data );
	}

	/**
	 * Whether the site had moved to the platform before this request changed anything: its take-over confirmed a
	 * connection, or the platform holds a `/v3` HubSpot row for it. Read once. A site that moved never calls `/v2`'s
	 * `disconnect`, which deletes the portal's shared row for every site of the portal.
	 *
	 * @return bool
	 */
	private function site_moved() {
		if ( null === $this->moved ) {
			$this->moved = $this->helpers->route()->has_moved();
		}

		return $this->moved;
	}

	/**
	 * `DELETE /v3/hubspot/connection`, whenever the site holds a platform connection. HubSpot's route decides which
	 * connection is HubSpot's (the take-over's while the `/v2` sign-in is held, else the default), so once this ran
	 * the framework's own disconnect ends nothing, even when the route resolved none: its fallback, the default row,
	 * can be another HubSpot login. Once per request: Reconnect reaches here twice.
	 *
	 * @return void
	 * @throws Exception When the platform did not disconnect.
	 */
	private function disconnect_v3_connection() {
		if ( $this->v3_disconnect_settled ) {
			return;
		}

		$connection = $this->hubspot_connection();
		$service    = \Uncanny_Automator\App\Infrastructure\automator_disconnect_service();

		if ( null === $connection ) {
			// No connection of HubSpot's own: nothing to end, and the default row is not HubSpot's to guess.
			$this->v3_disconnect_settled = true;
			return;
		}

		if ( null === $service ) {
			return;
		}

		$result = $service->disconnect_through( $connection->connection_id(), HubSpot_Api_Caller::V3_ENDPOINT . '/connection' );
		if ( $result->is_failure() ) {
			throw new Exception(
				sprintf(
					/* translators: 1: app name, 2: HTTP status */
					esc_html_x( '%1$s could not be disconnected (HTTP %2$d). Please try again.', 'HubSpot', 'uncanny-automator' ),
					esc_html( $this->get_name() ),
					absint( $result->http_status() )
				)
			);
		}

		$this->v3_disconnect_settled = true;
	}

	/**
	 * The connection this request disconnects, read once, strictly, before anything in it changes: every later step
	 * acts on it alone. A store that can't be read would pass for no connection, and the local settings would go
	 * while the connection stays.
	 *
	 * @return \Uncanny_Automator\App\Infrastructure\Connections\Connection|null
	 * @throws Exception When the connection can't be read: nothing has changed, and the owner tries again.
	 */
	private function hubspot_connection() {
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
				esc_html_x( '%s could not be disconnected: its connection could not be read. Nothing was changed. Please try again.', 'HubSpot', 'uncanny-automator' ),
				esc_html( $this->get_name() )
			)
		);
	}

	/**
	 * Once the platform confirmed the disconnect (handoff R8): the take-over is cancelled before the sign-in is
	 * deleted, then a site that never moved notifies the `/v2` API proxy to delete the vault. A site that moved never
	 * does: `/v2`'s `disconnect` deletes the portal's shared row for every site of the portal. Errors are ignored, so
	 * it is safe to run twice.
	 *
	 * @param array $response
	 * @param array $data
	 *
	 * @return array
	 */
	protected function after_platform_disconnect( $response = array(), $data = array() ) {
		$this->account_adoption()->before_disconnect();

		if ( $this->site_moved() ) {
			return $response;
		}

		try {
			// Request API proxy to remove vault credentials: `/v2`'s own call, whatever the route says now.
			$this->api->on_route(
				false,
				static function ( HubSpot_Api_Caller $api ) {
					return $api->api_request( 'disconnect' );
				}
			);
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Silently ignore - just a cleanup operation.
		}

		return $response;
	}

	/**
	 * Reconnect: settle the old take-over and end the connection through HubSpot's own route before the take-over is
	 * cancelled, as Disconnect does: once cancelled, the adopted connection no longer routes to `/v3`, and HubSpot's
	 * subscriptions would be left behind.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param object           $manager The settings manager.
	 *
	 * @return mixed
	 */
	public function process_rest_request( $request, $manager ) {
		if ( 'reconnect' === (string) $request->get_param( 'action' ) && $manager->check_rest_permissions( $request ) ) {
			$this->site_moved();
			$this->hubspot_connection();
			$this->account_adoption()->before_reconnect();
			$this->disconnect_v3_connection();
			$this->account_adoption()->before_disconnect();
			$this->account_adoption()->require_cancelled();
		}

		return parent::process_rest_request( $request, $manager );
	}

	/**
	 * After disconnect - clean up HubSpot-specific option data.
	 *
	 * @param array $response
	 * @param array $data
	 *
	 * @return array
	 */
	protected function after_disconnect( $response = array(), $data = array() ) {
		// Clean up all HubSpot cached option data.
		$this->delete_option_data( $this->helpers->get_option_prefix() );

		return $response;
	}

	////////////////////////////////////////////////////////////
	// What the trigger settings need from HubSpot
	////////////////////////////////////////////////////////////

	/**
	 * @param array $account A watched account.
	 *
	 * @return string
	 */
	protected function watched_target_item( array $account ) {
		return (string) ( $account['portal'] ?? '' );
	}

	/**
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$collect = $this->watched ?? static function () {
			return ( new HubSpot_Trigger_Targets() )->collect_watched();
		};

		return $collect();
	}

	/**
	 * @return HubSpot_Watch_Status
	 */
	protected function watched_target_words() {
		return new HubSpot_Watch_Status();
	}

	/**
	 * @param array $account A watched account.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $account ) {
		$portal = (string) ( $account['portal'] ?? '' );
		$name   = esc_html_x( 'HubSpot account', 'HubSpot', 'uncanny-automator' );

		return '' !== $portal ? $name . ' ' . $portal : $name;
	}

	/**
	 * @param array                                                                          $account A watched account.
	 * @param \Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status|null $status  What the platform said of it.
	 * @param array                                                                          $last    The last outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $account, $status, array $last ) {
		$words = new HubSpot_Watch_Status();
		$kind  = (string) ( $account['kind'] ?? '' );

		if ( ! empty( $account['invalid'] ) ) {
			return $words->invalid( $kind );
		}
		if ( ! empty( $account['too_many'] ) ) {
			return $words->too_many( $account['most'] );
		}
		if ( ! empty( $account['refused'] ) ) {
			return $words->out_of_bounds();
		}
		if ( '' === (string) ( $account['portal'] ?? '' ) ) {
			return $words->waiting_for_account();
		}
		if ( ! empty( $account['past_limits'] ) ) {
			return $words->past_limits();
		}
		if ( ! empty( $account['over_limit'] ) ) {
			return $words->properties_unlisted();
		}
		if ( null !== $status ) {
			return $words->line( $status, $kind );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}

	/**
	 * @return HubSpot_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new HubSpot_Trigger_Intent( null, null, null, null, null, null, $this->account_adoption() );
		}

		return $this->trigger_intent;
	}

	/**
	 * @return HubSpot_Account_Adoption
	 */
	private function account_adoption() {
		if ( null === $this->account_adoption ) {
			$this->account_adoption = new HubSpot_Account_Adoption();
		}

		return $this->account_adoption;
	}

	////////////////////////////////////////////////////////////
	// The connected panel
	////////////////////////////////////////////////////////////

	/**
	 * The connected panel: the take-over's notice, another login still connected, Enable triggers, then what the
	 * triggers say of the account.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_take_over_notice();
		$this->output_one_login_refusal();
		$this->output_trigger_switch();
		$this->output_account_lines();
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
	 * Each login this site signed in to before that the platform still holds, read from its row each time, so the
	 * warning goes once the row is gone ({@see HubSpot_One_Login}). Its Disconnect was sent once at the sign-in; the
	 * button sends it once more.
	 *
	 * @return void
	 */
	private function output_one_login_refusal() {
		$this->check_pending_sign_in();

		$logins = HubSpot_One_Login::keeper()->still_connected();
		if ( array() === $logins ) {
			return;
		}

		foreach ( $logins as $login ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Another HubSpot account is still connected', 'HubSpot', 'uncanny-automator' ),
					'content' => $this->still_connected_text( $login['name'] ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$this->output_action_button(
			'disconnect_replaced_hubspot_logins',
			esc_html_x( 'Disconnect it', 'HubSpot', 'uncanny-automator' ),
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
			return esc_html_x( "A HubSpot account this site signed in to earlier is still connected and couldn't be disconnected. Disconnect it to keep one HubSpot account.", 'HubSpot', 'uncanny-automator' );
		}

		/* translators: %s: The HubSpot account's name. */
		return sprintf( esc_html_x( "%s is still connected to this site and couldn't be disconnected. Disconnect it to keep one HubSpot account.", 'HubSpot', 'uncanny-automator' ), esc_html( $name ) );
	}

	/**
	 * Disconnect it: every login a newer sign-in replaced that the platform still holds is sent the platform's
	 * Disconnect once, under HubSpot's lock ({@see HubSpot_One_Login}). Only 200 and 404 end one; the page names any
	 * left.
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_disconnect_replaced_hubspot_logins( $response = array(), $data = array() ) {
		unset( $data );

		if ( array() === HubSpot_One_Login::keeper()->end_replaced() ) {
			$this->register_success_alert( esc_html_x( 'The other HubSpot account was disconnected.', 'HubSpot', 'uncanny-automator' ) );
		} else {
			$this->register_error_alert( esc_html_x( "HubSpot couldn't disconnect the other account. Try again in a few minutes, or contact support.", 'HubSpot', 'uncanny-automator' ) );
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
			$lines = array_column( $state['lines'], 1 );
			if ( array() === $lines ) {
				continue;
			}

			$this->alert_html(
				array(
					'type'    => 'warning',
					'content' => implode( ' ', $lines ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
	}
}
