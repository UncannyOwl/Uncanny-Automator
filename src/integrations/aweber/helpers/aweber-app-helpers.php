<?php
//phpcs:disable PHPCompatibility.Operators.NewOperators.t_coalesceFound

namespace Uncanny_Automator\Integrations\Aweber;

use Exception;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_Local_Token;
use Uncanny_Automator\App_Integrations\App_V3_Route;
use Uncanny_Automator\App_Integrations\App_V3_Route_Helpers;

/**
 * Class Aweber_App_Helpers
 *
 * @package Uncanny_Automator
 * @property Aweber_Api_Caller $api
 */
class Aweber_App_Helpers extends \Uncanny_Automator\App_Integrations\App_Helpers {

	use App_V3_Route_Helpers;

	/**
	 * Account field action meta key.
	 *
	 * @var string
	 */
	const ACTION_ACCOUNT_META_KEY = 'ACCOUNT';

	/**
	 * List field action meta key.
	 *
	 * @var string
	 */
	const ACTION_LIST_META_KEY = 'LIST';

	/** The Enable triggers switch. */
	const TRIGGERS_OPTION = 'automator_aweber_triggers_enabled';

	////////////////////////////////////////////////////////////
	// Abstract overrides
	////////////////////////////////////////////////////////////

	/**
	 * Prepare credentials for storage.
	 *
	 * @param array $credentials The credentials.
	 *
	 * @return array
	 */
	public function prepare_credentials_for_storage( $credentials ) {
		// Add date_added if not present (for token refresh tracking)
		if ( is_array( $credentials ) && ! isset( $credentials['date_added'] ) ) {
			$credentials['date_added'] = time();
		}

		return $credentials;
	}

	////////////////////////////////////////////////////////////
	// Route
	////////////////////////////////////////////////////////////

	/**
	 * Which AWeber connection the site holds, and where its calls go.
	 *
	 * @since 8.3.0
	 *
	 * @return App_V3_Route
	 */
	protected function new_route(): App_V3_Route {
		return new Aweber_Route();
	}

	/**
	 * The `/v2` tokens, as the gate that deletes them once AWeber is proven on `/v3` sees them.
	 *
	 * @since 8.3.0
	 *
	 * @return App_Local_Token
	 */
	protected function new_local_token(): App_Local_Token {
		return new Aweber_Local_Token( $this, $this->api );
	}

	////////////////////////////////////////////////////////////
	// Triggers
	////////////////////////////////////////////////////////////

	/**
	 * Whether AWeber's triggers run: Enable triggers is on, read from its option, so helpers built without the
	 * webhooks (a targeted load) answer the same. The platform's listing decides whether the switch can be turned
	 * on, never whether an event the platform already delivered runs: a cold or evicted listing cache must not drop
	 * it (Slack's rule).
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return filter_var( automator_get_option( self::TRIGGERS_OPTION, false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The AWeber account the site's platform connection reaches: its uuid in lower case, the connection's
	 * `external_user_id`, which connection sync keeps on the row. '' while the site holds no such connection, or sync
	 * has not read it yet. Never asked of AWeber.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function account_uuid() {
		$connection = $this->route()->connection();
		$metadata   = null !== $connection ? $connection->metadata() : array();

		return Aweber_Target_Shape::uuid( $metadata['external_user_id'] ?? null );
	}

	/**
	 * Whether an event was delivered on the connection the site uses: an AWeber event of another connection (a login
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
	 * Whether a delivered event is for the list a trigger's List field names: "Any list" (-1) takes every list the
	 * platform delivers, a list id it kept as it came included; a list takes an event of that list by its uuid. A
	 * value that is neither matches nothing.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger The trigger, with its meta.
	 * @param mixed $event   The event the fanout passed.
	 *
	 * @return bool
	 */
	public function event_in_list( $trigger, $event ) {
		$wanted = self::trigger_list( $trigger );
		$list   = is_array( $event ) && is_string( $event['list_id'] ?? null ) ? trim( $event['list_id'] ) : '';

		if ( '' === $list ) {
			return false;
		}

		if ( '-1' === $wanted ) {
			return true;
		}

		$wanted = Aweber_Target_Shape::uuid( $wanted );
		$list   = Aweber_Target_Shape::uuid( $list );

		return '' !== $wanted && $wanted === $list;
	}

	/**
	 * A trigger's List field: "-1" for "Any list", else the list as picked, or as typed when it is a custom value
	 * (R15: the picker lists the first 100 lists the platform answers; a later one is typed as its uuid).
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $trigger The trigger, with its meta.
	 *
	 * @return string '' when it holds none.
	 */
	public static function trigger_list( $trigger ) {
		$meta  = is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$value = $meta['AWEBER_LIST'] ?? '';

		if ( 'automator_custom_value' === $value ) {
			$value = $meta['AWEBER_LIST_custom'] ?? '';
		}

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Whether a trigger runs only for confirmed subscribers. A trigger saved without the field is: it is on by
	 * default.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $trigger The trigger, with its meta.
	 *
	 * @return bool
	 */
	public static function confirmed_only( $trigger ) {
		$meta = is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();

		if ( ! array_key_exists( 'AWEBER_CONFIRMED_ONLY', $meta ) ) {
			return true;
		}

		return is_scalar( $meta['AWEBER_CONFIRMED_ONLY'] ) && filter_var( $meta['AWEBER_CONFIRMED_ONLY'], FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The platform event a trigger waits for: `subscriber.subscribed` for confirmed subscribers only (confirmed, or
	 * added to a single opt-in list), else `subscriber.added`, every subscriber added (the platform's
	 * `AWeberTargetPolicy::eventFor()`).
	 *
	 * @since 8.3.0
	 *
	 * @param bool $confirmed_only Whether only confirmed subscribers run it.
	 *
	 * @return string
	 */
	public static function event_for( $confirmed_only ) {
		return $confirmed_only ? 'subscriber.subscribed' : 'subscriber.added';
	}

	/**
	 * Whether the platform takes these events on one target: the join `confirmed_only` picks ({@see event_for()})
	 * and/or `subscriber.unsubscribed`, each once; `subscriber.unsubscribed` alone only with `confirmed_only` false.
	 * Anything else the platform refuses with a 422 (`AWeberTargetPolicy::listensToOneEvent()`).
	 *
	 * @since 8.3.0
	 *
	 * @param bool  $confirmed_only The target's `confirmed_only`.
	 * @param mixed $events         The target's `event_types`.
	 *
	 * @return bool
	 */
	public static function events_taken( $confirmed_only, $events ) {
		if ( ! is_array( $events ) || array() === $events || array_values( $events ) !== $events || count( $events ) !== count( array_unique( $events, SORT_REGULAR ) ) ) {
			return false;
		}

		$joins = array_values( array_diff( $events, array( 'subscriber.unsubscribed' ) ) );

		return array( self::event_for( true === $confirmed_only ) ) === $joins || ( array() === $joins && true !== $confirmed_only );
	}

	/**
	 * A time AWeber or the platform gives (RFC 3339), in the site's date and time format and time zone; '' when there
	 * is none, and the value as it is when it can't be read as a time.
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

	////////////////////////////////////////////////////////////
	// Remote data
	////////////////////////////////////////////////////////////

	/**
	 * The accounts the login reaches, for the actions' Account field.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_accounts( $request ): array {
		unset( $request );

		try {
			$options = array();
			foreach ( Aweber_Api_Caller::account_entries( $this->api->get_accounts() ) as $account ) {
				$options[] = array(
					'value' => $account['id'],
					'text'  => '' !== $account['name'] ? $account['name'] : $account['id'],
				);
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The lists of the chosen account, for the actions' List field: each by its integer id.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_lists( $request ): array {
		try {
			$lists   = $this->api->get_lists( $request->get_field_value( self::ACTION_ACCOUNT_META_KEY ) );
			$options = array();

			foreach ( (array) ( $lists['data']['entries'] ?? array() ) as $entry ) {
				if ( is_array( $entry ) && is_scalar( $entry['id'] ?? null ) ) {
					$options[] = array(
						'value' => (string) $entry['id'],
						'text'  => is_scalar( $entry['name'] ?? null ) ? (string) $entry['name'] : (string) $entry['id'],
					);
				}
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The custom fields of the chosen list, as the repeater's rows.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_custom_fields( $request ): array {
		try {
			$fields = $this->api->get_custom_fields(
				$request->get_field_value( self::ACTION_ACCOUNT_META_KEY ),
				$request->get_field_value( self::ACTION_LIST_META_KEY )
			);
			$rows   = array();

			foreach ( (array) ( $fields['data']['entries'] ?? array() ) as $entry ) {
				if ( is_array( $entry ) && is_scalar( $entry['id'] ?? null ) ) {
					$rows[] = array(
						'FIELD_ID'    => (string) $entry['id'],
						'FIELD_NAME'  => is_scalar( $entry['name'] ?? null ) ? (string) $entry['name'] : '',
						'FIELD_VALUE' => '',
					);
				}
			}

			return $this->remote_data_success( $rows, 'rows' );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage(), 'rows' );
		}
	}

	/**
	 * The lists of the connected account, for the trigger: "Any list" first, then each list by its uuid, which is how
	 * a webhook names it. Read on `/v3` whatever route the actions take: the trigger watches the platform
	 * connection's account, the first one its login reaches.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_trigger_lists( $request ): array {
		unset( $request );

		$options = array(
			array(
				'value' => '-1',
				'text'  => esc_html_x( 'Any list', 'AWeber', 'uncanny-automator' ),
			),
		);

		try {
			foreach ( $this->api->read_v3_list_uuids( $this->connected_account_id() ) as $list ) {
				$options[] = array(
					'value' => $list['uuid'],
					'text'  => $list['name'],
				);
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The integer id of the connection's AWeber account, which `get-lists` takes: the account `get-accounts` lists
	 * with the connection's uuid.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 * @throws Exception When the account is not known yet, or the login doesn't list it.
	 */
	private function connected_account_id() {
		$uuid = $this->account_uuid();
		if ( '' === $uuid ) {
			throw new Exception( esc_html_x( "AWeber hasn't told Automator which account this is yet. Reload this page in a minute.", 'AWeber', 'uncanny-automator' ) );
		}

		foreach ( $this->api->read_v3_accounts() as $account ) {
			if ( $uuid === $account['uuid'] ) {
				return $account['id'];
			}
		}

		throw new Exception( esc_html_x( "The connected AWeber login doesn't reach this account any more. Connect AWeber again.", 'AWeber', 'uncanny-automator' ) );
	}

	////////////////////////////////////////////////////////////
	// Recipe UI option config methods
	////////////////////////////////////////////////////////////

	/**
	 * Get account option config.
	 *
	 * @return array
	 */
	public function get_account_option_config() {
		return array(
			'option_code' => self::ACTION_ACCOUNT_META_KEY,
			'label'       => esc_html_x( 'Account', 'AWeber', 'uncanny-automator' ),
			'input_type'  => 'select',
			'options'     => array(),
			'required'    => true,
			'remote_data' => $this->remote_data_load_config( 'accounts' ),
		);
	}

	/**
	 * Get list option config.
	 *
	 * @return array
	 */
	public function get_list_option_config() {
		return array(
			'option_code' => self::ACTION_LIST_META_KEY,
			'label'       => esc_html_x( 'List', 'AWeber', 'uncanny-automator' ),
			'input_type'  => 'select',
			'options'     => array(),
			'required'    => true,
			'remote_data' => $this->remote_data_parent_config( 'lists', array( self::ACTION_ACCOUNT_META_KEY ) ),
		);
	}

	/**
	 * The trigger's List field: "Any list" first, then the connected account's lists by uuid.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_trigger_list_option_config() {
		return array(
			'option_code'           => 'AWEBER_LIST',
			'label'                 => esc_html_x( 'List', 'AWeber', 'uncanny-automator' ),
			'description'           => esc_html_x( "To watch a list that isn't listed, enter its UUID, not its list ID. To find it, run a recipe with this trigger on Any list: the List ID token of a subscriber who joined that list is its UUID.", 'AWeber', 'uncanny-automator' ),
			'input_type'            => 'select',
			'options'               => array(),
			'required'              => true,
			'supports_custom_value' => true,
			'supports_tokens'       => false,
			'remote_data'           => $this->remote_data_load_config( 'trigger_lists' ),
		);
	}

	/**
	 * Get name option config.
	 *
	 * @param string $option_code The option code for the name field.
	 *
	 * @return array
	 */
	public function get_name_option_config( $option_code ) {
		return array(
			'option_code' => $option_code,
			'label'       => esc_html_x( 'Name', 'AWeber', 'uncanny-automator' ),
			'input_type'  => 'text',
			'required'    => true,
		);
	}

	/**
	 * Get email option config.
	 *
	 * @param string $option_code The option code for the email field.
	 * @param string $label       Optional custom label. Defaults to 'Email'.
	 *
	 * @return array
	 */
	public function get_email_option_config( $option_code, $label = '' ) {
		return array(
			'option_code' => $option_code,
			'label'       => ! empty( $label ) ? $label : esc_html_x( 'Email', 'AWeber', 'uncanny-automator' ),
			'input_type'  => 'email',
			'required'    => true,
		);
	}

	/**
	 * Get custom fields repeater option config.
	 *
	 * @return array
	 */
	public function get_custom_fields_option_config() {
		return array(
			'option_code'     => 'CUSTOM_FIELDS',
			'input_type'      => 'repeater',
			'relevant_tokens' => array(),
			'label'           => esc_html_x( 'Custom fields', 'AWeber', 'uncanny-automator' ),
			'required'        => false,
			'fields'          => array(
				array(
					'input_type'  => 'text',
					'option_code' => 'FIELD_ID',
					'label'       => esc_html_x( 'ID', 'AWeber', 'uncanny-automator' ),
					'read_only'   => true,
				),
				array(
					'input_type'  => 'text',
					'option_code' => 'FIELD_NAME',
					'label'       => esc_html_x( 'Name', 'AWeber', 'uncanny-automator' ),
					'read_only'   => true,
				),
				array(
					'input_type'  => 'text',
					'option_code' => 'FIELD_VALUE',
					'label'       => esc_html_x( 'Value', 'AWeber', 'uncanny-automator' ),
					'read_only'   => false,
				),
			),
			'hide_actions'    => true,
			'remote_data'     => $this->remote_data_with_mapping_column(
				$this->remote_data_parent_config( 'custom_fields', array( self::ACTION_LIST_META_KEY ) ),
				'FIELD_ID'
			),
		);
	}

	////////////////////////////////////////////////////////////
	// Parsed value validation methods
	////////////////////////////////////////////////////////////

	/**
	 * Get account ID from parsed values.
	 *
	 * @param array  $parsed   The parsed values.
	 * @param string $meta_key Optional meta key override.
	 *
	 * @return string
	 * @throws Action_Error_Exception If account is not set.
	 */
	public function get_account_from_parsed( $parsed, $meta_key = self::ACTION_ACCOUNT_META_KEY ) {
		if ( empty( $parsed[ $meta_key ] ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Account is required.', 'AWeber', 'uncanny-automator' ) );
		}

		return sanitize_text_field( $parsed[ $meta_key ] );
	}

	/**
	 * Get list ID from parsed values.
	 *
	 * @param array  $parsed   The parsed values.
	 * @param string $meta_key Optional meta key override.
	 *
	 * @return string
	 * @throws Action_Error_Exception If list is not set.
	 */
	public function get_list_from_parsed( $parsed, $meta_key = self::ACTION_LIST_META_KEY ) {
		if ( empty( $parsed[ $meta_key ] ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'List is required.', 'AWeber', 'uncanny-automator' ) );
		}

		return sanitize_text_field( $parsed[ $meta_key ] );
	}

	/**
	 * Get and validate email from parsed values.
	 *
	 * @param array  $parsed   The parsed values.
	 * @param string $meta_key The meta key for the email field.
	 *
	 * @return string
	 * @throws Action_Error_Exception If email is not set or invalid.
	 */
	public function get_email_from_parsed( $parsed, $meta_key ) {
		if ( empty( $parsed[ $meta_key ] ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Email is required.', 'AWeber', 'uncanny-automator' ) );
		}

		$email = sanitize_email( $parsed[ $meta_key ] );

		if ( false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					// translators: %s: Email address.
					esc_html_x( 'The email address [%s] is invalid.', 'AWeber', 'uncanny-automator' ),
					esc_html( $parsed[ $meta_key ] )
				)
			);
		}

		return $email;
	}

	/**
	 * Get and validate name from parsed values.
	 *
	 * @param array  $parsed   The parsed values.
	 * @param string $meta_key The meta key for the name field.
	 *
	 * @return string
	 * @throws Action_Error_Exception If name is not set.
	 */
	public function get_name_from_parsed( $parsed, $meta_key ) {
		if ( empty( $parsed[ $meta_key ] ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Name is required.', 'AWeber', 'uncanny-automator' ) );
		}

		return sanitize_text_field( $parsed[ $meta_key ] );
	}

	/**
	 * Process custom fields from action data.
	 *
	 * @param array $action_data The action data containing maybe_parsed.
	 *
	 * @return array Processed custom fields as key => value pairs.
	 */
	public function process_custom_fields( $action_data ) {
		$custom_fields = (array) json_decode( $action_data['maybe_parsed']['CUSTOM_FIELDS'] ?? '[]', true );
		$processed     = array();

		foreach ( $custom_fields as $custom_field ) {
			if ( ! empty( $custom_field['FIELD_NAME'] ) ) {
				$processed[ $custom_field['FIELD_NAME'] ] = $custom_field['FIELD_VALUE'] ?? '';
			}
		}

		return $processed;
	}
}
