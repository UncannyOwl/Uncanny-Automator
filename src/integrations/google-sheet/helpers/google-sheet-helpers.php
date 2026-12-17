<?php
namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\App_Integrations\App_Local_Token;
use Uncanny_Automator\App_Integrations\App_V3_Route;
use Uncanny_Automator\App_Integrations\App_V3_Route_Helpers;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Google_Sheet_Helpers
 *
 * @property Google_Sheet_Api_Caller $api
 *
 * @method Google_Sheet_Route route()
 */
class Google_Sheet_Helpers extends App_Helpers {

	use App_V3_Route_Helpers;

	/**
	 * The trigger intent: its connection is the one the Google Sheets row triggers watch, so
	 * an event another connection delivered runs none of them
	 * ({@see App_Helpers::delivered_on_trigger_connection()}).
	 *
	 * @since 8.3.0
	 *
	 * @return Google_Sheet_Trigger_Intent
	 */
	protected function new_trigger_intent() {
		return new Google_Sheet_Trigger_Intent();
	}

	/**
	 * The uap_options table key for selecting the integration options.
	 * Using the original legacy key to preserve existing connections.
	 *
	 * @var string
	 */
	const OPTION_KEY = '_uncannyowl_google_sheet_settings';

	/**
	 * "Account info" transient key.
	 *
	 * Single source of truth for the cached account info: get_account_info(),
	 * store_account_info() and delete_account_info() must ALL use this constant.
	 * Previously get_account_info() read/wrote a hardcoded literal instead, so
	 * the key it cached under never matched the one disconnect deleted — the
	 * prior account reappeared on reconnect until the 24h TTL expired.
	 *
	 * @var string RESOURCE_OWNER_KEY
	 */
	const RESOURCE_OWNER_KEY = 'automator_google_sheet_user_info';

	/**
	 * The scope for fetching users google drives (legacy).
	 */
	const LEGACY_SCOPE_DRIVE = 'https://www.googleapis.com/auth/drive';

	/**
	 * The scope for fetching users google drives.
	 */
	const SCOPE_DRIVE = 'https://www.googleapis.com/auth/drive.file';

	/**
	 * The scope for fetching users spreadsheets.
	 */
	const SCOPE_SPREADSHEETS = 'https://www.googleapis.com/auth/spreadsheets';

	/**
	 * The scope for fetching profile info.
	 */
	const SCOPE_USERINFO = 'https://www.googleapis.com/auth/userinfo.profile';

	/**
	 * The scope for fetching user email.
	 */
	const SCOPE_USER_EMAIL = 'https://www.googleapis.com/auth/userinfo.email';

	/**
	 * The spreadsheets option key.
	 */
	const SPREADSHEETS_OPTIONS_KEY = 'automator_google_sheets_spreadsheets';

	/**
	 * Hash string for backwards compatibility
	 *
	 * @var string
	 */
	const HASH_STRING = 'Uncanny Automator Pro Google Sheet Integration';

	/**
	 * The set-up check of the row triggers' key columns; built on first use, set by tests.
	 *
	 * @var Google_Sheet_Key_Check|null
	 */
	private $key_check = null;

	/**
	 * Which Google Sheets connection the site holds, and where its calls go.
	 *
	 * @since 8.3.0
	 *
	 * @return App_V3_Route
	 */
	protected function new_route(): App_V3_Route {
		return new Google_Sheet_Route();
	}

	/**
	 * The `/v2` grant, as the gate that deletes it once Sheets is proven on
	 * `/v3` sees it.
	 *
	 * @since 8.3.0
	 *
	 * @return App_Local_Token
	 */
	protected function new_local_token(): App_Local_Token {
		return new Google_Sheet_Local_Token( $this, $this->api );
	}

	/**
	 * The cached account info goes with the rest: Sheets keeps it in a transient of its own.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function clear_account_info_cache() {
		parent::clear_account_info_cache();
		delete_transient( self::RESOURCE_OWNER_KEY );
	}

	//
	// Abstract overrides
	//

	/**
	 * Set properties for the helpers.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Set the credentials option name to the legacy key for backward compatibility
		$this->set_credentials_option_name( self::OPTION_KEY );
	}

	/** Retain the local grant for /v2 actions while owing its optional account adoption. @since 8.3.0 */
	public function store_credentials( $credentials ) {
		$result = parent::store_credentials( $credentials );
		( new Google_Sheet_Account_Adoption() )->request();
		return $result;
	}

	/** Fence a late adoption before validation cleanup or explicit disconnect erases credentials. @since 8.3.0 */
	public function delete_credentials() {
		( new Google_Sheet_Account_Adoption() )->before_credentials_removed();
		return parent::delete_credentials();
	}

	/**
	 * Method get_account_info - Override to use transients. An account that
	 * can't be read is an empty one.
	 *
	 * @return array The user info.
	 */
	public function get_account_info() {
		try {
			return $this->read_account_info();
		} catch ( Exception $e ) {
			return array(
				'avatar_uri' => '',
				'name'       => '',
				'email'      => '',
			);
		}
	}

	/**
	 * The connected account: as cached, else read now and cached. Unlike
	 * get_account_info(), a read that fails throws, so the settings page can
	 * say why.
	 *
	 * @since 8.3.0
	 *
	 * @return array The user info.
	 * @throws Exception When the account can't be read.
	 */
	public function read_account_info() {
		$saved_user_info = get_transient( self::RESOURCE_OWNER_KEY );

		if ( false !== $saved_user_info ) {
			return $saved_user_info;
		}

		$user_info = array(
			'avatar_uri' => '',
			'name'       => '',
			'email'      => '',
		);

		$user = $this->api->get_user_info();

		if ( empty( $user['data'] ) ) {
			return $user_info;
		}

		$user_info['name']       = $user['data']['name'];
		$user_info['avatar_uri'] = $user['data']['picture'];
		$user_info['email']      = $user['data']['email'];
		$this->store_account_info( $user_info );

		return $user_info;
	}

	/**
	 * Store account info - Override to use transients.
	 *
	 * @param array $user_info The user info.
	 *
	 * @return void
	 */
	public function store_account_info( $user_info ) {
		set_transient( self::RESOURCE_OWNER_KEY, $user_info, DAY_IN_SECONDS );
	}

	/**
	 * Delete account info - Override to use transients.
	 *
	 * @return void
	 */
	public function delete_account_info() {
		delete_transient( self::RESOURCE_OWNER_KEY );
	}

	//
	// Integration specific methods
	//

	/**
	 * Get the stored spreadsheets.
	 *
	 * @return array
	 */
	public function get_spreadsheets() {
		return (array) automator_get_option( self::SPREADSHEETS_OPTIONS_KEY, array() );
	}

	/**
	 * The linked spreadsheets the row triggers offer: those picked to watch
	 * ({@see is_picked_to_watch()}), or every one while the grant holds
	 * Google's full Drive access, which gets change notices for every file.
	 * Google sends the platform change notices only for a spreadsheet the
	 * signed-in user picked through the platform's picker, so a row trigger on
	 * any other runs only at the platform's background recheck.
	 *
	 * @since 8.3.0
	 *
	 * @return array Rows of get_spreadsheets().
	 */
	public function get_watchable_spreadsheets() {

		$spreadsheets = $this->get_spreadsheets();

		if ( $this->has_generic_drive_scope() ) {
			return $spreadsheets;
		}

		return array_values( array_filter( $spreadsheets, array( $this, 'is_picked_to_watch' ) ) );
	}

	/**
	 * Whether a linked spreadsheet was picked through the platform's picker
	 * ({@see picked_to_watch()}). One linked with the released picker, in the
	 * shape Google's in-page Picker saved it, has no mark.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $spreadsheet One linked row.
	 *
	 * @return bool
	 */
	public function is_picked_to_watch( $spreadsheet ) {
		return is_array( $spreadsheet ) && true === ( $spreadsheet['watchable'] ?? null );
	}

	/**
	 * A linked row marked as picked through the platform's picker, and when.
	 *
	 * @since 8.3.0
	 *
	 * @param array $spreadsheet One linked row.
	 * @param int   $now         When it was picked, as a Unix time.
	 *
	 * @return array
	 */
	public function picked_to_watch( array $spreadsheet, $now ) {
		$spreadsheet['watchable']    = true;
		$spreadsheet['watchable_at'] = (int) $now;

		return $spreadsheet;
	}

	/**
	 * Mark one linked spreadsheet as picked to watch, when it isn't yet; the
	 * list is written only when a row changes.
	 *
	 * @since 8.3.0
	 *
	 * @param string $spreadsheet_id The spreadsheet's id.
	 * @param int    $now            When, as a Unix time.
	 *
	 * @return void
	 */
	public function mark_picked_to_watch( $spreadsheet_id, $now ) {
		$this->change_marks(
			function ( array $linked ) use ( $spreadsheet_id, $now ) {
				foreach ( $linked as $index => $spreadsheet ) {
					if ( is_array( $spreadsheet ) && (string) ( $spreadsheet['id'] ?? '' ) === (string) $spreadsheet_id && ! $this->is_picked_to_watch( $spreadsheet ) ) {
						$linked[ $index ] = $this->picked_to_watch( $spreadsheet, $now );
					}
				}
				return $linked;
			}
		);
	}

	/**
	 * Take the "picked to watch" mark off one linked spreadsheet: the platform
	 * said it was never picked (`sheets_not_picked`). The rest of the entry is
	 * kept; the list is written only when a row changes.
	 *
	 * @since 8.3.0
	 *
	 * @param string $spreadsheet_id The spreadsheet's id.
	 *
	 * @return void
	 */
	public function unmark_picked_to_watch( $spreadsheet_id ) {
		$this->change_marks(
			function ( array $linked ) use ( $spreadsheet_id ) {
				foreach ( $linked as $index => $spreadsheet ) {
					if ( is_array( $spreadsheet ) && (string) ( $spreadsheet['id'] ?? '' ) === (string) $spreadsheet_id && $this->is_picked_to_watch( $spreadsheet ) ) {
						unset( $linked[ $index ]['watchable'], $linked[ $index ]['watchable_at'] );
					}
				}
				return $linked;
			}
		);
	}

	/**
	 * Change the watch marks under the list's lock. The list is written only when a row changes. A mark that cannot
	 * be saved (the list unreadable or busy) is skipped: the settings page that asked for it is drawn all the same,
	 * and the next load asks again.
	 *
	 * @param callable $change Takes the stored list and returns it with the marks changed.
	 *
	 * @return void
	 */
	private function change_marks( callable $change ) {
		try {
			$this->change_spreadsheets( $change );
		} catch ( \RuntimeException $unsaved ) {
			unset( $unsaved );
		}
	}

	/**
	 * The email of the account a sign-in just gave, read through that sign-in's
	 * own `/v2` grant whatever the `/v3` row says (seen live, 2026-11-21: after a
	 * revoke, the revoked row sent the read to `/v3`, which refused it on the
	 * site), '' when it can't be read.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function signed_in_email() {
		return $this->api->on_route(
			false,
			function () {
				return $this->connected_email();
			}
		);
	}

	/**
	 * The email of the Google account Sheets is connected to, '' when it is not
	 * connected: by the `/v2` grant, or on the shared Google account by the
	 * site's own connection.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function connected_email() {

		try {
			$connected = $this->route()->is_shared_account() ? null !== $this->route()->connection() : ! empty( $this->get_credentials() );
			if ( ! $connected ) {
				return '';
			}
		} catch ( Exception $e ) {
			return '';
		}

		$account = $this->get_account_info();

		return is_array( $account ) && is_string( $account['email'] ?? null ) ? strtolower( trim( $account['email'] ) ) : '';
	}

	/**
	 * Change the linked list from what the database holds now, under the option's lock.
	 *
	 * Every writer of the list changes it here: the picker save, a removal, the restore after a sign-in and the watch
	 * marks. A read the database did not answer is never taken for an empty list, and a change another request made
	 * between the read and the write is not lost.
	 *
	 * @since 8.3.0
	 *
	 * @param callable $change Takes the stored list and returns the new one.
	 *
	 * @return array The list now stored.
	 * @throws \RuntimeException When the list could not be read, the lock stayed held or the write was not kept; nothing was written.
	 */
	public function change_spreadsheets( callable $change ) {

		return (array) ( new Locked_Option_Change() )->change(
			self::SPREADSHEETS_OPTIONS_KEY,
			static function ( $stored ) use ( $change ) {
				return $change( is_array( $stored ) ? $stored : array() );
			},
			array(),
			false,
			false
		);
	}

	/**
	 * Store spreadsheets.
	 *
	 * @param array $spreadsheets The spreadsheets to store.
	 *
	 * @return boolean
	 */
	public function store_spreadsheets( $spreadsheets ) {
		return automator_update_option( self::SPREADSHEETS_OPTIONS_KEY, $spreadsheets, false );
	}

	/**
	 * Clears the connection data.
	 *
	 * @return true
	 */
	public function clear_connection() {
		$this->delete_credentials();
		$this->delete_account_info();
		return true;
	}

	////////////////////////////////////////////////////////////
	// Remote-data REST handlers
	//
	// Reachable via POST /wp-json/uap/v2/remote-data/googlesheet/{data},
	// where {data} matches the suffix on the method name. Dispatched
	// through Abstract_Helpers::process_remote_data_request().
	////////////////////////////////////////////////////////////

	/**
	 * Fetch spreadsheets for the actions' top-level select: every linked one.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_spreadsheets( $request ): array {
		try {
			return $this->remote_data_success( $this->spreadsheet_options( $this->get_spreadsheets(), $request ) );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * Fetch spreadsheets for the row triggers' top-level select: the ones
	 * picked to watch ({@see get_watchable_spreadsheets()}).
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_watchable_spreadsheets( $request ): array {
		try {
			return $this->remote_data_success( $this->spreadsheet_options( $this->get_watchable_spreadsheets(), $request ) );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The Spreadsheet select's options: the prompt, each spreadsheet, then the
	 * item's own saved spreadsheet when the list doesn't hold it.
	 *
	 * @param array                    $spreadsheets The rows to offer.
	 * @param Remote_Data_Request|null $request      The remote-data request.
	 *
	 * @return array
	 */
	private function spreadsheet_options( array $spreadsheets, $request ) {
		$options = array(
			array(
				'text'  => esc_html_x( 'Please select a spreadsheet', 'Google Sheets', 'uncanny-automator' ),
				'value' => '',
			),
		);

		foreach ( $spreadsheets as $spreadsheet ) {
			$options[] = array(
				'value' => $spreadsheet['id'],
				'text'  => $spreadsheet['name'],
			);
		}

		$saved = $this->saved_spreadsheet_option( $request, array_column( $spreadsheets, 'id' ) );
		if ( null !== $saved ) {
			$options[] = $saved;
		}

		return $options;
	}

	/**
	 * The spreadsheet the item being edited saved, when the list offered doesn't
	 * hold it (Disconnect empties the linked list, and the row triggers offer
	 * only the spreadsheets picked to watch), under the name the builder saved
	 * or else its id: a saved trigger or action never opens without its own
	 * spreadsheet, and its worksheet and columns load from it as before.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request|null $request The remote-data request.
	 * @param string[]                 $listed  The ids already offered.
	 *
	 * @return array{value: string, text: string}|null
	 */
	private function saved_spreadsheet_option( $request, array $listed ) {
		$item = null !== $request ? $request->get_item_id() : 0;
		if ( 0 === $item ) {
			return null;
		}

		$id = (string) get_post_meta( $item, 'GSSPREADSHEET', true );
		if ( '' === $id || in_array( $id, $listed, true ) ) {
			return null;
		}

		$name = sanitize_text_field( (string) get_post_meta( $item, 'GSSPREADSHEET_readable', true ) );

		return array(
			'value' => $id,
			'text'  => '' !== $name ? $name : $id,
		);
	}

	/**
	 * Fetch worksheets for the selected spreadsheet.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_worksheets( $request ): array {
		$spreadsheet_id = $request->get_field_value( 'GSSPREADSHEET' );

		if ( empty( $spreadsheet_id ) ) {
			return $this->remote_data_error(
				esc_html_x( 'Please select a spreadsheet', 'Google Sheets', 'uncanny-automator' )
			);
		}

		$worksheets = $this->get_worksheets_from_spreadsheet( $spreadsheet_id );

		return $this->remote_data_success( $worksheets );
	}

	/**
	 * Fetch worksheet columns as repeater rows.
	 *
	 * Returns rows under the `rows` key (not `options`) — `mapping_column` on
	 * the field config tells the repeater to key each row by `GS_COLUMN_NAME`.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_worksheets_columns( $request ): array {
		$spreadsheet_id = $request->get_field_value( 'GSSPREADSHEET' );
		$worksheet_id   = $request->get_field_value( 'GSWORKSHEET' );

		if ( empty( $spreadsheet_id ) ) {
			return $this->remote_data_error(
				esc_html_x( 'Please select a spreadsheet', 'Google Sheets', 'uncanny-automator' ),
				'rows'
			);
		}

		if ( empty( $worksheet_id ) ) {
			return $this->remote_data_error(
				esc_html_x( 'Please select a worksheet', 'Google Sheets', 'uncanny-automator' ),
				'rows'
			);
		}

		// Backwards compatibility.
		$worksheet_id = $this->calculate_hash( $worksheet_id );
		$response     = $this->api->get_rows( $spreadsheet_id, $worksheet_id );

		if ( false === $response->success ) {
			return $this->remote_data_error( $response->error, 'rows' );
		}

		$fields = array();

		if ( ! empty( $response ) && ! empty( $response->samples ) ) {
			$rows = array_shift( $response->samples );

			foreach ( $rows as $row ) {
				$fields[] = array(
					'GS_COLUMN_NAME'  => $row['key'],
					'GS_COLUMN_VALUE' => '',
				);
			}
		}

		return $this->remote_data_success( $fields, 'rows' );
	}

	/**
	 * Fetch worksheet columns as a flat select list for the lookup-match column
	 * picker on the update-row action.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_lookup_columns( $request ): array {
		$spreadsheet_id = $request->get_field_value( 'GSSPREADSHEET' );
		$worksheet_id   = $request->get_field_value( 'GSWORKSHEET' );

		if ( empty( $spreadsheet_id ) || empty( $worksheet_id ) ) {
			$error = empty( $spreadsheet_id )
				? esc_html_x( 'Please select a spreadsheet', 'Google Sheets', 'uncanny-automator' )
				: esc_html_x( 'Please select a worksheet', 'Google Sheets', 'uncanny-automator' );

			return $this->remote_data_error( $error );
		}

		$worksheet_id = $this->calculate_hash( $worksheet_id );
		$fields       = $this->api->get_columns( $spreadsheet_id, $worksheet_id );

		return $this->remote_data_success( $fields );
	}

	/**
	 * The headers of the worksheet's first row, for the row triggers' key column
	 * and watched columns. Each header is its own value, exactly as written: the
	 * platform matches header text byte for byte. A column with no header is left
	 * out, because nothing can name it; two columns with one header are refused,
	 * because the platform could not tell them apart.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_column_headers( $request ): array {
		$spreadsheet_id = $request->get_field_value( 'GSSPREADSHEET' );
		$worksheet_id   = $request->get_field_value( 'GSWORKSHEET' );

		if ( '' === $spreadsheet_id ) {
			return $this->remote_data_error( esc_html_x( 'Please select a spreadsheet', 'Google Sheets', 'uncanny-automator' ) );
		}

		if ( '' === $worksheet_id ) {
			return $this->remote_data_error( esc_html_x( 'Please select a worksheet', 'Google Sheets', 'uncanny-automator' ) );
		}

		try {
			$headers = $this->api->get_header_row( $spreadsheet_id, $this->calculate_hash( $worksheet_id ) );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}

		$options = array();
		foreach ( $headers as $header ) {
			if ( '' === $header ) {
				continue;
			}
			if ( isset( $options[ $header ] ) ) {
				return $this->remote_data_error(
					sprintf(
						/* translators: %s: A column header */
						esc_html_x( 'Two columns in row 1 are named “%s”. Give each a different name in the sheet, then choose the columns again.', 'Google Sheets', 'uncanny-automator' ),
						esc_html( $header )
					)
				);
			}
			$options[ $header ] = array(
				'value' => $header,
				'text'  => $header,
			);
		}

		if ( array() === $options ) {
			return $this->remote_data_error( esc_html_x( 'Row 1 of this worksheet has no column names. Name the columns in row 1, then choose them here.', 'Google Sheets', 'uncanny-automator' ) );
		}

		return $this->remote_data_success( array_values( $options ) );
	}

	/**
	 * The set-up check of a row trigger's key columns, for the read-only Key
	 * check field: what refuses the key is the field's error, anything else its
	 * value, as plain text (Google_Sheet_Key_Check::verdict()). It runs when the
	 * key columns change.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_key_check( $request ): array {
		$values  = $request->get_values();
		$verdict = $this->key_check()->verdict( array_intersect_key( $values, array_flip( array( 'GSSPREADSHEET', 'GSWORKSHEET', 'GSKEYCOLUMNS', 'GSWATCHEDCOLUMNS' ) ) ) );

		if ( '' !== $verdict['refusal'] ) {
			return $this->remote_data_error( $verdict['refusal'] );
		}

		return array(
			'success' => true,
			'value'   => wp_specialchars_decode( $verdict['note'], ENT_QUOTES ),
		);
	}

	//
	// Scopes
	//

	/**
	 * Get the scopes.
	 *
	 * @return array
	 */
	public function get_required_scopes() {
		return array(
			self::SCOPE_DRIVE,
			self::SCOPE_SPREADSHEETS,
			self::SCOPE_USERINFO,
			self::SCOPE_USER_EMAIL,
		);
	}

	/**
	 * Check if there are missing scopes - copied from original helpers
	 *
	 * @param null|array $credentials
	 *
	 * @return boolean
	 */
	public function has_missing_scope( $credentials = null ) {
		$credentials = is_null( $credentials )
			? $this->get_credentials()
			: $credentials;

		$scopes       = $this->get_required_scopes();
		$client_scope = $credentials['scope'] ?? '';

		if ( empty( $client_scope ) ) {
			return true;
		}

		$has_missing_scope = false;

		foreach ( $scopes as $scope ) {
			if ( self::SCOPE_DRIVE === $scope || self::LEGACY_SCOPE_DRIVE === $scope ) {
				continue; // Skip drive scope check. If there is drive already then proceed.
			}
			if ( false === strpos( $client_scope, $scope ) ) {
				$has_missing_scope = true;
			}
		}

		return $has_missing_scope;
	}

	/**
	 * Get client scopes - copied from original helpers
	 *
	 * @return false|string[]
	 */
	public function get_client_scopes() {
		try {
			$client = $this->get_credentials();
		} catch ( Exception $e ) {
			return false;
		}

		$scope = $client['scope'] ?? '';

		if ( empty( $scope ) ) {
			return false;
		}

		return explode( ' ', $scope );
	}

	/**
	 * Check if user has generic drive scope.
	 *
	 * @return boolean
	 */
	public function has_generic_drive_scope() {
		$scopes = $this->get_client_scopes();
		return is_array( $scopes ) && in_array( self::LEGACY_SCOPE_DRIVE, $scopes, true );
	}

	//
	// Misc helpers
	//

	/**
	 * Get worksheets from spreadsheet.
	 *
	 * @param string $spreadsheet_id
	 * @return array
	 */
	public function get_worksheets_from_spreadsheet( $spreadsheet_id ) {
		$options = array();

		if ( '-1' === $spreadsheet_id ) {
			return $options;
		}

		$req_action_id        = automator_filter_input( 'item_id', INPUT_POST );
		$current_worksheet_id = get_post_meta( $req_action_id, 'GSWORKSHEET', true );

		try {
			$response   = $this->api->get_worksheets( $spreadsheet_id );
			$worksheets = $response['data'] ?? array();

			if ( empty( $worksheets ) ) {
				return $options;
			}

			foreach ( $worksheets as $worksheet ) {
				if ( ! isset( $worksheet['properties'] ) ) {
					continue;
				}

				$properties = $worksheet['properties'];

				if ( ! isset( $properties['sheetId'] ) || ! isset( $properties['title'] ) ) {
					continue;
				}

				$worksheet_id = $this->maybe_generate_sheet_id( $properties['sheetId'] );

				// Backwards compatibility for users who migrated already and re-built the action with zero worksheet id.
				if ( 0 === $this->calculate_hash( $worksheet_id ) && '0' === $current_worksheet_id ) {
					$worksheet_id = 0;
				}

				$options[] = array(
					'value' => $worksheet_id,
					'text'  => $properties['title'],
				);
			}
		} catch ( Exception $e ) {
			$options[] = array(
				'value' => '-1',
				'text'  => 'API Exception ' . $e->getMessage(),
			);
		}

		return $options;
	}

	/**
	 * Maybe generate sheet ID - copied from pre-release
	 *
	 * @param int $id
	 * @return string
	 */
	public function maybe_generate_sheet_id( $id ) {
		if ( 0 === (int) $id ) {
			$hashed = sha1( self::HASH_STRING );
			$id     = substr( $hashed, 0, 9 );
		}

		return $id;
	}

	/**
	 * Calculate hash for backwards compatibility.
	 *
	 * @param string $worksheet_id
	 *
	 * @return string
	 */
	public function calculate_hash( $worksheet_id ) {
		$hashed   = sha1( self::HASH_STRING );
		$sheet_id = substr( $hashed, 0, 9 );

		if ( (string) $worksheet_id === (string) $sheet_id || intval( '-1' ) === intval( $worksheet_id ) ) {
			$worksheet_id = 0;
		}

		return $worksheet_id;
	}

	//
	// Common recipe fields
	//

	/**
	 * The actions' Spreadsheet field: every linked spreadsheet.
	 *
	 * @return array
	 */
	public function get_spreadsheet_field() {
		return $this->spreadsheet_field(
			/* translators: 1: Opens the link to the settings page. 2: Closes it. */
			esc_html_x(
				'Not listed? Pick it on the %1$ssettings page%2$s.',
				'Google Sheets',
				'uncanny-automator'
			),
			'spreadsheets'
		);
	}

	/**
	 * The row triggers' Spreadsheet field: the spreadsheets picked to watch
	 * ({@see get_watchable_spreadsheets()}), and the item's own saved one.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_watchable_spreadsheet_field() {
		return $this->spreadsheet_field(
			/* translators: 1: Opens the link to the settings page. 2: Closes it. */
			esc_html_x(
				"Don't see it? Pick it with Select new sheet(s) on the %1\$ssettings page%2\$s.",
				'Google Sheets',
				'uncanny-automator'
			),
			'watchable_spreadsheets'
		);
	}

	/**
	 * The Spreadsheet field, its description linking to the settings page.
	 *
	 * @param string $description Escaped, with %1$s and %2$s around the link text.
	 * @param string $segment     The remote-data segment of its options.
	 *
	 * @return array
	 */
	private function spreadsheet_field( $description, $segment ) {
		return array(
			'option_code'           => 'GSSPREADSHEET',
			'label'                 => esc_html_x( 'Spreadsheet', 'Google Sheets', 'uncanny-automator' ),
			// The builder renders a description as Markdown, so the link is a Markdown link.
			'description'           => sprintf( $description, '[', '](' . esc_url( $this->get_settings_page_url() ) . ')' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_load_config( $segment ),
		);
	}

	/**
	 * Get worksheet field configuration.
	 *
	 * @return array
	 */
	public function get_worksheet_field() {
		return array(
			'option_code'           => 'GSWORKSHEET',
			'label'                 => esc_html_x( 'Worksheet', 'Google Sheets', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'options_show_id'       => false,
			'supports_custom_value' => false,
			'remote_data'           => $this->remote_data_parent_config( 'worksheets', array( 'GSSPREADSHEET' ) ),
		);
	}

	/**
	 * Key columns field of the row triggers: one to three headers whose values
	 * together tell rows apart, stored as a JSON list. Its tokens are built from
	 * the choice, so the field offers none of its own.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_key_columns_field() {
		return array(
			'option_code'              => 'GSKEYCOLUMNS',
			'label'                    => esc_html_x( 'Key columns', 'Google Sheets', 'uncanny-automator' ),
			'description'              => esc_html_x( 'Must differ in every row, like Order ID and Email. Empty keys are skipped.', 'Google Sheets', 'uncanny-automator' ),
			'input_type'               => 'select',
			'required'                 => true,
			'supports_multiple_values' => true,
			'supports_custom_value'    => false,
			'options'                  => array(),
			'options_show_id'          => false,
			'relevant_tokens'          => array(),
			'remote_data'              => $this->remote_data_parent_config( 'column_headers', array( 'GSWORKSHEET' ) ),
		);
	}

	/**
	 * Key check field of the row triggers: read-only, it shows what the set-up
	 * check found each time the key columns change. Saving runs the check again
	 * (Google_Sheet_Key_Check_Refusals).
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_key_check_field() {
		return array(
			'option_code'     => 'GSKEYCHECK',
			'label'           => esc_html_x( 'Key column uniqueness', 'Google Sheets', 'uncanny-automator' ),
			'input_type'      => 'text',
			'read_only'       => true,
			'required'        => false,
			'supports_tokens' => false,
			'relevant_tokens' => array(),
			'remote_data'     => $this->remote_data_parent_config( 'key_check', array( 'GSKEYCOLUMNS' ) ),
		);
	}

	/**
	 * Watched columns field of the row triggers, stored as a JSON list of headers.
	 * Its tokens are built from the choice, so the field offers none of its own.
	 *
	 * @since 8.3.0
	 *
	 * @param string $description What the columns do in this trigger, before how the sheet is checked.
	 *
	 * @return array
	 */
	public function get_watched_columns_field( $description ) {
		return array(
			'option_code'              => 'GSWATCHEDCOLUMNS',
			'label'                    => esc_html_x( 'Columns', 'Google Sheets', 'uncanny-automator' ),
			'description'              => $description,
			'input_type'               => 'select',
			'required'                 => true,
			'supports_multiple_values' => true,
			'supports_custom_value'    => false,
			'options'                  => array(),
			'options_show_id'          => false,
			'relevant_tokens'          => array(),
			'remote_data'              => $this->remote_data_parent_config( 'column_headers', array( 'GSWORKSHEET' ) ),
		);
	}

	/**
	 * How the platform reads a sheet, said under the fields of both row triggers.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function row_trigger_timing_help() {
		return esc_html_x( "Rows already in the sheet don't run this recipe. Several edits to one row run it once, and rows written by an app or script count too.", 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * Whether the row triggers run: the platform takes
	 * configured Sheets targets, and the site turned on Enable triggers on the
	 * Google Sheets settings page. The switch is stored as 'on'/'off' as well as
	 * booleans, as App_Webhooks stores it.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return 0 < ( new Capability_Discovery() )->trigger_intent_version( 'google_sheets' )
			&& filter_var( automator_get_option( 'automator_google_sheets_triggers_enabled', false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Google's numeric tab id of a row trigger's worksheet. The first tab is stored
	 * as the 9-character hash; "-1" and anything that is not a tab id are no tab.
	 *
	 * @since 8.3.0
	 *
	 * @param array $meta The trigger's meta.
	 *
	 * @return int|null
	 */
	public function tab_id( array $meta ) {
		$stored = isset( $meta['GSWORKSHEET'] ) && is_scalar( $meta['GSWORKSHEET'] ) ? (string) $meta['GSWORKSHEET'] : '';
		if ( '' === $stored || '-1' === $stored ) {
			return null;
		}

		$tab = (string) $this->calculate_hash( $stored );

		return ctype_digit( $tab ) ? (int) $tab : null;
	}

	/**
	 * The headers a row trigger watches, in the order they were chosen, without
	 * empty or repeated entries. Stored as a JSON list.
	 *
	 * @since 8.3.0
	 *
	 * @param array $meta The trigger's meta.
	 *
	 * @return string[]
	 */
	public function watched_headers( array $meta ) {
		return $this->stored_headers( $meta['GSWATCHEDCOLUMNS'] ?? array() );
	}

	/**
	 * The headers of a row trigger's key: one to three, without empty or repeated
	 * entries, sorted in byte order as the platform stores them, so the order they
	 * were picked in does not matter. Stored as a JSON list; anything else, or more
	 * than three, is no key.
	 *
	 * @since 8.3.0
	 *
	 * @param array $meta The trigger's meta.
	 *
	 * @return string[]
	 */
	public function key_headers( array $meta ) {
		$headers = $this->stored_headers( $meta['GSKEYCOLUMNS'] ?? array() );
		if ( 3 < count( $headers ) ) {
			return array();
		}

		sort( $headers, SORT_STRING );

		return $headers;
	}

	/**
	 * @return Google_Sheet_Key_Check
	 */
	private function key_check() {
		if ( null === $this->key_check ) {
			$this->key_check = new Google_Sheet_Key_Check( $this );
		}

		return $this->key_check;
	}

	/**
	 * A stored list of headers, in the order they were chosen, without empty or
	 * repeated entries. The builder stores a multiple select as a JSON list.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return string[]
	 */
	public function stored_headers( $stored ) {
		$decoded = is_string( $stored ) ? json_decode( $stored, true ) : $stored;
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$headers = array();
		foreach ( $decoded as $header ) {
			if ( is_string( $header ) && '' !== $header && ! in_array( $header, $headers, true ) ) {
				$headers[] = $header;
			}
		}

		return $headers;
	}
}

// Pro compatibility - provide alias for backward compatibility
class_alias(
	'Uncanny_Automator\Integrations\Google_Sheet\Google_Sheet_Helpers',
	'Uncanny_Automator\Google_Sheet_Helpers'
);
