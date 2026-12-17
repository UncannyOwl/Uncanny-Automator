<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\Automator_Option_Formatter;
use Uncanny_Automator\App_Integrations\App_Local_Token;
use Uncanny_Automator\App_Integrations\App_V3_Route;
use Uncanny_Automator\App_Integrations\App_V3_Route_Helpers;

/**
 * Class Constant_Contact_App_Helpers
 *
 * @package Uncanny_Automator
 *
 * @property Constant_Contact_Api_Caller $api
 */
class Constant_Contact_App_Helpers extends \Uncanny_Automator\App_Integrations\App_Helpers {

	use App_V3_Route_Helpers;

	/** The Enable triggers switch. */
	const TRIGGERS_OPTION = 'automator_constant_contact_triggers_enabled';

	/** A Constant Contact list id, as its lists call gives it and the platform takes it. */
	const LIST_ID_PATTERN = '/\A[A-Za-z0-9-]{1,64}\z/';

	/**
	 * The transient name for the account info.
	 *
	 * @var string
	 */
	const TRANSIENT_ACCOUNT_INFO = 'automator_constant_contact_account_info';

	/**
	 * The option name for the custom fields repeater.
	 *
	 * @var string
	 */
	const OPTION_CUSTOM_FIELDS_REPEATER = 'automator_constant_contact_custom_fields_repeater';

	/**
	 * The label store's field list for the account's custom fields.
	 *
	 * @var string
	 */
	const CUSTOM_FIELD_LABELS = 'custom_fields';

	/**
	 * The custom fields the last live read on a connection gave, with that connection's id. Not a picker cache:
	 * "Create or update a contact" formats a configured field from it only when the live read fails.
	 *
	 * @var string
	 */
	const OPTION_CUSTOM_FIELDS_LAST_READ = 'automator_constant_contact_custom_fields_last_read';

	/**
	 * Set properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Preserve the typo in the option name for backward compatibility.
		$this->set_credentials_option_name( Constant_Contact_Route::LOCAL_TOKEN_OPTION );
	}

	/**
	 * Keep what a live read of the custom fields gave, for the connection it was read on.
	 *
	 * @since 8.3.0
	 *
	 * @param array $custom_fields The fields, as Constant Contact lists them.
	 *
	 * @return void
	 */
	public function remember_last_read_custom_fields( array $custom_fields ) {
		automator_update_option(
			self::OPTION_CUSTOM_FIELDS_LAST_READ,
			array(
				'connection_id' => $this->label_connection_id(),
				'custom_fields' => $custom_fields,
			),
			false
		);
	}

	/**
	 * The custom fields the last live read on the connection the site holds now gave; none when it read none.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function last_read_custom_fields() {
		$kept = automator_get_option( self::OPTION_CUSTOM_FIELDS_LAST_READ, array() );

		if ( ! is_array( $kept ) || ! isset( $kept['connection_id'], $kept['custom_fields'] ) || $this->label_connection_id() !== $kept['connection_id'] ) {
			return array();
		}

		return (array) $kept['custom_fields'];
	}

	/**
	 * The option the custom-fields picker keeps its fields in: every trip
	 * empties it (the connection changed, a Constant Contact event was
	 * delivered, a call was refused for the account). The fields' labels, which
	 * the trigger tokens read, live in the label store, which no trip empties;
	 * the option is declared only once the labels a site kept in it before the
	 * label store were copied there.
	 *
	 * @since 8.3.0
	 *
	 * @return array<int, string>
	 */
	public function get_picker_cache_options() {
		return Constant_Contact_Field_Labels_Migration::copied() ? array( self::OPTION_CUSTOM_FIELDS_REPEATER ) : array();
	}

	/**
	 * Remember the custom-field labels a read of the account's custom fields gave, for the connection it was
	 * read through.
	 *
	 * @since 8.3.0
	 *
	 * @param array $custom_fields The fields, each with its `custom_field_id` and `label`.
	 *
	 * @return bool Whether the labels are kept.
	 */
	public function remember_custom_field_labels( array $custom_fields ) {
		$labels = array();
		foreach ( $custom_fields as $field ) {
			$id = is_array( $field ) && is_string( $field['custom_field_id'] ?? null ) ? $field['custom_field_id'] : '';
			if ( '' !== $id && is_string( $field['label'] ?? null ) ) {
				$labels[ $id ] = $field['label'];
			}
		}

		return \Uncanny_Automator\App\Infrastructure\automator_vendor_field_labels()->remember( $this->get_platform_slug(), $this->label_connection_id(), self::CUSTOM_FIELD_LABELS, $labels );
	}

	/**
	 * Which Constant Contact connection the site holds, and where its calls go.
	 *
	 * @since 8.3.0
	 *
	 * @return App_V3_Route
	 */
	protected function new_route(): App_V3_Route {
		return new Constant_Contact_Route();
	}

	/**
	 * The `/v2` tokens, as the gate that deletes them once Constant Contact is proven on `/v3` sees them.
	 *
	 * @since 8.3.0
	 *
	 * @return App_Local_Token
	 */
	protected function new_local_token(): App_Local_Token {
		return new Constant_Contact_Local_Token( $this, $this->api );
	}

	/**
	 * Take the sign-in over once its tokens are stored: a new sign-in, which may be another account, so the account
	 * stored beside the old tokens is dropped; the sign-in's own read of the account stores it again
	 * ({@see remember_account()}).
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $credentials The tokens.
	 *
	 * @return bool
	 */
	public function store_credentials( $credentials ) {
		if ( is_array( $credentials ) ) {
			unset( $credentials['encoded_account_id'] );
		}
		$result = parent::store_credentials( $credentials );
		$this->adoption()->request();
		return $result;
	}

	/**
	 * Store the tokens a `/v2` refresh answered with (the same account's), tell the take-over its grant was refreshed
	 * ({@see Constant_Contact_Account_Adoption::after_refresh()}), then learn the account when it was never stored, and
	 * tell it again, so the sign-in's record follows the account. Under the lock the refresh holds. The take-over is told
	 * first: until the sign-in follows its new refresh token, a revoked connection's route could not tell the sign-in
	 * from the grant the vendor refused.
	 *
	 * @since 8.3.0
	 *
	 * @param array $credentials The refreshed tokens, with the account's id when it is known.
	 * @param array $before      The tokens the refresh replaced.
	 *
	 * @return bool
	 */
	public function store_refreshed_credentials( $credentials, $before ) {
		$result = parent::store_credentials( $credentials );
		$this->adoption()->after_refresh( $before, $credentials );

		if ( '' === Constant_Contact_Adoption_Context::account_id( $credentials ) ) {
			$learned = $this->learn_account( $credentials );
			if ( null !== $learned ) {
				$this->adoption()->after_refresh( $credentials, $learned );
			}
		}

		return $result;
	}

	/**
	 * Read the account through the `/v2` tokens just stored, as the sign-in does: pinned to `/v2`, where a revoked
	 * default connection would send an unpinned call to `/v3`.
	 *
	 * @param array $tokens The tokens the refresh stored.
	 *
	 * @return array|null The tokens as stored with the account's id; null when it can't be read or the tokens changed.
	 */
	private function learn_account( $tokens ) {
		try {
			$info = $this->api->on_route(
				false,
				function () {
					return $this->api->get_user_info();
				}
			);
		} catch ( Exception $error ) {
			return null; // The next refresh reads the account again.
		}

		return $this->remember_account( $tokens, $info['data'] ?? null );
	}

	/**
	 * @return Constant_Contact_Account_Adoption
	 */
	protected function adoption() {
		return new Constant_Contact_Account_Adoption();
	}

	/**
	 * Keep the Constant Contact account the tokens belong to (`encoded_account_id` from the account summary `/v2`
	 * `get_user_info` returns) beside them, so a validated sign-in is remembered by the account and a refresh does not
	 * lose it. One compare-and-swap against the stored row: written only while the database still holds the tokens the
	 * account was read through, so a disconnect, a take-over or another sign-in that landed meanwhile is never
	 * overwritten or brought back.
	 *
	 * @since 8.3.0
	 *
	 * @param array $tokens  The tokens the account was read through.
	 * @param mixed $account The account summary.
	 *
	 * @return array|null The grant as stored, with the account's id; null when nothing was stored.
	 */
	public function remember_account( $tokens, $account ) {
		$id = Constant_Contact_Adoption_Context::account_id( $account );
		if ( '' === $id || ! is_array( $tokens ) || empty( $tokens['refresh_token'] ) ) {
			return null;
		}

		$options = automator_options();
		$raw     = $options->get_stored_value( Constant_Contact_Route::LOCAL_TOKEN_OPTION );
		if ( null === $raw ) {
			return null;
		}
		$stored = Automator_Option_Formatter::format_value( $raw, null, null, Constant_Contact_Route::LOCAL_TOKEN_OPTION );
		if ( ! is_array( $stored ) || ( $stored['refresh_token'] ?? null ) !== $tokens['refresh_token'] || ( $stored['access_token'] ?? null ) !== ( $tokens['access_token'] ?? null ) ) {
			return null;
		}

		$stored['encoded_account_id'] = $id;

		return $options->update_option_if_unchanged( Constant_Contact_Route::LOCAL_TOKEN_OPTION, $stored, $raw ) ? $stored : null;
	}

	/**
	 * Fence the take-over before a disconnect removes the tokens it would hand over.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function delete_credentials() {
		( new Constant_Contact_Account_Adoption() )->before_credentials_removed();
		return parent::delete_credentials();
	}

	/**
	 * Whether Constant Contact's trigger runs: the platform reports configured targets for `constant-contact`, and
	 * the site turned on Enable triggers on the settings page. The switch is stored as 'on'/'off' as well as
	 * booleans, as App_Webhooks stores it.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return 0 < ( new Capability_Discovery() )->trigger_intent_version( 'constant-contact' )
			&& filter_var( automator_get_option( self::TRIGGERS_OPTION, false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The Constant Contact account the site's platform connection reaches: its `encoded_account_id`, the
	 * connection's `external_user_id`, which connection sync keeps on the row. '' while the site holds no such
	 * connection, or sync has not read it yet. Never asked of Constant Contact.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function account_id() {
		$connection = $this->route()->connection();
		$metadata   = null !== $connection ? $connection->metadata() : array();
		$id         = is_string( $metadata['external_user_id'] ?? null ) ? $metadata['external_user_id'] : '';

		return 1 === preg_match( Constant_Contact_Target_Shape::ACCOUNT_PATTERN, $id ) ? $id : '';
	}

	/**
	 * Whether an event was delivered on the connection the site uses: an event of another connection (a login this
	 * site replaced, one it no longer holds) never runs a recipe.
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
	 * Whether a new contact is for the list a trigger's List field names: "Any list" (-1) takes every new contact,
	 * a list takes a contact that was in it when the platform read it.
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
		$wanted = is_scalar( $meta['CONSTANT_CONTACT_LIST'] ?? null ) ? trim( (string) $meta['CONSTANT_CONTACT_LIST'] ) : '';
		$lists  = is_array( $event ) && is_array( $event['list_ids'] ?? null ) ? $event['list_ids'] : array();

		if ( '-1' === $wanted ) {
			return true;
		}

		return 1 === preg_match( self::LIST_ID_PATTERN, $wanted ) && in_array( $wanted, $lists, true );
	}

	/**
	 * The account's custom field labels by id, as the last read of the fields for the connection gave them (the
	 * custom-fields picker or the repeater); none before one. Never asked of Constant Contact: a trigger's tokens
	 * fall back to the field's id. Kept in the label store, so a trip that empties the picker's cache keeps them.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, string>
	 */
	public function custom_field_names() {
		$names = \Uncanny_Automator\App\Infrastructure\automator_vendor_field_labels()->labels( $this->get_platform_slug(), $this->label_connection_id(), self::CUSTOM_FIELD_LABELS );

		if ( Constant_Contact_Field_Labels_Migration::copied() ) {
			return $names;
		}

		// Until the copy ran (a targeted run skips the integration's load), the labels are still where releases
		// before the label store kept them; no trip deletes that option before the copy.
		foreach ( (array) automator_get_option( self::OPTION_CUSTOM_FIELDS_REPEATER, array() ) as $field ) {
			$id = is_array( $field ) && is_string( $field['custom_field_id'] ?? null ) ? $field['custom_field_id'] : '';
			if ( '' !== $id && ! isset( $names[ $id ] ) && is_string( $field['label'] ?? null ) && '' !== trim( $field['label'] ) ) {
				$names[ $id ] = trim( $field['label'] );
			}
		}

		return $names;
	}

	/**
	 * A time the platform gives (UTC, to the second), in the site's date and time format and time zone; '' when
	 * there is none, and the value as it is when it can't be read as a time.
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
	 * The list trigger's options: "Any list" first, then the account's lists.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_lists( $request ): array {
		unset( $request );

		try {
			$lists = $this->list_options();
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}

		$any = array(
			'text'  => esc_html_x( 'Any list', 'Constant Contact', 'uncanny-automator' ),
			'value' => '-1',
		);

		return $this->remote_data_success( array_merge( array( $any ), $lists ) );
	}

	/**
	 * The trigger's List field: "Any list" first, then the account's lists.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_list_trigger_config() {
		return array(
			'option_code'           => 'CONSTANT_CONTACT_LIST',
			'label'                 => esc_html_x( 'List', 'Constant Contact', 'uncanny-automator' ),
			'input_type'            => 'select',
			'options'               => array(),
			'required'              => true,
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'remote_data'           => $this->remote_data_load_config( 'lists' ),
		);
	}

	/**
	 * Validate credentials
	 *
	 * Note: this does seem redundant here as we already validate on initial authorization.
	 * Leaving in place as it's basically a backup check if the ua_option gets corrupted.
	 *
	 * @param mixed $credentials The credentials.
	 * @param array $args Optional arguments.
	 *
	 * @return mixed
	 * @throws Exception
	 */
	public function validate_credentials( $credentials, $args = array() ) {
		if ( empty( $credentials['access_token'] ) ) {
			throw new Exception( esc_html_x( 'Missing access token in credentials', 'Constant Contact', 'uncanny-automator' ) );
		}
		return $credentials;
	}

	/**
	 * Prepare credentials for storage.
	 *
	 * @param array $credentials The credentials.
	 *
	 * @return array
	 */
	public function prepare_credentials_for_storage( $credentials ) {
		// Add expires_at timestamp if we have expires_in.
		if ( isset( $credentials['expires_in'] ) ) {
			$credentials['expires_at'] = time() + intval( $credentials['expires_in'] );
		}

		// Clear the account info transient when storing new credentials.
		$this->delete_account_info();

		return $credentials;
	}

	/**
	 * Get account info - Override due to credentials being saved in transient.
	 *
	 * @return array
	 */
	public function get_account_info() {
		// Check transient first.
		$cached_info = get_transient( self::TRANSIENT_ACCOUNT_INFO );

		if ( false !== $cached_info ) {
			return $cached_info;
		}

		try {
			// Fetch user info from API.
			$user_info = $this->api->get_user_info();

			if ( ! isset( $user_info['data'] ) ) {
				throw new Exception( esc_html_x( 'Unable to fetch account information.', 'Constant Contact', 'uncanny-automator' ) );
			}

			// Store account info in transient.
			set_transient( self::TRANSIENT_ACCOUNT_INFO, $user_info['data'], DAY_IN_SECONDS );

			return $user_info['data'];
		} catch ( Exception $e ) {
			return array();
		}
	}

	/**
	 * Delete account info - Override due to credentials being saved in transient.
	 *
	 * @return void
	 */
	public function delete_account_info() {
		delete_transient( self::TRANSIENT_ACCOUNT_INFO );
	}

	////////////////////////////////////////////////////////////
	// Remote data
	////////////////////////////////////////////////////////////

	/**
	 * The lists, for an action: no "Any".
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_lists_strict( $request ): array {
		unset( $request );

		try {
			return $this->remote_data_success( $this->list_options() );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The tags, for an action.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_tags_strict( $request ): array {
		unset( $request );

		try {
			$response = $this->api->list_tags();
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}

		$options = array();
		foreach ( (array) ( $response['data']['tags'] ?? array() ) as $tag ) {
			if ( is_array( $tag ) && isset( $tag['tag_id'], $tag['name'] ) ) {
				$options[] = array(
					'text'  => (string) $tag['name'],
					'value' => (string) $tag['tag_id'],
				);
			}
		}

		return $this->remote_data_success( $options );
	}

	/**
	 * The deprecated "Create or update a contact" repeater: one row per custom field, keyed by its id.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_contact_fields_strict( $request ): array {
		unset( $request );

		try {
			$response      = $this->api->contact_fields_get();
			$custom_fields = $response['data']['custom_fields'] ?? array();

			if ( empty( $custom_fields ) || ! is_array( $custom_fields ) ) {
				throw new Exception( esc_html_x( 'No custom fields found on connected account.', 'Constant Contact', 'uncanny-automator' ) );
			}
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage(), 'rows' );
		}

		$this->remember_custom_field_labels( $custom_fields );

		$rows = array();
		foreach ( $custom_fields as $field ) {
			$rows[] = array(
				'CUSTOM_FIELD_ID'    => $field['custom_field_id'] ?? '',
				'CUSTOM_FIELD_NAME'  => $field['name'] ?? '',
				'CUSTOM_FIELD_VALUE' => '',
			);
		}

		return $this->remote_data_success( $rows, 'rows' );
	}

	/**
	 * The "Create or update a contact" transposed repeater: one field per custom field, kept between loads; the
	 * refresh button reads them again.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_custom_fields_strict( $request ): array {
		try {
			$field_properties = Constant_Contact_Custom_Fields::get_fields_for_repeater( $this, $this->api, $request->is_refresh() );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage(), 'field_properties' );
		}

		return $this->remote_data_success( $field_properties, 'field_properties' );
	}

	/**
	 * The account's lists as options.
	 *
	 * @return array<int, array{text: string, value: string}>
	 * @throws Exception When the lists can't be read.
	 */
	private function list_options() {
		$response = $this->api->list_memberships_get();
		$options  = array();

		foreach ( (array) ( $response['data']['lists'] ?? array() ) as $list ) {
			if ( is_array( $list ) && isset( $list['list_id'], $list['name'] ) ) {
				$options[] = array(
					'text'  => (string) $list['name'],
					'value' => (string) $list['list_id'],
				);
			}
		}

		return $options;
	}

	////////////////////////////////////////////////////////////
	// Common recipe helper methods
	////////////////////////////////////////////////////////////

	/**
	 * Get the email config.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_email_config( $option_code ) {
		return array(
			'option_code' => $option_code,
			'label'       => esc_html_x( 'Email', 'Constant Contact', 'uncanny-automator' ),
			'input_type'  => 'email',
			'required'    => true,
		);
	}

	/**
	 * Get the email from the parsed data.
	 *
	 * @param array $parsed The parsed data.
	 * @param string $option_code The option code.
	 *
	 * @return string
	 * @throws Exception
	 */
	public function get_email_from_parsed( $parsed, $option_code ) {
		$email = sanitize_text_field( $parsed[ $option_code ] ?? '' );

		if ( empty( $email ) ) {
			throw new Exception( esc_html_x( 'Email is required', 'Constant Contact', 'uncanny-automator' ) );
		}

		if ( false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			throw new Exception(
				sprintf(
					// translators: %s: Email address
					esc_html_x( 'Invalid email address: %s', 'Constant Contact', 'uncanny-automator' ),
					esc_html( $email )
				)
			);
		}

		return $email;
	}
}
