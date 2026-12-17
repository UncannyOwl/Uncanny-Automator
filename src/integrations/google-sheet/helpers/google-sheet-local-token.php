<?php
/**
 * Google Sheets Local Token
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App_Integrations\App_Live_Actions;
use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;
use RuntimeException;

/**
 * The `/v2` Sheets grant (the option `_uncannyowl_google_sheet_settings`), as
 * the shared gate that deletes it once `/v3` is proven sees it
 * ({@see \Uncanny_Automator\App_Integrations\App_Local_Token_Retirement}),
 * on core's App_V3_Route_Local_Token.
 *
 * The resources are the spreadsheets live recipes use: both row actions'
 * Spreadsheet field (`GSSPREADSHEET`) and the row triggers'. A spreadsheet is
 * read as its worksheets (each id and title, in Google's order) and the header
 * row of every worksheet a live recipe names on it; no row is written.
 *
 * @property Google_Sheet_Helpers $helpers
 *
 * @since 8.3.0
 */
final class Google_Sheet_Local_Token extends App_V3_Route_Local_Token {

	/** The row actions. */
	private const ACTION_CODES = array( 'SHEET_ADD_ROW_V2', 'SHEET_UPDATE_ROW_V2' );

	/** The row triggers. */
	private const TRIGGER_CODES = array( 'GOOGLESHEET_ROW_ADDED', 'GOOGLESHEET_ROW_UPDATED' );

	/**
	 * The spreadsheets live_resources() last found: each one's name and the worksheets recipes name on it.
	 *
	 * @var array<string, array{label: string, tabs: array<string, int|string>}>|null
	 */
	private $resources = null;

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * The take-over connection keeps the grant's scope: when the grant opens
	 * any spreadsheet, its Google user is kept first, so the row triggers
	 * keep watching every recipe's sheet ({@see Google_Sheet_Account_Sheets}).
	 *
	 * @return void
	 */
	public function delete_local_token(): void {

		( new Google_Sheet_Account_Sheets( $this->helpers ) )->keep_take_over();

		parent::delete_local_token();
	}

	/**
	 * @return array<string, string> Each spreadsheet's saved name, or its id, by id.
	 */
	public function live_resources(): array {

		$this->resources = $this->collect();

		return array_map(
			static function ( array $entry ): string {
				return $entry['label'];
			},
			$this->resources
		);
	}

	/**
	 * @param string $resource_id A spreadsheet id.
	 * @param bool   $v3       Whether the reads go to `/v3/google-sheets`.
	 *
	 * @return array{worksheets: array<int, array{0: int, 1: string}>} And `headers:{tab}` for each worksheet recipes name.
	 * @throws RuntimeException When there is no caller to read with.
	 * @throws \Exception       When the path cannot read the spreadsheet.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		$caller    = $this->caller();
		$resources = $this->resources ?? $this->collect();
		$tabs      = array_values( $resources[ $resource_id ]['tabs'] ?? array() );

		return $caller->on_route(
			$v3,
			function ( Google_Sheet_Api_Caller $api ) use ( $resource_id, $tabs ): array {
				$answer = array( 'worksheets' => $this->worksheets( $api->get_worksheets( $resource_id ) ) );
				foreach ( $tabs as $tab ) {
					$answer[ 'headers:' . $tab ] = $api->get_header_row( $resource_id, $tab );
				}

				return $answer;
			}
		);
	}

	/**
	 * Every spreadsheet live row actions and row triggers use, sorted by id.
	 *
	 * @return array<string, array{label: string, tabs: array<string, int|string>}>
	 */
	private function collect(): array {

		$resources = array();

		foreach ( App_Live_Actions::of( self::ACTION_CODES ) as $action ) {
			$this->add( $resources, $action['meta'] );
		}

		foreach ( self::TRIGGER_CODES as $code ) {
			foreach ( (array) Automator()->get->recipes_from_trigger_code( $code ) as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$this->add( $resources, is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array() );
				}
			}
		}

		ksort( $resources, SORT_STRING );
		foreach ( $resources as &$entry ) {
			ksort( $entry['tabs'], SORT_STRING );
		}
		unset( $entry );

		return $resources;
	}

	/**
	 * One recipe part's spreadsheet, its name and its worksheet.
	 *
	 * @param array $resources Spreadsheets so far.
	 * @param array $meta      The part's saved fields.
	 *
	 * @return void
	 */
	private function add( array &$resources, array $meta ): void {

		$spreadsheet = $this->value( $meta, 'GSSPREADSHEET' );
		if ( '' === $spreadsheet || '-1' === $spreadsheet ) {
			return;
		}

		if ( ! isset( $resources[ $spreadsheet ] ) ) {
			$resources[ $spreadsheet ] = array(
				'label' => $spreadsheet,
				'tabs'  => array(),
			);
		}

		$name = $meta['GSSPREADSHEET_readable'] ?? '';
		if ( is_string( $name ) && '' !== $name ) {
			$resources[ $spreadsheet ]['label'] = $name;
		}

		$worksheet = $this->value( $meta, 'GSWORKSHEET' );
		if ( '' !== $worksheet && '-1' !== $worksheet ) {
			// The first tab is saved as its hash and read as 0, as the actions send it.
			$tab = $this->helpers->calculate_hash( $worksheet );

			$resources[ $spreadsheet ]['tabs'][ (string) $tab ] = $tab;
		}
	}

	/**
	 * A saved field's value, its custom value when it holds one.
	 *
	 * @param array  $meta The part's saved fields.
	 * @param string $code The field.
	 *
	 * @return string
	 */
	private function value( array $meta, string $code ): string {

		$value = $meta[ $code ] ?? '';
		if ( 'automator_custom_value' === $value ) {
			$value = $meta[ $code . '_custom' ] ?? '';
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Each worksheet as its id and title, in the order Google lists them.
	 *
	 * @param mixed $response The get-worksheets answer.
	 *
	 * @return array<int, array{0: int, 1: string}>
	 */
	private function worksheets( $response ): array {

		$worksheets = array();
		foreach ( (array) ( $response['data'] ?? array() ) as $worksheet ) {
			$properties   = is_array( $worksheet['properties'] ?? null ) ? $worksheet['properties'] : array();
			$worksheets[] = array( (int) ( $properties['sheetId'] ?? -1 ), (string) ( $properties['title'] ?? '' ) );
		}

		return $worksheets;
	}
}
