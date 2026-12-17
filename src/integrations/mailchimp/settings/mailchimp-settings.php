<?php
/**
 * Creates the settings page
 */

namespace Uncanny_Automator\Integrations\Mailchimp;

use Exception;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App_Integrations\App_One_Login;
use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\Premium_Integration_Webhook_Settings;

use function Uncanny_Automator\App\Infrastructure\automator_disconnect_service;

/**
 * Mailchimp_Settings
 *
 * The sign-in stays on `/v2`, as before, and its token is taken over at once
 * ({@see Mailchimp_Account_Adoption}); a site that signed in earlier is taken
 * over with no new sign-in. The connected panel holds the take-over's notice
 * and a login a newer one replaced. Disconnect ends the platform connection
 * through Mailchimp's own route.
 *
 * @property Mailchimp_App_Helpers $helpers
 * @property Mailchimp_Api_Caller $api
 * @property Mailchimp_Webhooks $webhooks
 */
class Mailchimp_Settings extends App_Integration_Settings {

	use OAuth_App_Integration {
		OAuth_App_Integration::handle_oauth_init as private legacy_oauth_init;
	}
	use Premium_Integration_Webhook_Settings;

	/**
	 * The take-over; built on first use.
	 *
	 * @var Mailchimp_Account_Adoption|null
	 */
	private $account_adoption = null;

	/**
	 * The trigger intent; built on first use.
	 *
	 * @var Mailchimp_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * The connection this request disconnects ({@see mailchimp_connection()}); false until read.
	 *
	 * @var Connection|null|false
	 */
	private $disconnect_target = false;

	/**
	 * Set properties. A connection the platform revoked reads as disconnected, so the page offers the sign-in again.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Set OAuth action name for Mailchimp (trait default is 'authorization_request').
		$this->oauth_action = 'mailchimp_authorization_request';

		// Register webhook hooks for cleanup on disconnect.
		$this->register_webhook_hooks();

		if ( $this->is_connected && $this->helpers->route()->is_revoked() ) {
			$this->set_is_connected( false );
			$this->set_status( '' );
		}
	}

	////////////////////////////////////////////////////////////
	// Sign-in and take-over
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
	 * A `/v2` sign-in landed: its token is taken over at once.
	 *
	 * @param array $response    The response.
	 * @param array $credentials The stored credentials.
	 *
	 * @return array
	 */
	protected function authorize_account( $response, $credentials ) {
		unset( $credentials );
		$this->account_adoption()->after_reconnect();

		return $response;
	}

	/**
	 * @return Mailchimp_Account_Adoption
	 */
	private function account_adoption() {
		if ( null === $this->account_adoption ) {
			$this->account_adoption = new Mailchimp_Account_Adoption();
		}

		return $this->account_adoption;
	}

	/**
	 * Get formatted account information for connected user info display.
	 *
	 * @return array Formatted account information for UI display.
	 */
	protected function get_formatted_account_info() {
		$account_info = $this->helpers->get_account_info();
		$name         = $account_info['name'] ?? '';
		$email        = $account_info['email'] ?? '';

		// Use name if available, fallback to email.
		$display_name = ! empty( $name ) ? $name : $email;
		$display_name = ! empty( $display_name )
			? $display_name
			: esc_html_x( 'Mailchimp User', 'Mailchimp', 'uncanny-automator' );

		return array(
			'avatar_type'    => 'text',
			'avatar_value'   => strtoupper( substr( $display_name, 0, 1 ) ),
			'main_info'      => $display_name,
			'main_info_icon' => true,
			'additional'     => $email,
		);
	}

	/**
	 * Register connected options.
	 *
	 * @return void
	 */
	protected function register_connected_options() {
		$this->register_webhook_options();
	}

	/**
	 * Validate Mailchimp OAuth credentials.
	 *
	 * Mailchimp doesn't use the vault system - credentials are returned directly
	 * from the OAuth flow. Validates required fields are present.
	 *
	 * @param array $credentials The credentials from OAuth response.
	 *
	 * @return array Validated credentials.
	 * @throws \Exception If required credentials are missing.
	 */
	protected function validate_integration_credentials( $credentials ) {
		// Validate access_token is present.
		if ( empty( $credentials['access_token'] ) ) {
			throw new \Exception(
				esc_html_x( 'Invalid OAuth response: missing access token.', 'Mailchimp', 'uncanny-automator' )
			);
		}

		// Validate datacenter is present (required for API calls).
		if ( empty( $credentials['dc'] ) ) {
			throw new \Exception(
				esc_html_x( 'Invalid OAuth response: missing datacenter information.', 'Mailchimp', 'uncanny-automator' )
			);
		}

		return $credentials;
	}

	/**
	 * Before save settings.
	 *
	 * @param array $response Current response.
	 * @param array $data Posted data.
	 *
	 * @return array
	 */
	protected function before_save_settings( $response = array(), $data = array() ) {
		$intent = $this->trigger_intent();
		if ( ! $intent->available() ) {
			// The platform doesn't take Mailchimp's triggers yet: the switch runs the hand-pasted webhook alone, as before.
			return $this->handle_webhook_status_before_save( $response, $data );
		}

		// The stored switch, never the page's.
		$current = $intent->switch_on();
		$posted  = (bool) $this->get_data_option( $this->webhooks->get_webhooks_enabled_option_name(), $data );

		if ( $current && ! $posted ) {
			$intent->turn_off();
			( new Mailchimp_Trigger_Move() )->forget();
		}

		$response = $this->handle_webhook_status_before_save( $response, $data );

		if ( ! $current && $posted ) {
			// Registers the audiences first; a refusal throws and keeps the switch off.
			$intent->turn_on();
			( new Mailchimp_Trigger_Move() )->schedule_soon();
			unset( $response['alert'] );
			$response['reload'] = true;
		}

		return $response;
	}

	/**
	 * The trigger intent, built once.
	 *
	 * @since 8.3.0
	 *
	 * @return Mailchimp_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Mailchimp_Trigger_Intent();
		}

		return $this->trigger_intent;
	}

	////////////////////////////////////////////////////////////
	// Disconnect and Reconnect
	////////////////////////////////////////////////////////////

	/**
	 * End the platform connection through Mailchimp's own route before anything local changes.
	 *
	 * @param array $response The response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the platform did not disconnect, or the connection can't be read.
	 */
	protected function before_disconnect( $response = array(), $data = array() ) {
		$this->mailchimp_connection();
		$this->disconnect_v3_connection();

		return parent::before_disconnect( $response, $data );
	}

	/**
	 * `DELETE /v3/mailchimp/connection`, whenever the site holds a platform connection, whichever route the actions
	 * take. Mailchimp's route decides which connection is Mailchimp's, so once this ran the framework's own
	 * disconnect ends nothing, even when the route resolved none. Once per request: Reconnect reaches here twice.
	 *
	 * @return void
	 * @throws Exception When the platform did not disconnect, or the connection can't be read.
	 */
	private function disconnect_v3_connection() {
		if ( $this->v3_disconnect_settled ) {
			return;
		}

		$connection = $this->mailchimp_connection();
		$service    = automator_disconnect_service();

		if ( null === $connection ) {
			$this->v3_disconnect_settled = true;
			return;
		}

		if ( null === $service ) {
			return;
		}

		$result = $service->disconnect_through( $connection->connection_id(), Mailchimp_Api_Caller::V3_ENDPOINT . '/connection' );
		if ( $result->is_failure() ) {
			throw new Exception(
				sprintf(
					/* translators: 1: app name, 2: HTTP status */
					esc_html_x( '%1$s could not be disconnected (HTTP %2$d). Please try again.', 'Mailchimp', 'uncanny-automator' ),
					esc_html( $this->get_name() ),
					absint( $result->http_status() )
				)
			);
		}

		$this->v3_disconnect_settled = true;
	}

	/**
	 * The connection this request disconnects, read once, strictly, before anything in it changes.
	 *
	 * @return Connection|null
	 * @throws Exception When the connection can't be read: nothing has changed, and the owner tries again.
	 */
	private function mailchimp_connection() {
		if ( false === $this->disconnect_target ) {
			try {
				$this->disconnect_target = $this->helpers->route()->strict_connection();
			} catch ( \RuntimeException $error ) {
				throw new Exception(
					sprintf(
						/* translators: %s: app name */
						esc_html_x( '%s could not be disconnected: its connection could not be read. Nothing was changed. Please try again.', 'Mailchimp', 'uncanny-automator' ),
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
	 * Reconnect: settle the old take-over and end the connection through Mailchimp's own route before the take-over
	 * is cancelled, as Disconnect does.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param object           $manager The settings manager.
	 *
	 * @return mixed
	 * @throws Exception When the old take-over or connection can't be settled now: nothing has changed.
	 */
	public function process_rest_request( $request, $manager ) {
		if ( 'reconnect' === (string) $request->get_param( 'action' ) && $manager->check_rest_permissions( $request ) ) {
			$this->mailchimp_connection();
			$this->account_adoption()->before_reconnect();
			$this->disconnect_v3_connection();
			$this->account_adoption()->before_disconnect();
			$this->account_adoption()->require_cancelled();
		}

		return parent::process_rest_request( $request, $manager );
	}

	/**
	 * Cleanup cached data after disconnecting.
	 *
	 * Deletes all Mailchimp cached options by prefix. This ensures complete
	 * cleanup even if lists were deleted in Mailchimp and would otherwise
	 * leave orphaned options in the database.
	 *
	 * @param array $response The current response array.
	 * @param array $data     The posted data.
	 *
	 * @return array Modified response array.
	 */
	protected function after_disconnect( $response = array(), $data = array() ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Automator's own table; no WordPress API for it. Write; must not be cached.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}uap_options WHERE option_name LIKE %s",
				'automator\_mailchimp\_%'
			)
		);

		// What moved and its read are this connection's; the next connection reads its own.
		( new Mailchimp_Trigger_Move() )->forget();

		return $response;
	}

	/**
	 * Output main disconnected content.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		$this->output_revoked_notice();

		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to Mailchimp to better engage with your customers. Add contacts, manage tags, and create campaigns based on user activity on your WordPress site, or automatically trigger actions when users are added or tagged in Mailchimp.', 'Mailchimp', 'uncanny-automator' )
		);

		$this->output_available_items();
	}

	/**
	 * Output main connected content.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_take_over_notice();
		$this->output_one_login_refusal();
		$this->output_single_account_message();
		$this->output_panel_separator();
		$this->output_webhook_settings();
	}

	/**
	 * While the connection the site used is revoked, why the page asks to connect again.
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
				'heading' => esc_html_x( 'Reconnection required', 'Mailchimp', 'uncanny-automator' ),
				'content' => esc_html_x( 'Mailchimp no longer accepts the account this site was connected to. Connect Mailchimp again to reconnect it.', 'Mailchimp', 'uncanny-automator' ),
				'class'   => 'uap-spacing-bottom',
			)
		);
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
	 * Another Mailchimp login the platform still holds ({@see Mailchimp_One_Login}). Its Disconnect was sent once; the
	 * button sends it once more.
	 *
	 * @return void
	 */
	private function output_one_login_refusal() {
		$state = Mailchimp_One_Login::keeper()->check_pending();

		if ( App_One_Login::SIGN_IN_AGAIN === $state ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Reconnection required', 'Mailchimp', 'uncanny-automator' ),
					'content' => esc_html_x( 'Mailchimp no longer holds the account this site was connected to. Connect Mailchimp again.', 'Mailchimp', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		if ( App_One_Login::CHECKING === $state ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Checking your Mailchimp connection', 'Mailchimp', 'uncanny-automator' ),
					'content' => esc_html_x( 'Automator is checking that Mailchimp still holds this account. Reload this page in a minute.', 'Mailchimp', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$logins = Mailchimp_One_Login::keeper()->still_connected();
		if ( array() === $logins ) {
			return;
		}

		foreach ( $logins as $login ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Another Mailchimp account is still connected', 'Mailchimp', 'uncanny-automator' ),
					'content' => $this->still_connected_text( $login['name'] ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$this->output_action_button(
			'disconnect_replaced_mailchimp_logins',
			esc_html_x( 'Disconnect it', 'Mailchimp', 'uncanny-automator' ),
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
			return esc_html_x( "A Mailchimp account this site connected earlier is still connected and couldn't be disconnected. Disconnect it to keep one Mailchimp account.", 'Mailchimp', 'uncanny-automator' );
		}

		/* translators: %s: The Mailchimp account's name. */
		return sprintf( esc_html_x( "%s is still connected to this site and couldn't be disconnected. Disconnect it to keep one Mailchimp account.", 'Mailchimp', 'uncanny-automator' ), esc_html( $name ) );
	}

	/**
	 * Disconnect it: every login a newer one replaced that the platform still holds is sent the platform's Disconnect
	 * once. Only 200 and 404 end one; the page names any left.
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_disconnect_replaced_mailchimp_logins( $response = array(), $data = array() ) {
		unset( $data );

		if ( array() === Mailchimp_One_Login::keeper()->end_replaced() ) {
			$this->register_success_alert( esc_html_x( 'The other Mailchimp account was disconnected.', 'Mailchimp', 'uncanny-automator' ) );
		} else {
			$this->register_error_alert( esc_html_x( "Mailchimp couldn't disconnect the other account. Try again in a few minutes, or contact support.", 'Mailchimp', 'uncanny-automator' ) );
		}

		$response['reload'] = true;

		return $response;
	}

	/**
	 * Output the webhook content.
	 *
	 * @return void
	 */
	public function output_webhook_content() {
		$intent = $this->trigger_intent();
		$intent->refresh_availability();
		if ( $intent->available() ) {
			$this->output_retired_webhook_notice();
			$this->output_watched_audiences();
			return;
		}

		$this->output_webhook_instructions(
			array(
				'sections' => array(
					array(
						'type'    => 'text',
						'content' => sprintf(
							// translators: %1$s is a link to the Knowledge Base article.
							esc_html_x( "Enabling Mailchimp triggers requires setting up a webhook in your Mailchimp account using the URL below. A few steps and you'll be up and running in no time. Visit our %1\$s for simple instructions.", 'Mailchimp', 'uncanny-automator' ),
							$this->get_escaped_link(
								automator_utm_parameters( 'https://automatorplugin.com/knowledge-base/mailchimp-wordpress-triggers/', 'settings', 'mailchimp-triggers-kb_article' ),
								esc_html_x( 'Knowledge Base article', 'Mailchimp', 'uncanny-automator' )
							)
						),
					),
					array(
						'type'   => 'field',
						'config' => array(
							'value'             => $this->webhooks->get_authorized_url(),
							'label'             => esc_attr_x( 'Webhook URL', 'Mailchimp', 'uncanny-automator' ),
							'disabled'          => true,
							'copy-to-clipboard' => true,
						),
					),
					$this->get_webhook_regeneration_button(),
				),
			)
		);
	}

	/**
	 * Once an audience moved to the platform's delivery, the webhook pasted into it is no longer used: ask the owner to
	 * delete it in Mailchimp. Automator never changes or deletes it.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_retired_webhook_notice() {
		$retired = ( new Mailchimp_Trigger_Move() )->retired_webhooks();
		if ( array() === $retired ) {
			return;
		}

		$connection = $this->trigger_intent()->connection();
		$kept       = null === $connection ? null : Mailchimp_Audiences::kept( $connection->connection_id() );
		$names      = array();
		foreach ( $retired as $list_id ) {
			$names[] = esc_html( (string) ( $kept['audiences'][ $list_id ] ?? $list_id ) );
		}

		$this->alert_html(
			array(
				'type'    => 'info',
				'heading' => esc_html_x( 'You can delete your old Mailchimp webhook', 'Mailchimp', 'uncanny-automator' ),
				'content' => sprintf(
					/* translators: %s: the audiences' names, separated by commas. */
					esc_html_x( 'Automator now receives Mailchimp events for these audiences on its own: %s. The webhook you added to each of them for Automator (Audience › Settings › Webhooks) is no longer used. You can delete it in Mailchimp.', 'Mailchimp', 'uncanny-automator' ),
					implode( ', ', $names )
				),
				'class'   => 'uap-spacing-bottom',
			)
		);
	}

	/**
	 * Each audience the live triggers watch, with what the platform says of it, while the triggers are on.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_watched_audiences() {
		$intent = $this->trigger_intent();
		if ( ! $intent->switch_on() ) {
			return;
		}

		$this->read_audiences_again();

		$audiences = ( new Mailchimp_Trigger_Targets() )->collect_audiences();
		if ( array() === $audiences ) {
			return;
		}

		$words    = new Mailchimp_Watch_Status();
		$revoked  = $intent->connection_revoked();
		$statuses = $revoked ? array() : $intent->target_statuses();
		$last     = $intent->last_outcome();
		$rows     = array();
		foreach ( $audiences as $key => $audience ) {
			$rows[] = array(
				'id'          => (string) $audience['list_id'],
				'columns'     => array(
					'audience' => array(
						'options' => array(
							array(
								'type' => 'text',
								'data' => esc_html( $words->visible( (string) $audience['name'] ) ),
							),
						),
					),
				),
				'description' => esc_html( $this->audience_line( $audience, $statuses[ $key ] ?? null, $last, $revoked, $words ) ),
			);
		}

		$this->output_settings_table(
			array(
				array(
					'key'    => 'audience',
					'header' => esc_html_x( 'Watched audiences', 'Mailchimp', 'uncanny-automator' ),
				),
			),
			$rows,
			'table',
			false
		);
	}

	/**
	 * Read the account's audiences again when the last read is more than five minutes old, so "Any audience" takes
	 * in an audience made in Mailchimp since; the targets are sent again when they changed.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function read_audiences_again() {
		$connection = $this->trigger_intent()->connection();
		$kept       = null === $connection ? null : Mailchimp_Audiences::kept( $connection->connection_id() );
		if ( null === $connection || ( null !== $kept && time() - $kept['read_at'] < 5 * MINUTE_IN_SECONDS ) ) {
			return;
		}

		try {
			$this->api->get_lists();
		} catch ( Exception $e ) {
			return;
		}

		$this->trigger_intent()->on_recipe_changed();
	}

	/**
	 * The line under a watched audience.
	 *
	 * @since 8.3.0
	 *
	 * @param array                                                                         $audience The audience.
	 * @param \Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status|null $status   What the platform said of it.
	 * @param array                                                                         $last     The last sync's outcome.
	 * @param bool                                                                          $revoked  Whether the connection was refused.
	 * @param Mailchimp_Watch_Status                                                        $words    The words.
	 *
	 * @return string
	 */
	private function audience_line( array $audience, $status, array $last, $revoked, Mailchimp_Watch_Status $words ) {
		if ( $revoked ) {
			return $words->revoked();
		}
		if ( $audience['unlisted'] ) {
			return $words->unlisted();
		}
		if ( $audience['over_limit'] ) {
			return $words->over_limit();
		}
		if ( null !== $status ) {
			return $words->line( $status );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}
}
