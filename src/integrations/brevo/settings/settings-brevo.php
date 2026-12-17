<?php
/**
 * Creates the settings page
 *
 * @since   4.15.1.1
 * @version 4.15.1.1
 * @package Uncanny_Automator
 * @author  Curt K.
 */

namespace Uncanny_Automator\Integrations\Brevo;

use Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Outbound_Addresses_Client;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure_Message;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration_Status;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Value_Objects\Outbound_Addresses;
use Uncanny_Automator\App_Integrations\App_One_Login;
use Uncanny_Automator\App_Integrations\Trigger_Item_State;
use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\App_Trigger_Settings;

/**
 * Brevo_Settings
 *
 * The page connects with an API key. The key the site already holds is taken
 * over by the platform (nobody connects again); the connected panel then holds
 * the take-over's notice, Enable triggers (off by default, drawn only when the
 * platform takes Brevo's trigger), the Brevo account the trigger watches, and
 * Brevo's own words while Brevo refuses the key and the connection stays.
 *
 * While Brevo blocks the platform's IP address, the page says how to allow it,
 * and its button asks the platform for its addresses
 * ({@see handle_show_platform_addresses()}): they are shown only after the
 * click, asked for again on every click, and never stored.
 *
 * @property Brevo_App_Helpers $helpers
 * @property Brevo_Api_Caller $api
 * @property Brevo_Webhooks $webhooks
 */
class Brevo_Settings extends App_Integration_Settings {

	use App_Trigger_Settings;

	/**
	 * Account Details.
	 *
	 * @var mixed $account - false if not connected or array of account details
	 */
	protected $account;

	/**
	 * The trigger intent; built on first use.
	 *
	 * @var Brevo_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * The take-over; built on first use.
	 *
	 * @var Brevo_Account_Adoption|null
	 */
	private $account_adoption = null;

	/**
	 * Returns the watched account; the live trigger's by default.
	 *
	 * @var callable|null
	 */
	private $watched = null;

	/**
	 * Asks the platform for its IP addresses; built on first use.
	 *
	 * @var Outbound_Addresses_Client|null
	 */
	private $outbound_addresses = null;

	/**
	 * Returns where this site's registration stands; the site's registration by default.
	 *
	 * @since 8.3.0
	 *
	 * @var (callable(): Registration_Status)|null
	 */
	private $registration_status = null;

	/**
	 * The connection this request disconnects; false until read.
	 *
	 * @var \Uncanny_Automator\App\Infrastructure\Connections\Connection|null|false
	 */
	private $disconnect_target = false;

	/**
	 * Register the options.
	 *
	 * @return void
	 */
	public function register_disconnected_options() {
		// Existing API key field.
		$this->register_option( $this->helpers->get_const( 'API_KEY_OPTION' ) );
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action(
			'automator_app_settings_brevo_before_disconnected_panel',
			array( $this, 'maybe_add_api_key_error_alert' )
		);
		add_action(
			'automator_app_settings_brevo_before_connected_panel',
			array( $this, 'maybe_add_connected_error_alert' )
		);
	}

	/**
	 * Sets up the properties of the settings page
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->account = $this->helpers->get_saved_account_details();

		// A connection the platform revoked reads as disconnected, so the page asks for the key again.
		if ( $this->is_connected && $this->helpers->route()->is_revoked() ) {
			$this->set_is_connected( false );
			$this->set_status( '' );
		}
	}

	/**
	 * Called before authorization is attempted
	 *
	 * @param array $response The current response array
	 * @param array $data The posted data
	 *
	 * @return array
	 */
	protected function before_authorization( $response = array(), $data = array() ) {
		// A new key can be taken over only after the old take-over's cancellation is acknowledged.
		try {
			$this->account_adoption()->before_new_consent();
		} catch ( \RuntimeException $error ) {
			throw new Exception( esc_html( $error->getMessage() ) );
		}

		// Clear any existing account data before attempting to authorize
		$this->helpers->delete_account_info();

		return $response;
	}

	/**
	 * Called after options are saved
	 *
	 * @param array $response The current response array
	 * @param array $options The stored option data
	 *
	 * @return array
	 */
	protected function authorize_account( $response = array(), $options = array() ) {
		// Validate the account details.
		$this->account = $this->helpers->get_saved_account_details();

		// The key is stored: the platform takes it over, and the watched account is sent again.
		$this->account_adoption()->after_reconnect();
		$this->trigger_intent()->on_connected();

		return $response;
	}

	/**
	 * Called after successful authorization
	 *
	 * @param array $options The stored option data
	 * @param array $response The current response array
	 *
	 * @return array
	 */
	protected function after_authorization( $response = array(), $options = array() ) {
		if ( ! empty( $this->account['status'] ) ) {
			// Pre-warm the app-option cache for each data source.
			foreach ( $this->get_transient_config() as $key => $item ) {
				$this->api->{ $item['api_method'] }();
			}
		}

		return $response;
	}

	/**
	 * Get formatted account information for connected user info display
	 *
	 * @return array Formatted account information for UI display
	 */
	protected function get_formatted_account_info() {
		return array(
			'main_info'  => $this->account['company'] ?? '',
			'additional' => ! empty( $this->account['email'] ) ? sprintf(
				// translators: %1$s Email address
				esc_html_x( 'Account email: %1$s', 'Brevo', 'uncanny-automator' ),
				esc_html( $this->account['email'] )
			) : '',
		);
	}

	/**
	 * Called after disconnecting the integration has been validated.
	 *
	 * @param array $response The current response array
	 * @param array $data The posted data
	 *
	 * @return array
	 */
	protected function after_disconnect( $response = array(), $data = array() ) {
		// Clear all cached data sources.
		foreach ( array_keys( $this->get_transient_config() ) as $key ) {
			$this->helpers->delete_prefixed_app_option( $key );
		}

		return $response;
	}

	/**
	 * End the platform connection through Brevo's own route, so its webhook at
	 * Brevo and its triggers are ended with it.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the platform did not disconnect.
	 */
	protected function before_disconnect( $response = array(), $data = array() ) {
		$this->brevo_connection();
		$this->disconnect_v3_connection();

		return parent::before_disconnect( $response, $data );
	}

	/**
	 * `DELETE /v3/brevo/connection`, whenever the site holds a platform connection: it ends Brevo's webhook with the
	 * connection, whichever route the actions take. Brevo's route decides which connection is Brevo's, so once this ran
	 * the framework's own disconnect ends nothing. Once per request.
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

		$connection = $this->brevo_connection();
		$service    = \Uncanny_Automator\App\Infrastructure\automator_disconnect_service();

		if ( null === $connection ) {
			// No connection of Brevo's own: nothing to end.
			$this->v3_disconnect_settled = true;
			return;
		}

		if ( null === $service ) {
			return;
		}

		$result = $service->disconnect_through( $connection->connection_id(), Brevo_Api_Caller::V3_ENDPOINT . '/connection' );
		if ( $result->is_failure() ) {
			throw new Exception(
				sprintf(
					/* translators: 1: app name, 2: HTTP status */
					esc_html_x( '%1$s could not be disconnected (HTTP %2$d). Please try again.', 'Brevo', 'uncanny-automator' ),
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
	private function brevo_connection() {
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
				esc_html_x( '%s could not be disconnected: its connection could not be read. Nothing was changed. Please try again.', 'Brevo', 'uncanny-automator' ),
				esc_html( $this->get_name() )
			)
		);
	}

	/**
	 * The platform confirmed the disconnect: cancel the take-over before the key is deleted.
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
	// What the trigger settings need from Brevo
	////////////////////////////////////////////////////////////

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function triggers_on_alert() {
		return esc_html_x( 'Brevo triggers are now enabled.', 'Brevo', 'uncanny-automator' );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$collect = $this->watched ?? static function () {
			return ( new Brevo_Trigger_Targets() )->collect_accounts();
		};

		return $collect();
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Brevo_Watch_Status
	 */
	protected function watched_target_words() {
		return new Brevo_Watch_Status();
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
		$words = new Brevo_Watch_Status();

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
	 * @return Brevo_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Brevo_Trigger_Intent( null, null, null, null, null, null, $this->account_adoption() );
		}

		return $this->trigger_intent;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Brevo_Account_Adoption
	 */
	private function account_adoption() {
		if ( null === $this->account_adoption ) {
			$this->account_adoption = new Brevo_Account_Adoption();
		}

		return $this->account_adoption;
	}

	/**
	 * Maybe add the API key error alert.
	 *
	 * @return void
	 */
	public function maybe_add_api_key_error_alert() {
		// No errors to display.
		if ( empty( $this->account['error'] ?? '' ) ) {
			return;
		}

		// Brevo blocks the platform's IP address: how to allow it.
		if ( 'unauthorized-ip' === $this->account['error'] ) {
			$this->add_address_alert();
			return;
		}

		// Show alert for other errors.
		$this->add_alert(
			array(
				'type'    => 'error',
				'heading' => esc_attr_x( 'Unable to connect to Brevo', 'Brevo', 'uncanny-automator' ),
				'content' => $this->account['error'],
			)
		);
	}

	/**
	 * While the connection stays, Brevo's own words about the key (for example "API Key is not enabled"), or the
	 * address steps when Brevo blocks the platform's address.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function maybe_add_connected_error_alert() {
		$error = (string) ( $this->account['error'] ?? '' );

		// Brevo blocks the platform's IP address: on the account read, or on the take-over of the key.
		if ( 'unauthorized-ip' === $error || ( '' === $error && $this->account_adoption()->waits_for_vendor_address() ) ) {
			$this->add_address_alert();
			return;
		}

		if ( '' === $error ) {
			return;
		}

		$this->add_alert(
			array(
				'type'    => 'warning',
				'heading' => esc_attr_x( 'Brevo reported a problem', 'Brevo', 'uncanny-automator' ),
				'content' => esc_html( $error ),
			)
		);
	}

	/**
	 * The alert while Brevo blocks the platform's IP address: allow the platform's addresses in Brevo, with the button
	 * that shows them, or turn the blocking off. No address is on the page until the button is clicked.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function add_address_alert() {
		ob_start();
		$this->output_action_button(
			'show_platform_addresses',
			esc_html_x( "Show the platform's IP addresses", 'Brevo', 'uncanny-automator' ),
			array( 'color' => 'secondary' )
		);
		$button = (string) ob_get_clean();

		$content  = esc_html_x( "Brevo is refusing Automator's requests because your Brevo account blocks IP addresses it doesn't know. Do one of these, then try again:", 'Brevo', 'uncanny-automator' );
		$content .= $this->generate_steps_list(
			array(
				sprintf(
					// translators: %s: Link to Brevo security page
					esc_html_x( "Add the platform's IP addresses to %s in your Brevo account.", 'Brevo', 'uncanny-automator' ),
					$this->helpers->get_authorized_ips_link()
				) . '<br>' . $button,
				sprintf(
					// translators: %1$s: Link to Brevo security page, %2$s: Deactivate blocking text
					esc_html_x( 'Or turn the blocking off: go to %1$s in your Brevo account and click %2$s.', 'Brevo', 'uncanny-automator' ),
					$this->helpers->get_authorized_ips_link(),
					'<strong>' . esc_html_x( 'Deactivate blocking', 'Brevo', 'uncanny-automator' ) . '</strong>'
				),
			)
		);

		$this->add_alert(
			array(
				'type'    => 'error',
				'heading' => esc_attr_x( "Brevo is blocking Automator's IP addresses", 'Brevo', 'uncanny-automator' ),
				'content' => $content,
			)
		);
	}

	/**
	 * REST action `show_platform_addresses`: ask the platform for its IP addresses now, and show them under the alert.
	 * Asked again on every click and never stored; the addresses leave the page with the owner.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The framework's default response.
	 * @param array $data     The posted data; unused.
	 *
	 * @return array
	 */
	public function handle_show_platform_addresses( $response = array(), $data = array() ) {
		// The page sets the notice as text, never as HTML: an escaped apostrophe would show as "&#039;".
		$response['notice'] = array_map(
			static function ( $words ) {
				return wp_specialchars_decode( $words, ENT_QUOTES );
			},
			$this->platform_addresses_notice( $this->outbound_addresses()->read() )
		);

		return $response;
	}

	/**
	 * What the page shows for the platform's answer, in plain text.
	 *
	 * @since 8.3.0
	 *
	 * @param Outbound_Addresses $answer The platform's answer.
	 *
	 * @return array{type: string, heading: string, content: string}
	 */
	private function platform_addresses_notice( Outbound_Addresses $answer ) {
		switch ( $answer->state() ) {
			case Outbound_Addresses::LISTED:
				$lines = array();
				foreach ( $answer->addresses() as $row ) {
					$lines[] = sprintf(
						// translators: 1: IP address, 2: what it is used for, such as "actions"
						esc_html_x( '%1$s (%2$s)', 'Brevo', 'uncanny-automator' ),
						esc_html( $row['address'] ),
						$this->address_use( $row['used_for'] )
					);
				}

				return array(
					'type'    => 'warning',
					'heading' => esc_html_x( "The platform's IP addresses", 'Brevo', 'uncanny-automator' ),
					'content' => implode( ', ', $lines ) . '. ' . esc_html_x( 'If your Brevo account blocks unknown IP addresses, add all of these to its authorised IPs.', 'Brevo', 'uncanny-automator' ),
				);

			case Outbound_Addresses::NOT_AVAILABLE:
				return array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'IP addresses not available', 'Brevo', 'uncanny-automator' ),
					'content' => esc_html_x( "The platform's IP addresses aren't available. Contact support for them, or turn off the blocking of unknown IP addresses in Brevo.", 'Brevo', 'uncanny-automator' ),
				);

			case Outbound_Addresses::REFUSED:
				return array(
					'type'    => 'error',
					'heading' => esc_html_x( "The IP addresses couldn't be shown", 'Brevo', 'uncanny-automator' ),
					'content' => $this->refused_addresses_reason(),
				);

			default:
				return array(
					'type'    => 'error',
					'heading' => esc_html_x( "The IP addresses couldn't be shown", 'Brevo', 'uncanny-automator' ),
					'content' => esc_html_x( "Automator couldn't reach the platform. Try again in a few minutes.", 'Brevo', 'uncanny-automator' ),
				);
		}
	}

	/**
	 * Why the platform refused to list its addresses. A site that isn't registered signs no request, so the refusal is
	 * the registration's, told by its one owner; a registered site's refusal is its license or the request's signature.
	 *
	 * @since 8.3.0
	 *
	 * @return string Escaped for output.
	 */
	private function refused_addresses_reason() {
		$status = $this->registration_status();
		if ( ! $status->is_registered() ) {
			return Platform_Failure_Message::for_registration( $status )->text();
		}

		return esc_html_x( "The platform didn't accept this site's license or its registration. Check your license in Automator's settings, then try again.", 'Brevo', 'uncanny-automator' );
	}

	/**
	 * Where this site's registration stands. A site with no registration service reads as not registered.
	 *
	 * @since 8.3.0
	 *
	 * @return Registration_Status
	 */
	private function registration_status() {
		if ( null === $this->registration_status ) {
			$this->registration_status = static function () {
				$registration = \Uncanny_Automator\App\Infrastructure\automator_platform_site_registration();

				return null === $registration ? Registration_Status::of( Registration_Status::NOT_REGISTERED ) : $registration->status();
			};
		}

		return ( $this->registration_status )();
	}

	/**
	 * What an address is used for, in words.
	 *
	 * @since 8.3.0
	 *
	 * @param string[] $used_for `actions`, `triggers`, or both, actions first.
	 *
	 * @return string
	 */
	private function address_use( array $used_for ) {
		if ( array( 'actions', 'triggers' ) === $used_for ) {
			return esc_html_x( 'actions and triggers', 'Brevo', 'uncanny-automator' );
		}

		return 'triggers' === $used_for[0] ? esc_html_x( 'triggers', 'Brevo', 'uncanny-automator' ) : esc_html_x( 'actions', 'Brevo', 'uncanny-automator' );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Outbound_Addresses_Client
	 */
	private function outbound_addresses() {
		if ( null === $this->outbound_addresses ) {
			$this->outbound_addresses = new Outbound_Addresses_Client();
		}

		return $this->outbound_addresses;
	}

	/**
	 * Get Brevo transient config for table and refresh actions.
	 *
	 * @return array
	 */
	protected function get_transient_config() {
		return array(
			'lists'          => array(
				'icon'       => 'list',
				'name'       => esc_html_x( 'Contact lists', 'Brevo', 'uncanny-automator' ),
				'api_method' => 'get_lists',
			),
			'attributes_raw' => array(
				'icon'       => 'user',
				'name'       => esc_html_x( 'Custom contact attributes', 'Brevo', 'uncanny-automator' ),
				'api_method' => 'fetch_raw_contact_attributes',
			),
			'templates'      => array(
				'icon'       => 'envelope',
				'name'       => esc_html_x( 'Email templates', 'Brevo', 'uncanny-automator' ),
				'api_method' => 'get_templates',
			),
		);
	}

	/**
	 * Get the transient refresh table data
	 *
	 * @return array
	 */
	private function get_transient_refresh_table_data() {
		// 1. Define columns
		$columns = array(
			array(
				'key' => 'icon',
			),
			array(
				'key' => 'title',
			),
			array(
				'key' => 'action',
			),
		);

		// 2. Build data array from config
		$config = $this->get_transient_config();
		$data   = array();
		foreach ( $config as $key_part => $item ) {
			// API methods handle cache check + fetch + persist internally.
			$options = $this->api->{ $item['api_method'] }();
			// For the contact-attributes row, run the raw list through the same
			// repeater-field generator the new action uses so the displayed
			// count matches exactly what recipe authors see in the action UI.
			if ( 'attributes_raw' === $key_part ) {
				$options = Brevo_Contact_Attributes_Helper::generate_repeater_fields(
					is_array( $options ) ? $options : array(),
					$this->helpers
				);
			}
			$count = ! empty( $options ) ? count( $options ) : 0;
			$desc  = sprintf(
				// translators: %s Data type
				esc_html_x(
					'Use the sync button if %s were updated within the last 24hrs and aren\'t yet showing in your recipes.',
					'Brevo',
					'uncanny-automator'
				),
				esc_html( strtolower( $item['name'] ) )
			);
			$data[] = array(
				'id'          => $key_part,
				'columns'     => array(
					'icon'   => array(
						'options' => array(
							array(
								'type' => 'icon',
								'data' => array(
									'code' => $item['icon'],
								),
							),
						),
					),
					'title'  => array(
						'options' => array(
							array(
								'type' => 'text',
								'data' => sprintf( '%s ( %d )', $item['name'], $count ),
							),
						),
					),
					'action' => array(
						'options' => array(
							array(
								'type' => 'button',
								'data' => array(
									'type'           => 'submit',
									'name'           => 'automator_action',
									'value'          => 'transient_refresh',
									'row-submission' => true,
									'label'          => esc_html_x( 'Refresh', 'Brevo', 'uncanny-automator' ),
									'color'          => 'secondary',
									'size'           => 'extra-small',
									'icon'           => array(
										'code' => 'rotate',
									),
								),
							),
						),
					),
				),
				'description' => $desc,
			);
		}

		return array(
			'columns' => $columns,
			'data'    => $data,
		);
	}

	/**
	 * Handle transient refresh action
	 *
	 * @param array $response - The current response array
	 * @param array $data - The data posted to the settings page.
	 *
	 * @return array
	 */
	public function handle_transient_refresh( $response = array(), $data = array() ) {
		$config = $this->get_transient_config();
		$key    = $this->maybe_get_posted_row_id( $data );
		if ( ! $key || ! array_key_exists( $key, $config ) ) {
			$response['alert'] = $this->get_error_alert(
				esc_attr_x( 'Unable to refresh data', 'Brevo', 'uncanny-automator' ),
				esc_html_x( 'Invalid key', 'Brevo', 'uncanny-automator' )
			);
			return $response;
		}

		// Force-refresh: bypass cache and re-fetch from the API.
		$message = $config[ $key ]['name'];
		$options = $this->api->{ $config[ $key ]['api_method'] }( true );

		// If no options are returned, return a warning alert.
		if ( empty( $options ) ) {
			$response['alert'] = $this->get_warning_alert(
				esc_attr_x( 'No data found', 'Brevo', 'uncanny-automator' ),
				sprintf(
					// translators: %s Data type
					esc_html_x( 'No data returned from the API for %s', 'Brevo', 'uncanny-automator' ),
					esc_html( $message )
				)
			);
			return $response;
		}

		// Get updated table data.
		$table_data = $this->get_transient_refresh_table_data();

		// Set the response data.
		$response['data']  = $table_data['data'];
		$response['alert'] = $this->get_success_alert(
			esc_attr_x( 'Data refreshed', 'Brevo', 'uncanny-automator' ),
			sprintf(
				// translators: %s Data type
				esc_html_x( 'Data refreshed successfully for %s', 'Brevo', 'uncanny-automator' ),
				esc_html( $message )
			)
		);
		return $response;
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

		// A connection the platform revoked: why the page asks for the key again.
		if ( $this->helpers->route()->is_revoked() ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Reconnection required', 'Brevo', 'uncanny-automator' ),
					'content' => esc_html_x( 'Brevo no longer accepts the API key this site was connected with. Enter a new API key to connect again.', 'Brevo', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		// Output the standard disconnected integration header with subtitle and description.
		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to Brevo to connect contact and list management to WordPress activities like submitting forms, making purchases and joining groups.', 'Brevo', 'uncanny-automator' )
		);

		// Automatically generated list of available triggers and actions scanned from Premium_Integration_Items trait.
		$this->output_available_items();

		// Output setup instructions.
		$this->output_setup_instructions(
			// Main heading.
			sprintf(
				// translators: %s Brevo account URL
				esc_html_x( 'To obtain your Brevo API Key, follow these steps in your %s account:', 'Brevo', 'uncanny-automator' ),
				$this->get_escaped_link( 'https://app.brevo.com/', 'Brevo' )
			),
			// Array of instruction steps to obtain the API key.
			array(
				esc_html_x( 'Click your Profile button in the upper right side of the screen to see your profile options.', 'Brevo', 'uncanny-automator' ),
				esc_html_x( 'Select SMTP & API.', 'Brevo', 'uncanny-automator' ),
				esc_html_x( 'On the SMTP & API page, click API Keys.', 'Brevo', 'uncanny-automator' ),
				esc_html_x( 'In the upper right, click Generate a new API key.', 'Brevo', 'uncanny-automator' ),
				esc_html_x( 'A pop-up window will ask you to Name your API key. Enter a name such as "your-website-automator" and click Generate.', 'Brevo', 'uncanny-automator' ), // phpcs:ignore Uncanny_Automator.Strings.SentenceCase.IncorrectReservedWordCase
				esc_html_x( 'You will now have an API key to enter in the field below. Once entered, click the Connect Brevo account button to enable your integration with Automator. Note: Save this key somewhere safe as it will not be accessible again and you will have to generate a new one.', 'Brevo', 'uncanny-automator' ),
			)
		);

		// Output security notice as a separate alert.
		$this->alert_html(
			array(
				'type'    => 'info',
				'heading' => esc_attr_x( 'Important', 'Brevo', 'uncanny-automator' ),
				'content' => sprintf(
					/* translators: %1$s: Link to Brevo security page, %2$s: Deactivate blocking text */
					esc_html_x( "If your Brevo account blocks unknown IP addresses, allow the platform's IP addresses (this page shows them if Brevo blocks the connection), or %2\$s under %1\$s.", 'Brevo', 'uncanny-automator' ),
					$this->helpers->get_authorized_ips_link(),
					'<strong>' . esc_html_x( 'deactivate the blocking', 'Brevo', 'uncanny-automator' ) . '</strong>'
				),
			)
		);

		// Show API Key field
		$this->text_input_html(
			array(
				'id'       => $this->helpers->get_const( 'API_KEY_OPTION' ),
				'value'    => esc_attr( $this->helpers->get_credentials() ),
				'label'    => esc_attr_x( 'API key', 'Brevo', 'uncanny-automator' ),
				'required' => true,
				'class'    => 'uap-spacing-top',
			)
		);
	}

	/**
	 * Output main connected content: the take-over's notice, another Brevo login still connected, Enable triggers,
	 * the watched account, then Brevo's data.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_take_over_notice();
		$this->output_one_login_refusal();
		$this->output_trigger_switch();
		$this->output_watched_account();
		$this->output_single_account_message();

		// Output the Brevo transient data manager.
		$this->output_panel_subtitle( esc_html_x( 'Brevo Data', 'Brevo', 'uncanny-automator' ) );
		$this->output_subtle_panel_paragraph( esc_html_x( 'The following data is available for use in your recipes:', 'Brevo', 'uncanny-automator' ) );

		$table_data = $this->get_transient_refresh_table_data();
		$this->output_settings_table( $table_data['columns'], $table_data['data'], 'card', false );
	}

	/**
	 * While the key is not yet taken over, or the platform refuses it, what the take-over says.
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
	 * The Brevo account Enable triggers watches: a notice when it needs the owner, else what the platform says of it.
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
	 * Another Brevo login the platform still holds, read from its row each time, so the warning goes once the row is
	 * gone ({@see Brevo_One_Login}). Its Disconnect was sent once; the button sends it once more.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_one_login_refusal() {
		$state = Brevo_One_Login::keeper()->check_pending();

		if ( App_One_Login::KEPT === $state ) {
			$this->trigger_intent()->on_connected();
		}

		if ( App_One_Login::SIGN_IN_AGAIN === $state ) {
			$this->alert_html(
				array(
					'type'    => 'error',
					'heading' => esc_html_x( 'Reconnection required', 'Brevo', 'uncanny-automator' ),
					'content' => esc_html_x( "Brevo no longer holds the account this site was connected to. Enter your API key again to connect it.", 'Brevo', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		if ( App_One_Login::CHECKING === $state ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Checking your Brevo connection', 'Brevo', 'uncanny-automator' ),
					'content' => esc_html_x( "Automator is checking that Brevo still holds this account. Reload this page in a minute. Brevo triggers turn on once it's confirmed.", 'Brevo', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$logins = Brevo_One_Login::keeper()->still_connected();
		if ( array() === $logins ) {
			return;
		}

		foreach ( $logins as $login ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Another Brevo account is still connected', 'Brevo', 'uncanny-automator' ),
					'content' => $this->still_connected_text( $login['name'] ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}

		$this->output_action_button(
			'disconnect_replaced_brevo_logins',
			esc_html_x( 'Disconnect it', 'Brevo', 'uncanny-automator' ),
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
			return esc_html_x( "A Brevo account this site signed in to earlier is still connected and couldn't be disconnected. Disconnect it to keep one Brevo account.", 'Brevo', 'uncanny-automator' );
		}

		/* translators: %s: The Brevo account's name. */
		return sprintf( esc_html_x( "%s is still connected to this site and couldn't be disconnected. Disconnect it to keep one Brevo account.", 'Brevo', 'uncanny-automator' ), esc_html( $name ) );
	}

	/**
	 * Disconnect it: every login a newer one replaced that the platform still holds is sent the platform's
	 * Disconnect once, under Brevo's lock ({@see Brevo_One_Login}). Only 200 and 404 end one; the page names any left.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	public function handle_disconnect_replaced_brevo_logins( $response = array(), $data = array() ) {
		unset( $data );

		if ( array() === Brevo_One_Login::keeper()->end_replaced() ) {
			$this->register_success_alert( esc_html_x( 'The other Brevo account was disconnected.', 'Brevo', 'uncanny-automator' ) );
		} else {
			$this->register_error_alert( esc_html_x( "Brevo couldn't disconnect the other account. Try again in a few minutes, or contact support.", 'Brevo', 'uncanny-automator' ) );
		}

		$response['reload'] = true;

		return $response;
	}
}
