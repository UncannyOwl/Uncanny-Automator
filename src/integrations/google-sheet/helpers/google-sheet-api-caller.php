<?php
namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;
use Exception;

/**
 * Google Sheet API Caller
 *
 * Each call goes where Google_Sheet_Route says (core's App_V3_Route_Caller):
 * `/v3/google-sheets/<route>` on the site's platform connection, or
 * `/v2/google` with the site's `/v2` grant while its take-over has not landed
 * or the off-switch sends it back. A call whose `/v3` body differs from its
 * `/v2` one decides the route once and builds that route's body. On `/v3` the
 * shared caller tells every refusal (Platform_Failure_Message); Sheets' own
 * wording is `/v2` only.
 *
 * @package Uncanny_Automator\Integrations\Google_Sheet
 * @since 5.0
 *
 * @property Google_Sheet_Helpers $helpers
 */
class Google_Sheet_Api_Caller extends App_V3_Route_Caller {

	/** Where the calls went before the shared Google account. */
	const V2_ENDPOINT = 'v2/google';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/google-sheets';

	/**
	 * How get_rows() names a column whose header cell is blank: this, then the
	 * column's letter. The sheet has no such name, so nothing can match it.
	 */
	const UNNAMED_COLUMN = 'COLUMN:';

	//
	// Abstract overrides
	//

	/**
	 * Set the properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Override the credential request key until migration to the vault.
		$this->set_credential_request_key( 'access_token' );
	}

	/**
	 * @return string
	 *
	 * @since 8.3.0
	 */
	protected function v2_endpoint(): string {
		return self::V2_ENDPOINT;
	}

	/**
	 * @return string
	 *
	 * @since 8.3.0
	 */
	protected function v3_endpoint(): string {
		return self::V3_ENDPOINT;
	}

	/**
	 * @return string
	 *
	 * @since 8.3.0
	 */
	protected function helpers_class(): string {
		return Google_Sheet_Helpers::class;
	}

	/**
	 * Google's numeric sheet id as the `/v3` routes take it: an integer, 0 for
	 * the first tab (saved as its hash). A value that is not a whole number is
	 * sent as it is, so the platform refuses it rather than a wrong tab being read.
	 *
	 * @param mixed $worksheet_id The saved id.
	 *
	 * @return mixed
	 */
	private function v3_worksheet_id( $worksheet_id ) {
		$worksheet_id = $this->helpers->calculate_hash( $worksheet_id );

		if ( is_int( $worksheet_id ) ) {
			return $worksheet_id;
		}

		return is_string( $worksheet_id ) && ctype_digit( $worksheet_id ) ? (int) $worksheet_id : $worksheet_id;
	}

	/**
	 * Check a `/v2` answer for errors.
	 *
	 * Surfaces the platform's own reason rather than a generic endpoint string.
	 * `/v2/google` answers a failure with an error envelope whose
	 * `error.description` carries the actionable text ("Unable to parse range:
	 * 'ny2025'!A2:A" for a renamed worksheet tab, "Your license has expired.");
	 * on `Api_Caller::api_request()`'s caught-exception path that same text
	 * arrives as a plain `error` string. Collapsing every non-200 into
	 * "v2/google failed" made an expired licence, a spent credit balance, a
	 * renamed tab and an empty header row indistinguishable to the user.
	 *
	 * @param array $response The response array.
	 * @param array $args The arguments.
	 *
	 * @return void
	 * @throws Exception When the response is not a success.
	 */
	protected function check_for_v2_errors( $response, $args ) {

		// 4xx: the shared handler matches the registered credential patterns and
		// otherwise throws error.description via Api_Caller::extract_error_message().
		parent::check_for_v2_errors( $response, $args );

		$code = absint( $response['statusCode'] ?? 0 );

		if ( 200 === $code ) {
			return;
		}

		// Everything else non-200: a 5xx, a transport failure (code 0), or a 4xx
		// whose envelope held nothing usable. Prefer the real message and keep the
		// endpoint name only as the last resort.
		$message = $this->extract_error_message( $response );

		if ( '' === $message ) {
			$message = sprintf(
				// translators: %s: API endpoint
				esc_html_x( '%s failed', 'Google Sheet', 'uncanny-automator' ),
				$this->get_api_endpoint()
			);
		}

		throw new Exception( esc_html( $message ), absint( $code ) );
	}

	//
	// Integration specific methods
	//

	/**
	 * API call to get user info.
	 *
	 * @return array|void
	 * @throws Exception
	 */
	public function get_user_info() {
		// The shared account's name, email and picture, as the platform keeps them.
		if ( $this->on_v3() ) {
			return $this->request_on( true, array( 'action' => 'get_account_info' ) );
		}

		// Validate the scope.
		$client = $this->helpers->get_credentials();
		$scope  = $client['scope'] ?? '';

		if ( empty( $scope ) ) {
			return;
		}

		$info_scope  = $this->helpers->get_const( 'SCOPE_USERINFO' );
		$email_scope = $this->helpers->get_const( 'SCOPE_USER_EMAIL' );

		if ( ! ( strpos( $scope, $info_scope ) || strpos( $scope, $email_scope ) ) ) {
			return;
		}

		return $this->request_on( false, 'user_info' );
	}

	/**
	 * Get worksheets from spreadsheet.
	 *
	 * @param string $spreadsheet_id
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_worksheets( $spreadsheet_id ) {
		return $this->api_request(
			array(
				'action'         => 'get_worksheets',
				'spreadsheet_id' => $spreadsheet_id,
			)
		);
	}

	/**
	 * API call to get rows.
	 *
	 * @param string $spreadsheet_id
	 * @param string $worksheet_id
	 *
	 * @return object|array
	 * @throws Exception
	 */
	public function get_rows( $spreadsheet_id, $worksheet_id ) {
		$options = array();

		try {
			$api_response = $this->read_rows( $spreadsheet_id, $worksheet_id );

			if ( is_array( $api_response['data'] ) ) {
				if ( ! empty( $api_response['data'][0] ) ) {
					foreach ( $api_response['data'][0] as $key => $heading ) {
						// A header written as "0" is a name, as the platform reads it.
						if ( ! is_scalar( $heading ) || '' === (string) $heading ) {
							$heading = self::UNNAMED_COLUMN . $this->num2alpha( (int) $key );
						}
						$options[] = array(
							'key'  => $heading,
							'type' => 'text',
							'data' => $heading,
						);
					}

					$response = (object) array(
						'success' => true,
						'samples' => array( $options ),
					);
				}
			}
		} catch ( Exception $e ) {
			$response = (object) array(
				'success' => false,
				'error'   => 'Error: Couldn\'t fetch rows. ' . $e->getMessage(),
			);
		}

		return $response;
	}

	/**
	 * The worksheet's first row, each cell as Google wrote it: an empty header
	 * stays empty and nothing is renamed. Row triggers match headers byte for
	 * byte with the platform, which reads the same row; get_rows() names an empty
	 * header `COLUMN:<letter>` for the actions.
	 *
	 * @since 8.3.0
	 *
	 * @param string     $spreadsheet_id The spreadsheet.
	 * @param int|string $worksheet_id   Google's numeric sheet id.
	 *
	 * @return string[]
	 * @throws Exception When the platform cannot read the worksheet.
	 */
	public function get_header_row( $spreadsheet_id, $worksheet_id ) {
		$response = $this->read_rows( $spreadsheet_id, $worksheet_id );

		$first = $response['data'][0] ?? array();
		if ( ! is_array( $first ) ) {
			return array();
		}

		return array_map(
			static function ( $cell ) {
				return is_scalar( $cell ) ? (string) $cell : '';
			},
			array_values( $first )
		);
	}

	/**
	 * The worksheet's rows as the actions and triggers read them, of which
	 * only the first, the header row, is used: `get_rows` on `/v2`,
	 * `get-headers` on `/v3`, which reads row 1 alone in the same shape.
	 *
	 * @param string     $spreadsheet_id The spreadsheet.
	 * @param int|string $worksheet_id   Google's numeric sheet id.
	 *
	 * @return array
	 * @throws Exception When the platform cannot read the worksheet.
	 */
	private function read_rows( $spreadsheet_id, $worksheet_id ) {
		$v3 = $this->on_v3();

		return $this->request_on(
			$v3,
			array(
				'action'         => $v3 ? 'get_headers' : 'get_rows',
				'spreadsheet_id' => $spreadsheet_id,
				'worksheet_id'   => $v3 ? $this->v3_worksheet_id( $worksheet_id ) : $worksheet_id,
			)
		);
	}

	/**
	 * Get columns for a worksheet.
	 *
	 * @param string $spreadsheet_id
	 * @param string $worksheet_id
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_columns( $spreadsheet_id, $worksheet_id ) {
		$response = $this->get_rows( $spreadsheet_id, $worksheet_id );
		$fields   = array();

		if ( ! empty( $response ) && ! empty( $response->samples ) ) {
			$rows = array_shift( $response->samples );
			foreach ( $rows as $index => $r ) {
				$num2alpha = sprintf( '1-%1$s2:%1$s', $this->num2alpha( $index ) );
				$fields[]  = array(
					'value' => $num2alpha,
					'text'  => $r['key'],
				);
			}
		}

		return $fields;
	}

	/**
	 * Convert number to alpha.
	 *
	 * @param int $n
	 *
	 * @return string
	 */
	private function num2alpha( $n ) {
		for ( $r = ''; $n >= 0; $n = intval( $n / 26 ) - 1 ) {
			$r = chr( $n % 26 + 0x41 ) . $r;
		}

		return $r;
	}

	/**
	 * Append a row to a worksheet.
	 *
	 * On `/v3` the row goes by its column names when it can
	 * ({@see self::appends_by_name()}): `values_by_header`, column name =>
	 * value, and beside it `key_values`, the same cells as a list in column
	 * order. The platform reads row 1 in the same call. When row 1 holds every
	 * name it writes each value under its header, so a column inserted since
	 * the recipe was saved moves nothing; when a name is not in row 1 (a recipe
	 * saved before names were kept exactly could hold a header with a run of
	 * spaces collapsed) it writes the row in column order from `key_values`, as
	 * every release did, and answers with a warning that lists the names, which
	 * the step shows as a notice. The request goes as JSON, the names as the
	 * header listing gave them, and as an object even when every name reads as
	 * a number; a form key would cut a name at its first `]`. A row that can't
	 * go by name sends `key_values` alone, as before. `/v2` is unchanged.
	 *
	 * @param string $spreadsheet_id The spreadsheet.
	 * @param string $worksheet_id   The worksheet, as saved.
	 * @param array  $row_data       Column name => value, in the recipe's order.
	 * @param array  $action_data    The action data.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the row.
	 */
	public function append_row( $spreadsheet_id, $worksheet_id, $row_data, $action_data ) {

		$v3       = $this->on_v3();
		$row_data = (array) $row_data;

		$body = array(
			'action'         => 'append_row',
			'spreadsheet_id' => $spreadsheet_id,
			'worksheet_id'   => $v3 ? $this->v3_worksheet_id( $worksheet_id ) : $worksheet_id,
		);

		if ( ! $v3 ) {
			$body['key_values'] = $row_data;
			return $this->request_on( false, $body, $action_data );
		}

		if ( $this->appends_by_name( $row_data ) ) {
			$body['values_by_header'] = (object) $row_data;
			$body['key_values']       = array_values( $row_data );
			return $this->request_on( true, $body, $action_data, array( 'json_body' => true ) );
		}

		$body['key_values'] = array_values( $row_data );

		return $this->request_on( true, $body, $action_data );
	}

	/**
	 * Whether a row goes to `/v3` by its column names. Only when every column
	 * the recipe writes has a name in row 1: a blank header has none (the
	 * platform cannot write its column by name), and get_rows()'s
	 * `COLUMN:<letters>` label for it is no header at all. Only that exact
	 * label is one, in its own column: the recipe's rows are the sheet's
	 * columns in order (the field lists them all, read only), so the label of
	 * the row at position N is the prefix and column N's letters, nothing else.
	 * A real header such as `COLUMN:Revenue`, `COLUMN:ID` in column B, or
	 * another column's label is a name. Such a row keeps going in column order,
	 * exactly as every row went before.
	 *
	 * The default the build chose (issue #9746); the integration lead may
	 * change it here.
	 *
	 * @since 8.3.0
	 *
	 * @param array $row_data Column name => value.
	 *
	 * @return bool
	 */
	public function appends_by_name( array $row_data ) {

		if ( array() === $row_data ) {
			return false;
		}

		foreach ( array_keys( $row_data ) as $position => $name ) {
			$name = (string) $name;

			if ( '' === $name || $this->is_unnamed_column_label( $name, $position ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a column name is get_rows()'s label for the blank header of the
	 * column at `$position`: the prefix and that column's letters as
	 * num2alpha() writes them.
	 *
	 * @since 8.3.0
	 *
	 * @param string $name     The column name.
	 * @param int    $position The column's position, 0 for column A.
	 *
	 * @return bool
	 */
	private function is_unnamed_column_label( $name, $position ) {
		return self::UNNAMED_COLUMN . $this->num2alpha( (int) $position ) === $name;
	}

	/**
	 * Find the rows whose lookup column holds the value and update them.
	 *
	 * @param string $spreadsheet_id   The spreadsheet.
	 * @param string $range            The lookup column from row 2, for example `Orders!B2:B`.
	 * @param string $spreadsheet_name The worksheet's title.
	 * @param mixed  $lookup_value     The value to match.
	 * @param string $values           The JSON rows of cells to write; null leaves a cell as it is.
	 * @param mixed  $update_multiple  Whether every match is updated, as the action saved it.
	 * @param array  $action_data      The action data.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the update.
	 *
	 * @since 8.3.0
	 */
	public function match_and_update( $spreadsheet_id, $range, $spreadsheet_name, $lookup_value, $values, $update_multiple, $action_data ) {

		$v3 = $this->on_v3();

		$body = array(
			'action'                      => 'match_and_update',
			'range'                       => $range,
			'spreadsheet_id'              => $spreadsheet_id,
			'spreadsheet_name'            => $spreadsheet_name,
			'should_update_multiple_rows' => $v3 ? $this->v3_flag( $update_multiple ) : $update_multiple,
			'lookup_value'                => $lookup_value,
			'values'                      => $values,
		);

		return $this->request_on( $v3, $body, $action_data );
	}

	/**
	 * A saved checkbox as the `/v3` route's `"true"` or `"false"`.
	 *
	 * @param mixed $value The saved value.
	 *
	 * @return string
	 */
	private function v3_flag( $value ) {
		return true === $value || 'true' === $value || '1' === $value || 1 === $value ? 'true' : 'false';
	}
}
