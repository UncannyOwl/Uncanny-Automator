<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\App_Integrations\App_Local_Token;
use Uncanny_Automator\App_Integrations\App_V3_Route;
use Uncanny_Automator\App_Integrations\App_V3_Route_Helpers;
use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Brevo_App_Helpers
 *
 * @package Uncanny_Automator
 *
 * @property Brevo_Api_Caller $api
 */
class Brevo_App_Helpers extends App_Helpers {

	use App_V3_Route_Helpers;

	/** The Enable triggers switch. */
	const TRIGGERS_OPTION = 'automator_brevo_triggers_enabled';

	/**
	 * Default account details.
	 *
	 * @var array
	 */
	private $account_details = array(
		'company' => '',
		'email'   => '',
		'status'  => '',
		'error'   => '',
	);

	/**
	 * The wp_options table key for selecting the integration options.
	 *
	 * @var string
	 */
	const API_KEY_OPTION = Brevo_Route::LOCAL_TOKEN_OPTION;

	/**
	 * The Brevo IP security link.
	 *
	 * @var string
	 */
	const BREVO_IP_SECURITY_LINK = 'https://app.brevo.com/security/authorised_ips';

	/**
	 * Sentinel string a recipe author can submit to explicitly clear an attribute on Brevo.
	 *
	 * @var string
	 */
	const DELETE_VALUE = '[DELETE]';

	/**
	 * Set properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Override the credentials option name.
		$this->set_credentials_option_name( self::API_KEY_OPTION );
	}

	/**
	 * Which Brevo connection the site holds, and where its calls go.
	 *
	 * @since 8.3.0
	 *
	 * @return App_V3_Route
	 */
	protected function new_route(): App_V3_Route {
		return new Brevo_Route();
	}

	/**
	 * The `/v2` key, as the gate that deletes it once Brevo is proven on `/v3` sees it.
	 *
	 * @since 8.3.0
	 *
	 * @return App_Local_Token
	 */
	protected function new_local_token(): App_Local_Token {
		return new Brevo_Local_Token( $this, $this->api );
	}

	/**
	 * Get Account Details: the account the key reaches, or, on a site that holds a platform connection and no key,
	 * the account the connection reaches. Brevo's own words are kept in `error` while Brevo refuses the read; the
	 * connection stays ({@see Brevo_Integration::is_app_connected()}).
	 *
	 * @return array
	 */
	public function get_saved_account_details() {

		// No API key set and no connection: return defaults.
		$api_key = $this->get_credentials();
		if ( empty( $api_key ) && null === $this->route()->connection() ) {
			return $this->account_details;
		}

		// Get saved account details from options.
		$account = $this->get_account_info();

		// Legacy check.
		if ( empty( $account ) ) {
			$account = $this->get_account( $api_key );
		}

		return $account;
	}

	/**
	 * Get account - validates the connection, saves and returns the account info.
	 *
	 * A refusal Brevo gives a platform connection is not kept: the connection is still the site's, and the read is
	 * made again on the next page.
	 *
	 * @param string $api_key The API key; '' when the site holds a connection only.
	 *
	 * @return array
	 */
	private function get_account( $api_key ) {

		// Set defaults.
		$account = $this->account_details;

		// Check for Legacy invalid key.
		if ( is_string( $api_key ) && '' !== $api_key && 0 === strpos( $api_key, $this->get_invalid_key_message() ) ) {
			$account['error'] = $this->get_invalid_key_message();
			$this->store_account_info( $account );
			return $account;
		}

		// Get account info from API.
		$account = $this->api->get_account_info( $account );

		// Save account info: a platform connection's refusal is told, never kept.
		if ( '' === (string) $account['error'] || null === $this->route()->connection() ) {
			$this->store_account_info( $account );
		}

		return $account;
	}

	/**
	 * Whether Brevo's triggers run: the platform reports configured targets for `brevo`, and the site turned on
	 * Enable triggers on the Brevo settings page. The switch is stored as 'on'/'off' as well as booleans, as
	 * App_Webhooks stores it.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return 0 < ( new Capability_Discovery() )->trigger_intent_version( 'brevo' )
			&& filter_var( automator_get_option( self::TRIGGERS_OPTION, false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The Brevo account the site's platform connection reaches: its organisation id, the connection's
	 * `external_user_id`, which the platform sends for Brevo and connection sync keeps on the row. '' while the
	 * site holds no such connection, or sync has not read it yet. Never asked of Brevo.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function account_id() {
		$connection = $this->route()->connection();
		$metadata   = null !== $connection ? $connection->metadata() : array();
		$id         = is_string( $metadata['external_user_id'] ?? null ) ? $metadata['external_user_id'] : '';

		return 1 === preg_match( Brevo_Target_Shape::ACCOUNT_PATTERN, $id ) ? $id : '';
	}

	/**
	 * Whether an event was delivered on the connection the site uses: a Brevo event of another connection (a login
	 * this site replaced, one it no longer holds) never runs a recipe.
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
	 * Whether a delivered event is for the list a trigger's List field names: "Any list" (-1) takes every add, a
	 * list takes an add that leaves the contact in it (Brevo names every list the contact is in after the add).
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger The trigger, with its meta.
	 * @param mixed $event   The event the fanout passed.
	 *
	 * @return bool
	 */
	public function event_in_list( $trigger, $event ) {
		$meta   = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$wanted = is_scalar( $meta['BREVO_LIST'] ?? null ) ? trim( (string) $meta['BREVO_LIST'] ) : '';
		$lists  = is_array( $event ) && is_array( $event['list_ids'] ?? null ) ? $event['list_ids'] : array();

		if ( '-1' === $wanted ) {
			return array() !== $lists;
		}

		return 1 === preg_match( '/\A[1-9][0-9]{0,17}\z/', $wanted ) && in_array( (int) $wanted, array_map( 'intval', $lists ), true );
	}

	/**
	 * Whether a delivered unsubscribe is for the list a trigger's List field names: "Any list" (-1) takes every
	 * unsubscribe, one that names no list included; a list takes an unsubscribe that names it among the lists the
	 * contact left.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger The trigger, with its meta.
	 * @param mixed $event   The event the fanout passed.
	 *
	 * @return bool
	 */
	public function event_left_list( $trigger, $event ) {
		$meta   = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$wanted = is_scalar( $meta['BREVO_LIST'] ?? null ) ? trim( (string) $meta['BREVO_LIST'] ) : '';
		$lists  = is_array( $event ) && is_array( $event['list_ids'] ?? null ) ? array_filter( $event['list_ids'], 'is_scalar' ) : array();

		if ( '-1' === $wanted ) {
			return true;
		}

		return 1 === preg_match( '/\A[1-9][0-9]{0,17}\z/', $wanted ) && in_array( (int) $wanted, array_map( 'intval', $lists ), true );
	}

	/**
	 * The key a run's credit charge carries, so a redelivered event is charged once.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $event_id   The platform's event id.
	 * @param mixed $recipe_id  The recipe.
	 * @param mixed $trigger_id The trigger.
	 *
	 * @return string|null
	 */
	public function event_charge_key( $event_id, $recipe_id, $trigger_id ) {
		return App_Trigger::platform_event_charge_key( $event_id, $recipe_id, $trigger_id );
	}

	/**
	 * A time Brevo gives (RFC 3339), in the site's date and time format and time zone; '' when there is none, and
	 * the value as it is when it can't be read as a time.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $value The time.
	 *
	 * @return string
	 */
	public function date_time_text( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );
		if ( false === $timestamp ) {
			return $value;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Take the key over once it is stored: the platform keeps it from now on.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $credentials The key.
	 *
	 * @return bool
	 */
	public function store_credentials( $credentials ) {
		$result = parent::store_credentials( $credentials );
		( new Brevo_Account_Adoption() )->request();
		return $result;
	}

	/**
	 * Fence the take-over before a disconnect or a refused key removes the key it would hand over.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function delete_credentials() {
		( new Brevo_Account_Adoption() )->before_credentials_removed();
		return parent::delete_credentials();
	}

	/**
	 * Get list options for the remote-data dropdown.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_lists( $request ): array {

		$lists = $this->api->get_lists( $request->is_refresh() );

		return $this->remote_data_success( is_array( $lists ) ? $lists : array() );
	}

	/**
	 * Get list options for the list trigger: "Any list" first, then the account's lists.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_lists_any( $request ): array {

		$lists   = $this->api->get_lists( $request->is_refresh() );
		$options = array(
			array(
				'text'  => esc_html_x( 'Any list', 'Brevo', 'uncanny-automator' ),
				'value' => '-1',
			),
		);

		return $this->remote_data_success( array_merge( $options, is_array( $lists ) ? $lists : array() ) );
	}

	/**
	 * The list trigger's List field: "Any list" first, then the account's lists.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_list_trigger_config() {
		return array(
			'option_code'           => 'BREVO_LIST',
			'label'                 => esc_html_x( 'List', 'Brevo', 'uncanny-automator' ),
			'input_type'            => 'select',
			'options'               => array(),
			'required'              => true,
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'remote_data'           => $this->remote_data_load_config( 'lists_any' ),
		);
	}

	/**
	 * Get email template options for the remote-data dropdown.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_templates( $request ): array {

		$templates = $this->api->get_templates( $request->is_refresh() );

		return $this->remote_data_success( is_array( $templates ) ? $templates : array() );
	}

	/**
	 * Get writable contact attributes as transposed-repeater sub-fields.
	 *
	 * Returns the `field_properties.fields` envelope so the recipe builder's
	 * repeater renders one input per Brevo attribute with the correct input
	 * type (text / date / select with the attribute's enumeration). The shape
	 * is built by Brevo_Contact_Attributes_Helper::generate_repeater_fields().
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_contact_attributes( $request ): array {

		$raw    = $this->api->fetch_raw_contact_attributes( $request->is_refresh() );
		$fields = Brevo_Contact_Attributes_Helper::generate_repeater_fields( is_array( $raw ) ? $raw : array(), $this );

		return $this->remote_data_success( array( 'fields' => $fields ), 'field_properties' );
	}

	/**
	 * Get email from parsed.
	 *
	 * @param  array $parsed
	 * @param  string $meta_key
	 * @return string
	 */
	public function get_email_from_parsed( $parsed, $meta_key ) {

		if ( ! isset( $parsed[ $meta_key ] ) ) {
			throw new \Exception( esc_html_x( 'Missing email', 'Brevo', 'uncanny-automator' ) );
		}

		$email = sanitize_text_field( $parsed[ $meta_key ] );

		if ( ! $email || ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			throw new \Exception( esc_html_x( 'Invalid email', 'Brevo', 'uncanny-automator' ) );
		}

		return $email;
	}

	/**
	 * Get list_id from parsed.
	 *
	 * @param  array $parsed
	 * @param  string $meta_key
	 * @return mixed
	 */
	public function get_list_id_from_parsed( $parsed, $meta_key ) {

		if ( ! isset( $parsed[ $meta_key ] ) ) {
			throw new \Exception( esc_html_x( 'List ID is required.', 'Brevo', 'uncanny-automator' ) );
		}

		$list_id = sanitize_text_field( $parsed[ $meta_key ] );

		if ( ! $list_id ) {
			throw new \Exception( esc_html_x( 'List ID is required.', 'Brevo', 'uncanny-automator' ) );
		}

		return $list_id;
	}

	/**
	 * Get the invalid key message.
	 *
	 * @return string
	 */
	public function get_invalid_key_message() {
		return esc_html_x( 'Invalid API Key : ', 'Brevo', 'uncanny-automator' );
	}

	/**
	 * Check if a value is the [DELETE] sentinel.
	 *
	 * @param mixed $value Single value or array of values.
	 *
	 * @return bool
	 */
	public function is_delete_value( $value ) {
		if ( is_array( $value ) ) {
			return in_array( self::DELETE_VALUE, $value, true );
		}
		return self::DELETE_VALUE === $value;
	}

	/**
	 * Prepend the "Select option" empty default to a list of select options.
	 *
	 * @param array $options
	 *
	 * @return array
	 */
	public function prepend_empty_option( $options ) {
		return array_merge(
			array(
				array(
					'value' => '',
					'text'  => esc_html_x( 'Select option', 'Brevo', 'uncanny-automator' ),
				),
			),
			$options
		);
	}

	/**
	 * Append the [DELETE] option to a list of select options.
	 *
	 * @param array $options
	 *
	 * @return array
	 */
	public function append_delete_option( $options ) {
		$options[] = array(
			'value' => self::DELETE_VALUE,
			'text'  => esc_html_x( 'Delete value', 'Brevo', 'uncanny-automator' ),
		);
		return $options;
	}

	/**
	 * Get the formatted security link with external icon.
	 *
	 * @return string
	 */
	public function get_authorized_ips_link() {
		return sprintf(
			'<a href="%1$s" target="_blank">%2$s <uas-icon code="arrow-up-right-from-square"></uas-icon></a>',
			esc_url( self::BREVO_IP_SECURITY_LINK ),
			esc_html_x( 'Security → Authorized IPs', 'Brevo', 'uncanny-automator' )
		);
	}
}
