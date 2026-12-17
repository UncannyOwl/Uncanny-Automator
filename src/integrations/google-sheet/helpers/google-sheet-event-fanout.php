<?php
/**
 * Google Sheets Event Fanout
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Fires one WordPress hook per Google Sheets row event the platform delivers,
 * one hook per kind of change, so each trigger listens only to its own.
 *
 * The platform delivers a `vendor_event` whose `data` is
 * `{ schema_version: 2, events: [ <one row event> ] }`. A row event is:
 *
 *     [
 *         'event_type'      => 'row.added' | 'row.updated',
 *         'spreadsheet_id'  => '…',
 *         'tab_id'          => 0,                // Google's numeric sheet id
 *         'header_row'      => 1,
 *         'keys'            => [ [ 'header' => 'Email', 'type' => 'string', 'value' => 'a@example.com' ], … ],
 *                                                // one to three, in the target's sorted order, always a list
 *         'values'          => [ [ 'header' => 'Status', 'type' => 'string', 'value' => 'Paid' ], … ],
 *         'changed_columns' => [ 'Status' ],     // every watched header for an added row; never a key column
 *         'observed_at'     => '2026-11-18T05:04:11Z',
 *         'row_number'      => 1234,             // the row's position at that read, not its identity
 *     ]
 *
 * Every hook passes ( $row, $event_id, $connection_id ): an array and two
 * strings, which survive the trigger queue.
 *
 * On the Logs page a delivery counts its rows by kind ("1 row added") and
 * names each row's spreadsheet, tab and number ("Budget › Sheet1, row 18"):
 * the spreadsheet by its name on the settings page's linked list, else the
 * one a live row trigger saved, else its id; the tab by the name a live row
 * trigger on that spreadsheet and tab saved, else not at all.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Event_Fanout extends App_Event_Fanout {

	/**
	 * @var callable( string ): void
	 */
	private $log;

	/**
	 * The names the site keeps for spreadsheets and tabs, read once.
	 *
	 * @var array{spreadsheets: array<string, string>, tabs: array<string, array<int, string>>}|null
	 */
	private $names = null;

	/**
	 * @param callable|null $log Receives one line for an event that cannot be dispatched.
	 */
	public function __construct( ?callable $log = null ) {
		$this->log = $log ?? static function ( $message ) {
			automator_log( $message, 'Google_Sheet_Event_Fanout', true );
		};
	}

	/**
	 * Get integration slug.
	 *
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'google_sheets';
	}

	/**
	 * The integration code Google Sheets' triggers carry.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'GOOGLESHEET';
	}

	/**
	 * A row event's kind: `row.added` or `row.updated`.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One row event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return 'row.added' === $type || 'row.updated' === $type ? $type : '';
	}

	/**
	 * "2 rows added", "1 row updated".
	 *
	 * @since 8.3.0
	 *
	 * @param string $kind  `row.added` or `row.updated`.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		if ( 'row.added' === $kind ) {
			/* translators: %d: How many rows were added to a spreadsheet. */
			return sprintf( esc_html( _nx( '%d row added', '%d rows added', $count, 'Google Sheets', 'uncanny-automator' ) ), $count );
		}

		if ( 'row.updated' === $kind ) {
			/* translators: %d: How many rows of a spreadsheet were updated. */
			return sprintf( esc_html( _nx( '%d row updated', '%d rows updated', $count, 'Google Sheets', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * The row's spreadsheet, tab and number: "Budget › Sheet1, row 18".
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One row event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		$spreadsheet = isset( $event['spreadsheet_id'] ) && is_string( $event['spreadsheet_id'] ) ? trim( $event['spreadsheet_id'] ) : '';

		if ( '' === $spreadsheet ) {
			return '';
		}

		$names = $this->names();
		$tab   = $event['tab_id'] ?? null;
		$row   = $event['row_number'] ?? null;
		/* translators: %s: A Google Sheets spreadsheet's ID. */
		$where = $names['spreadsheets'][ $spreadsheet ] ?? sprintf( esc_html_x( 'Spreadsheet %s', 'Google Sheets', 'uncanny-automator' ), $spreadsheet );

		if ( is_int( $tab ) && isset( $names['tabs'][ $spreadsheet ][ $tab ] ) ) {
			$where .= ' › ' . $names['tabs'][ $spreadsheet ][ $tab ];
		}

		if ( ! is_int( $row ) || 1 > $row ) {
			return $where;
		}

		/* translators: 1: A spreadsheet, and its tab when the site knows it, e.g. "Budget › Sheet1". 2: The row's number. */
		return sprintf( esc_html_x( '%1$s, row %2$d', 'Google Sheets', 'uncanny-automator' ), $where, $row );
	}

	/**
	 * The names the site keeps: each linked spreadsheet's, over the ones the
	 * live row triggers saved, and the tabs' those triggers saved.
	 *
	 * @return array{spreadsheets: array<string, string>, tabs: array<string, array<int, string>>}
	 */
	private function names() {
		if ( null !== $this->names ) {
			return $this->names;
		}

		$helpers     = new Google_Sheet_Helpers( Google_Sheet_Integration::get_config() );
		$this->names = ( new Google_Sheet_Trigger_Targets( $helpers ) )->collect_names();

		foreach ( $helpers->get_spreadsheets() as $linked ) {
			if ( is_array( $linked ) && is_string( $linked['id'] ?? null ) && is_string( $linked['name'] ?? null ) && '' !== $linked['name'] ) {
				$this->names['spreadsheets'][ $linked['id'] ] = $linked['name'];
			}
		}

		return $this->names;
	}

	/**
	 * @param array<string, mixed> $event    One row event.
	 * @param array<string, mixed> $envelope The delivered payload: event_id, connection_id and data.
	 *
	 * @return void
	 */
	protected function dispatch_event( array $event, array $envelope ): void {

		$event_id      = isset( $envelope['event_id'] ) && is_string( $envelope['event_id'] ) ? $envelope['event_id'] : '';
		$connection_id = isset( $envelope['connection_id'] ) && is_string( $envelope['connection_id'] ) ? $envelope['connection_id'] : '';
		$schema        = $envelope['data']['schema_version'] ?? null;

		if ( 2 !== $schema ) {
			( $this->log )( sprintf( 'Google Sheets event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$event_type = $event['event_type'] ?? null;

		if ( 'row.added' === $event_type ) {
			do_action( 'automator_google_sheets_row_added', $event, $event_id, $connection_id );
			return;
		}

		if ( 'row.updated' === $event_type ) {
			do_action( 'automator_google_sheets_row_updated', $event, $event_id, $connection_id );
			return;
		}

		( $this->log )( sprintf( 'Google Sheets event %s skipped: event_type %s is not a row trigger.', $event_id, wp_json_encode( $event_type ) ) );
	}
}
