<?php
namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App_Integrations\App_One_Login;
use Uncanny_Automator\App_Integrations\Trigger_Item_State;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\App_Trigger_Settings;
use Exception;

/**
 * Class Constant_Contact_Settings
 *
 * The page signs in on `/v2/constant-contact`; the platform has no sign-in of
 * its own for Constant Contact yet. The sign-in the site holds is taken over by
 * the platform once the platform opens the take-over for the license (nobody
 * signs in again); the connected panel then holds the take-over's notice,
 * another login still connected, Enable triggers (off by default, drawn only
 * when the platform takes Constant Contact's trigger), and the account the
 * trigger watches.
 *
 * @package Uncanny_Automator
 *
 * @property Constant_Contact_App_Helpers $helpers
 * @property Constant_Contact_Api_Caller $api
 * @property Constant_Contact_Webhooks $webhooks
 */
class Constant_Contact_Settings extends App_Integration_Settings {

	/**
	 * Use OAuth trait for OAuth functionality.
	 */
	use OAuth_App_Integration {
		handle_oauth_init as legacy_oauth_init;
	}

	use App_Trigger_Settings;

	/**
	 * The trigger intent; built on first use.
	 *
	 * @var Constant_Contact_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * The take-over; built on first use.
	 *
	 * @var Constant_Contact_Account_Adoption|null
	 */
	private $account_adoption = null;

	/**
	 * Returns the watched account; the live trigger's by default.
	 *
	 * @var callable|null
	 */
	private $watched = null;

	/**
	 * The connection this request disconnects; false until read.
	 *
	 * @var \Uncanny_Automator\App\Infrastructure\Connections\Connection|null|false
	 */
	private $disconnect_target = false;

	/**
	 * Sets up the properties of the settings page.
	 *
	 * @return void
	 */
	public function set_properties() {
		// OAuth action name - using 'authorization' as per current implementation.
		$this->oauth_action = 'authorization';

		// Redirect parameter name - using 'wp_site' to preserve current behavior.
		$this->redirect_param = 'wp_site';

		// A connection the platform revoked reads as disconnected, so the page offers the sign-in again.
		if ( $this->is_connected && $this->helpers->route()->is_revoked() ) {
			$this->set_is_connected( false );
			$this->set_status( '' );
		}
	}

	/**
	 * Start a sign-in on `/v2`, once an old take-over is settled: a new sign-in is taken over only after the old
	 * take-over's cancellation is acknowledged.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $data    The posted data.
	 * @param object $manager The settings manager.
	 *
	 * @return mixed
	 * @throws Exception When the old take-over can't be settled yet.
	 */
	protected function handle_oauth_init( $data, $manager ) {
		try {
			$this->account_adoption()->before_new_consent();
		} catch ( \RuntimeException $error ) {
			throw new Exception( esc_html( $error->getMessage() ) );
		}

		return $this->legacy_oauth_init( $data, $manager );
	}

	/**
	 * Get formatted account info.
	 *
	 * @return array
	 */
	protected function get_formatted_account_info() {
		$account_info = $this->helpers->get_account_info();

		if ( empty( $account_info ) ) {
			return array();
		}

		$first_name = $account_info['first_name'] ?? '';
		$last_name  = $account_info['last_name'] ?? '';
		$name       = trim( $first_name . ' ' . $last_name );

		return array(
			'main_info'  => ! empty( $name ) ? $name : $account_info['contact_email'],
			'additional' => ! empty( $name ) ? $account_info['contact_email'] : '',
		);
	}

	/**
	 * Validate integration credentials.
	 *
	 * @param array $credentials
	 * @return array
	 * @throws Exception
	 */
	protected function validate_integration_credentials( $credentials ) {
		// Constant Contact doesn't have vault_signature like other integrations.
		if ( empty( $credentials['access_token'] ) ) {
			throw new Exception(
				esc_html_x( 'Missing access token in credentials', 'Constant Contact', 'uncanny-automator' )
			);
		}
		return $credentials;
	}

	/**
	 * Authorize account.
	 *
	 * @param array $response
	 * @param mixed $credentials
	 * @return array
	 * @throws Exception
	 */
	protected function authorize_account( $response, $credentials ) {
		// Fetch and store account info, through the tokens this sign-in stored: until after_reconnect() records the
		// sign-in, a revoked connection still sends the site's calls to `/v3`, where they are refused.
		$account_info = $this->api->on_route(
			false,
			function () {
				return $this->helpers->get_account_info();
			}
		);

		if ( empty( $account_info ) ) {
			throw new Exception( esc_html_x( 'Unable to fetch account information.', 'Constant Contact', 'uncanny-automator' ) );
		}

		// The account the sign-in is for is remembered beside its tokens, which a later refresh keeps: the sign-in is
		// remembered by it, not by the refresh token a refresh may rotate.
		$this->helpers->remember_account( $credentials, $account_info );

		// The tokens are stored: the platform takes them over, and the watched account is sent again.
		$this->account_adoption()->after_reconnect();
		$this->trigger_intent()->on_connected();

		// Return response unchanged for OAuth flow.
		return $response;
	}

	/**
	 * End the platform connection through Constant Contact's own route, which ends its triggers with it, then remove
	 * the cached option data.
	 *
	 * @param array $response The current response array
	 * @param array $data The posted data
	 *
	 * @return array Modified response array
	 * @throws Exception When the connection can't be read, or the platform did not disconnect.
	 */
	protected function before_disconnect( $response = array(), $data = array() ) {
		$this->constant_contact_connection();
		$this->disconnect_v3_connection();

		automator_delete_option( $this->helpers->get_const( 'OPTION_CUSTOM_FIELDS_REPEATER' ) );
		automator_delete_option( $this->helpers->get_const( 'OPTION_CUSTOM_FIELDS_LAST_READ' ) );

		return parent::before_disconnect( $response, $data );
	}

	/**
	 * Reconnect: end the connection through Constant Contact's own route before the take-over is cancelled, as
	 * Disconnect does: once cancelled, the adopted connection no longer routes to `/v3`.
	 *
	 * @since 8.3.0
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param object           $manager The settings manager.
	 *
	 * @return mixed
	 */
	public function process_rest_request( $request, $manager ) {
		if ( 'reconnect' === (string) $request->get_param( 'action' ) && $manager->check_rest_permissions( $request ) ) {
			$this->constant_contact_connection();
			$this->account_adoption()->before_reconnect();
			$this->disconnect_v3_connection();
			$this->account_adoption()->before_disconnect();
			$this->account_adoption()->require_cancelled();
		}

		return parent::process_rest_request( $request, $manager );
	}

	/**
	 * `DELETE /v3/constant-contact/connection`, whenever the site holds a platform connection, whichever route the
	 * actions take. Constant Contact's route decides which connection is its own, so once this ran the framework's
	 * own disconnect ends nothing. Once per request: Reconnect reaches here twice.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 * @throws Exception When the platform did not disconnect.
	 */
	private function disconnect_v3_connection() {
		if ( $this->v3_disconnect_settled ) {
			return;
		}

		$connection = $this->constant_contact_connection();
		$service    = \Uncanny_Automator\App\Infrastructure\automator_disconnect_service();

		if ( null === $connection ) {
			$this->v3_disconnect_settled = true;
			return;
		}

		if ( null === $service ) {
			return;
		}

		$result = $service->disconnect_through( $connection->connection_id(), Constant_Contact_Api_Caller::V3_ENDPOINT . '/connection' );
		if ( $result->is_failure() ) {
			throw new Exception(
				sprintf(
					/* translators: 1: app name, 2: HTTP status */
					esc_html_x( '%1$s could not be disconnected (HTTP %2$d). Please try again.', 'Constant Contact', 'uncanny-automator' ),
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
	 * @since 8.3.0
	 *
	 * @return \Uncanny_Automator\App\Infrastructure\Connections\Connection|null
	 * @throws Exception When the connection can't be read: nothing has changed, and the owner tries again.
	 */
	private function constant_contact_connection() {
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
	 * @since 8.3.0
	 *
	 * @return Exception
	 */
	private function unreadable() {
		return new Exception(
			sprintf(
				/* translators: %s: app name */
				esc_html_x( '%s could not be disconnected: its connection could not be read. Nothing was changed. Please try again.', 'Constant Contact', 'uncanny-automator' ),
				esc_html( $this->get_name() )
			)
		);
	}

	/**
	 * The platform confirmed the disconnect: cancel the take-over before the tokens are deleted.
	 *
	 * @since 8.3.0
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

	////////////////////////////////////////////////////////////
	// What the trigger settings need from Constant Contact
	////////////////////////////////////////////////////////////

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function triggers_on_alert() {
		return esc_html_x( 'Constant Contact triggers are now enabled.', 'Constant Contact', 'uncanny-automator' );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$collect = $this->watched ?? static function () {
			return ( new Constant_Contact_Trigger_Targets() )->collect_accounts();
		};

		return $collect();
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Constant_Contact_Watch_Status
	 */
	protected function watched_target_words() {
		return new Constant_Contact_Watch_Status();
	}

	/**
	 * @since 8.3.0
	 *
	 * @param array $account The watched account.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $account ) {
		return (string) ( $account['name'] ?? '' );
	}

	/**
	 * @since 8.3.0
	 *
	 * @param array                                                                                  $account The watched account.
	 * @param \Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status|null $status  What the platform said of it.
	 * @param array                                                                                  $last    The last outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $account, $status, array $last ) {
		$words = new Constant_Contact_Watch_Status();

		if ( ! empty( $account['unknown'] ) ) {
			return $words->account_unknown();
		}
		if ( null !== $status ) {
			return $words->line( $status );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Constant_Contact_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Constant_Contact_Trigger_Intent( null, null, null, null, null, null, $this->account_adoption() );
		}

		return $this->trigger_intent;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Constant_Contact_Account_Adoption
	 */
	private function account_adoption() {
		if ( null === $this->account_adoption ) {
			$this->account_adoption = new Constant_Contact_Account_Adoption();
		}

		return $this->account_adoption;
	}

	////////////////////////////////////////////////////////////
	// Templating
	////////////////////////////////////////////////////////////

	/**
	 * The page before sign-in: why it asks again when the platform revoked the connection, then the default content.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		if ( $this->helpers->route()->is_revoked() ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Reconnection required', 'Constant Contact', 'uncanny-automator' ),
					'content' => esc_html_x( 'Constant Contact no longer accepts the sign-in this site was connected with. Connect Constant Contact again.', 'Constant Contact', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$this->output_disconnected_header();
		$this->output_available_items();
	}

	/**
	 * The connected panel: the take-over's notice, another login still connected, Enable triggers, the watched
	 * account, then the one-account message.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_take_over_notice();
		$this->output_one_login_refusal();
		$this->output_trigger_switch();
		$this->output_watched_account();
		$this->output_single_account_message();
	}

	/**
	 * While the sign-in is not yet taken over, or the platform refuses it, what the take-over says.
	 *
	 * @since 8.3.0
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
	 * The account Enable triggers watches: a notice when it needs the owner, else what the platform says of it.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_watched_account() {
		foreach ( $this->trigger_item_states() as $state ) {
			if ( Trigger_Item_State::OFF === $state['state'] ) {
				continue;
			}

			$lines = array_column( $state['lines'], 1 );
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
				$this->output_subtle_panel_paragraph( $state['tooltip'] );
			}
		}
	}

	/**
	 * Another Constant Contact login the platform still holds, read from its row each time, so the warning goes once
	 * the row is gone ({@see Constant_Contact_One_Login}). Its Disconnect was sent once; the button sends it once more.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_one_login_refusal() {
		$state = Constant_Contact_One_Login::keeper()->check_pending();

		if ( App_One_Login::KEPT === $state ) {
			$this->trigger_intent()->on_connected();
		}

		if ( App_One_Login::SIGN_IN_AGAIN === $state ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Reconnection required', 'Constant Contact', 'uncanny-automator' ),
					'content' => esc_html_x( 'Constant Contact no longer holds the account this site was connected to. Connect Constant Contact again.', 'Constant Contact', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		if ( App_One_Login::CHECKING === $state ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Checking your Constant Contact connection', 'Constant Contact', 'uncanny-automator' ),
					'content' => esc_html_x( "Automator is checking that Constant Contact still holds this account. Reload this page in a minute. Constant Contact triggers turn on once it's confirmed.", 'Constant Contact', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$logins = Constant_Contact_One_Login::keeper()->still_connected();
		if ( array() === $logins ) {
			return;
		}

		foreach ( $logins as $login ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Another Constant Contact account is still connected', 'Constant Contact', 'uncanny-automator' ),
					'content' => $this->still_connected_text( $login['name'] ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$this->output_action_button(
			'disconnect_replaced_constant_contact_logins',
			esc_html_x( 'Disconnect it', 'Constant Contact', 'uncanny-automator' ),
			array(
				'color' => 'secondary',
				'class' => 'uap-spacing-bottom',
			)
		);
	}

	/**
	 * The warning's sentence for one login still connected.
	 *
	 * @since 8.3.0
	 *
	 * @param string $name The login's name, or ''.
	 *
	 * @return string Escaped.
	 */
	private function still_connected_text( $name ) {
		if ( '' === $name ) {
			return esc_html_x( "A Constant Contact account this site was connected to earlier is still connected and couldn't be disconnected. Disconnect it to keep one Constant Contact account.", 'Constant Contact', 'uncanny-automator' );
		}

		/* translators: %s: The Constant Contact account's name. */
		return sprintf( esc_html_x( "%s is still connected to this site and couldn't be disconnected. Disconnect it to keep one Constant Contact account.", 'Constant Contact', 'uncanny-automator' ), esc_html( $name ) );
	}

	/**
	 * Disconnect it: every login a newer one replaced that the platform still holds is sent the platform's Disconnect
	 * once, under the app's lock ({@see Constant_Contact_One_Login}). Only 200 and 404 end one; the page names any left.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_disconnect_replaced_constant_contact_logins( $response = array(), $data = array() ) {
		unset( $data );

		if ( array() === Constant_Contact_One_Login::keeper()->end_replaced() ) {
			$this->register_success_alert( esc_html_x( 'The other Constant Contact account was disconnected.', 'Constant Contact', 'uncanny-automator' ) );
		} else {
			$this->register_error_alert( esc_html_x( "Constant Contact couldn't disconnect the other account. Try again in a few minutes, or contact support.", 'Constant Contact', 'uncanny-automator' ) );
		}

		$response['reload'] = true;

		return $response;
	}
}
