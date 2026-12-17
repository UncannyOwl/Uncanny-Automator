<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Exception;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App_Integrations\App_One_Login;
use Uncanny_Automator\App_Integrations\Trigger_Item_State;
use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\App_Trigger_Settings;
use Uncanny_Automator\Settings\OAuth_App_Integration;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * ClickUp_Settings
 *
 * Sign-in stays on `/v2`, as before, and its token is taken over at once
 * ({@see ClickUp_Account_Adoption}); a site that signed in earlier is taken over
 * with no new sign-in. The connected panel holds the take-over's notice and the
 * login a newer one replaced, with a button that disconnects it, then Enable
 * triggers and what the platform says of each watched Workspace. Disconnect
 * ends the platform connection through ClickUp's own route, and the watched
 * Workspaces with it.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller $api
 * @property ClickUp_Webhooks $webhooks
 */
class ClickUp_Settings extends App_Integration_Settings {

	use OAuth_App_Integration {
		OAuth_App_Integration::handle_oauth_init as private legacy_oauth_init;
	}

	use App_Trigger_Settings;

	/**
	 * The trigger intent; built on first use.
	 *
	 * @var ClickUp_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * Returns the watched Workspaces; the live triggers' by default.
	 *
	 * @var callable|null
	 */
	private $watched = null;

	/**
	 * The take-over; built on first use.
	 *
	 * @var ClickUp_Account_Adoption|null
	 */
	private $account_adoption = null;

	/**
	 * The connection this request disconnects ({@see clickup_connection()}); false until read.
	 *
	 * @var Connection|null|false
	 */
	private $disconnect_target = false;

	/**
	 * Set the disconnected properties.
	 *
	 * @return void
	 */
	public function set_disconnected_properties() {
		// Backwards compatibility with the old redirect_param property.
		$this->redirect_param = 'user_url';
	}

	/**
	 * A connection the platform revoked reads as disconnected, so the page offers the sign-in again.
	 *
	 * @return void
	 */
	public function set_properties() {
		if ( $this->is_connected && $this->helpers->route()->is_revoked() ) {
			$this->set_is_connected( false );
			$this->set_status( '' );
		}
	}

	////////////////////////////////////////////////////////////
	// Sign-in
	////////////////////////////////////////////////////////////

	/**
	 * Start a sign-in on `/v2`, once the old take-over's cancellation is acknowledged.
	 *
	 * @param array  $data    The posted data.
	 * @param object $manager The settings manager.
	 *
	 * @return mixed
	 * @throws \RuntimeException When the platform has not acknowledged the old take-over's cancellation yet.
	 */
	protected function handle_oauth_init( $data, $manager ) {
		$this->account_adoption()->before_new_consent();

		return $this->legacy_oauth_init( $data, $manager );
	}

	/**
	 * Validate integration-specific credentials from the OAuth callback.
	 *
	 * ClickUp does not use the API vault. The proxy exchanges the auth code for
	 * an access_token directly. We validate the token on `/v2`, where the token
	 * was issued, fetch the authorized user, and merge the user data into the
	 * credentials before storage.
	 *
	 * @param array $credentials The decoded credentials from the OAuth callback.
	 *
	 * @return array The credentials merged with the authorized user data.
	 * @throws \Exception If the access token is missing or the user cannot be fetched.
	 */
	protected function validate_integration_credentials( $credentials ) {
		if ( empty( $credentials['access_token'] ) ) {
			throw new \Exception(
				esc_html_x( 'Missing access token. Please try connecting again.', 'ClickUp', 'uncanny-automator' )
			);
		}

		// Temporarily store credentials so the API caller can use them.
		$this->helpers->store_credentials( $credentials );

		try {
			// Fetch the authorized user and merge into credentials: the new token's own user, on /v2.
			$response = $this->api->on_route(
				false,
				static function ( ClickUp_Api_Caller $api ) {
					return $api->api_request( 'get_authorized_user' );
				}
			);
		} catch ( \Exception $e ) {
			// Clean up temporary credentials on failure.
			$this->helpers->delete_credentials();
			throw $e;
		}

		$user = $response['data']['user'] ?? array();

		return array_merge( $credentials, $user );
	}

	/**
	 * A `/v2` sign-in landed: its user is kept for display, and its token is taken over at once.
	 *
	 * @param array $response    The response.
	 * @param array $credentials The stored credentials.
	 *
	 * @return array
	 */
	protected function authorize_account( $response, $credentials ) {
		$this->helpers->store_account_info( ClickUp_App_Helpers::profile( $credentials ) );
		$this->account_adoption()->after_reconnect();

		return $response;
	}

	/**
	 * Get formatted account information for the connected user display.
	 *
	 * @return array
	 */
	protected function get_formatted_account_info() {
		$account = $this->helpers->get_account_info();
		$color   = ! empty( $account['color'] ) ? $account['color'] : '#7B68EE';

		return array(
			'avatar_type'    => 'text',
			'avatar_value'   => $account['initials'] ?? '',
			'avatar_styles'  => 'background-color: ' . esc_attr( $color ) . '; color: #fff; font-size: 12px;',
			'main_info'      => $account['username'] ?? '',
			'main_info_icon' => true,
			'additional'     => $account['email'] ?? '',
		);
	}

	////////////////////////////////////////////////////////////
	// Disconnect and Reconnect
	////////////////////////////////////////////////////////////

	/**
	 * End the platform connection through ClickUp's own route, so its hooks at ClickUp and its triggers are ended with
	 * it, before anything local changes.
	 *
	 * @param array $response The response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the platform did not disconnect, or the connection can't be read.
	 */
	protected function before_disconnect( $response = array(), $data = array() ) {
		$this->clickup_connection();
		$this->disconnect_v3_connection();

		return parent::before_disconnect( $response, $data );
	}

	/**
	 * `DELETE /v3/clickup/connection`, whenever the site holds a platform connection, whichever route the actions
	 * take. ClickUp's route decides which connection is ClickUp's (the take-over's while the `/v2` token is held, else
	 * the default), so once this ran the framework's own disconnect ends nothing, even when the route resolved none:
	 * its fallback, the default row, can be another ClickUp login. Once per request: Reconnect reaches here twice.
	 *
	 * @return void
	 * @throws Exception When the platform did not disconnect, or the connection can't be read.
	 */
	private function disconnect_v3_connection() {
		if ( $this->v3_disconnect_settled ) {
			return;
		}

		$connection = $this->clickup_connection();
		$service    = automator_disconnect_service();

		if ( null === $connection ) {
			// No connection of ClickUp's own: nothing to end, and the default row is not ClickUp's to guess.
			$this->v3_disconnect_settled = true;
			return;
		}

		if ( null === $service ) {
			return;
		}

		$result = $service->disconnect_through( $connection->connection_id(), ClickUp_Api_Caller::V3_ENDPOINT . '/connection' );
		if ( $result->is_failure() ) {
			throw new Exception(
				sprintf(
					/* translators: 1: app name, 2: HTTP status */
					esc_html_x( '%1$s could not be disconnected (HTTP %2$d). Please try again.', 'ClickUp', 'uncanny-automator' ),
					esc_html( $this->get_name() ),
					absint( $result->http_status() )
				)
			);
		}

		$this->v3_disconnect_settled = true;
	}

	/**
	 * The connection this request disconnects, read once, strictly, before anything in it changes: a store that can't
	 * be read would pass for no connection, and the local settings would go while the connection stays.
	 *
	 * @return Connection|null
	 * @throws Exception When the connection can't be read: nothing has changed, and the owner tries again.
	 */
	private function clickup_connection() {
		if ( false === $this->disconnect_target ) {
			try {
				$this->disconnect_target = $this->helpers->route()->strict_connection();
			} catch ( \RuntimeException $error ) {
				throw new Exception(
					sprintf(
						/* translators: %s: app name */
						esc_html_x( '%s could not be disconnected: its connection could not be read. Nothing was changed. Please try again.', 'ClickUp', 'uncanny-automator' ),
						esc_html( $this->get_name() )
					)
				);
			}
		}

		return $this->disconnect_target;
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
	 * Reconnect: settle the old take-over and end the connection through ClickUp's own route before the take-over is
	 * cancelled, as Disconnect does.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param object           $manager The settings manager.
	 *
	 * @return mixed
	 * @throws Exception When the old take-over or connection can't be settled now: nothing has changed.
	 */
	public function process_rest_request( $request, $manager ) {
		if ( 'reconnect' === (string) $request->get_param( 'action' ) && $manager->check_rest_permissions( $request ) ) {
			$this->clickup_connection();
			$this->account_adoption()->before_reconnect();
			$this->disconnect_v3_connection();
			$this->account_adoption()->before_disconnect();
			$this->account_adoption()->require_cancelled();
		}

		return parent::process_rest_request( $request, $manager );
	}

	/**
	 * Clean up cached option data after disconnecting.
	 *
	 * @param array $response The current response array.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function after_disconnect( $response = array(), $data = array() ) {
		$this->delete_option_data( $this->helpers->get_option_prefix() );
		return $response;
	}

	/**
	 * @return ClickUp_Account_Adoption
	 */
	private function account_adoption() {
		if ( null === $this->account_adoption ) {
			$this->account_adoption = new ClickUp_Account_Adoption();
		}

		return $this->account_adoption;
	}

	////////////////////////////////////////////////////////////
	// The panels
	////////////////////////////////////////////////////////////

	/**
	 * Output disconnected content.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		$this->output_revoked_notice();

		$this->output_disconnected_header(
			esc_html_x(
				'Connect Uncanny Automator to ClickUp to have WordPress site activity create tasks, add comments and more. Put Project Management workflows on autopilot by linking form submissions to new tasks, post site updates when comments are added in ClickUp, and keep users engaged with ClickUp activity.',
				'ClickUp',
				'uncanny-automator'
			)
		);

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
				'heading' => esc_html_x( 'Reconnection required', 'ClickUp', 'uncanny-automator' ),
				'content' => esc_html_x( 'ClickUp no longer accepts the login this site was connected to. Connect ClickUp again to reconnect it.', 'ClickUp', 'uncanny-automator' ),
				'class'   => 'uap-spacing-bottom',
			)
		);
	}

	/**
	 * The connected panel: the take-over's notice, another login still connected, Enable triggers, the watched
	 * Workspaces, then the one-account message.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_take_over_notice();
		$this->output_one_login_refusal();
		$this->output_trigger_switch();
		$this->output_watched_workspaces();
		$this->output_single_account_message();
	}

	/**
	 * Each Workspace Enable triggers watches: a notice when it needs the owner, else what the platform says of it.
	 *
	 * @return void
	 */
	private function output_watched_workspaces() {
		foreach ( $this->trigger_item_states() as $state ) {
			if ( Trigger_Item_State::OFF === $state['state'] ) {
				continue;
			}

			$lines = array();
			foreach ( $state['lines'] as $line ) {
				$lines[] = sprintf( '%1$s: %2$s', esc_html( $line[0] ), $line[1] );
			}
			if ( array() !== $lines ) {
				$this->alert_html(
					array(
						'type'    => 'warning',
						'content' => implode( ' ', $lines ),
						'class'   => 'uap-spacing-bottom',
					)
				);
				continue;
			}

			if ( '' !== (string) $state['tooltip'] ) {
				$this->output_subtle_panel_paragraph( sprintf( '%1$s: %2$s', esc_html( $state['name'] ), $state['tooltip'] ) );
			}
		}
	}

	////////////////////////////////////////////////////////////
	// What the trigger settings need from ClickUp
	////////////////////////////////////////////////////////////

	/**
	 * @return string
	 */
	protected function triggers_on_alert() {
		return esc_html_x( 'ClickUp triggers are now enabled.', 'ClickUp', 'uncanny-automator' );
	}

	/**
	 * @param array $workspace A watched Workspace.
	 *
	 * @return string
	 */
	protected function watched_target_item( array $workspace ) {
		return (string) ( $workspace['team'] ?? '' );
	}

	/**
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$collect = $this->watched ?? static function () {
			return ( new ClickUp_Trigger_Targets() )->collect_workspaces();
		};

		return $collect();
	}

	/**
	 * @return ClickUp_Watch_Status
	 */
	protected function watched_target_words() {
		return new ClickUp_Watch_Status();
	}

	/**
	 * @param array $workspace A watched Workspace.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $workspace ) {
		return ( new ClickUp_Watch_Status() )->visible( (string) ( $workspace['name'] ?? '' ) );
	}

	/**
	 * @param array                                                                                  $workspace A watched Workspace.
	 * @param \Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status|null $status    What the platform said of it.
	 * @param array                                                                                  $last      The last outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $workspace, $status, array $last ) {
		$words = new ClickUp_Watch_Status();

		if ( ! empty( $workspace['refused'] ) ) {
			return $words->out_of_bounds();
		}
		if ( ! empty( $workspace['not_reachable'] ) ) {
			return $words->not_reachable();
		}
		if ( ! empty( $workspace['over_limit'] ) ) {
			return $words->over_limit();
		}
		if ( null !== $status ) {
			return $words->line( $status );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}

	/**
	 * @return ClickUp_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new ClickUp_Trigger_Intent( null, null, null, null, null, null, $this->account_adoption() );
		}

		return $this->trigger_intent;
	}

	/**
	 * While the sign-in is not yet taken over, or the platform refuses it, what the take-over says.
	 *
	 * @return void
	 */
	private function output_take_over_notice() {
		if ( null !== $this->helpers->route()->connection() ) {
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
	 * Another ClickUp login the platform still holds, read from its row each time, so the warning goes once the row is
	 * gone ({@see ClickUp_One_Login}). Its Disconnect was sent once; the button sends it once more.
	 *
	 * @return void
	 */
	private function output_one_login_refusal() {
		$state = ClickUp_One_Login::keeper()->check_pending();

		if ( App_One_Login::SIGN_IN_AGAIN === $state ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Reconnection required', 'ClickUp', 'uncanny-automator' ),
					'content' => esc_html_x( 'ClickUp no longer holds the login this site was connected to. Connect ClickUp again.', 'ClickUp', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		if ( App_One_Login::CHECKING === $state ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Checking your ClickUp connection', 'ClickUp', 'uncanny-automator' ),
					'content' => esc_html_x( 'Automator is checking that ClickUp still holds this login. Reload this page in a minute.', 'ClickUp', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$logins = ClickUp_One_Login::keeper()->still_connected();
		if ( array() === $logins ) {
			return;
		}

		foreach ( $logins as $login ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Another ClickUp login is still connected', 'ClickUp', 'uncanny-automator' ),
					'content' => $this->still_connected_text( $login['name'] ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$this->output_action_button(
			'disconnect_replaced_clickup_logins',
			esc_html_x( 'Disconnect it', 'ClickUp', 'uncanny-automator' ),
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
			return esc_html_x( "A ClickUp login this site signed in to earlier is still connected and couldn't be disconnected. Disconnect it to keep one ClickUp login.", 'ClickUp', 'uncanny-automator' );
		}

		/* translators: %s: The ClickUp login's name. */
		return sprintf( esc_html_x( "%s is still connected to this site and couldn't be disconnected. Disconnect it to keep one ClickUp login.", 'ClickUp', 'uncanny-automator' ), esc_html( $name ) );
	}

	/**
	 * Disconnect it: every login a newer one replaced that the platform still holds is sent the platform's
	 * Disconnect once, under ClickUp's lock ({@see ClickUp_One_Login}). Only 200 and 404 end one; the page names any
	 * left.
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_disconnect_replaced_clickup_logins( $response = array(), $data = array() ) {
		unset( $data );

		if ( array() === ClickUp_One_Login::keeper()->end_replaced() ) {
			$this->register_success_alert( esc_html_x( 'The other ClickUp login was disconnected.', 'ClickUp', 'uncanny-automator' ) );
		} else {
			$this->register_error_alert( esc_html_x( "ClickUp couldn't disconnect the other login. Try again in a few minutes, or contact support.", 'ClickUp', 'uncanny-automator' ) );
		}

		$response['reload'] = true;

		return $response;
	}
}
