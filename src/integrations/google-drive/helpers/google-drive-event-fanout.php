<?php
/**
 * Google Drive Event Fanout
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App_Integrations\Google_File_Event_Fanout;

/**
 * Fires one Google Drive trigger hook for each file event the platform delivers (callback slug `google_drive`), each
 * with ( $event, $event_id, $connection_id ). "Is deleted" takes the trash and a deletion that skips it.
 *
 * @since 8.3.0
 */
final class Google_Drive_Event_Fanout extends Google_File_Event_Fanout {

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'google_drive';
	}

	/**
	 * The integration code Google Drive's triggers carry.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'GOOGLE_DRIVE';
	}

	/**
	 * How many files a kind of event changed: "2 files updated".
	 *
	 * @since 8.3.0
	 *
	 * @param string $kind  A key of Google_File_Trigger_Targets::KIND_EVENTS.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		switch ( $kind ) {
			case 'updated':
				/* translators: %d: How many Google Drive files were updated. */
				return sprintf( esc_html( _nx( '%d file updated', '%d files updated', $count, 'Google Drive', 'uncanny-automator' ) ), $count );
			case 'renamed':
				/* translators: %d: How many Google Drive files were renamed. */
				return sprintf( esc_html( _nx( '%d file renamed', '%d files renamed', $count, 'Google Drive', 'uncanny-automator' ) ), $count );
			case 'moved':
				/* translators: %d: How many Google Drive files were moved. */
				return sprintf( esc_html( _nx( '%d file moved', '%d files moved', $count, 'Google Drive', 'uncanny-automator' ) ), $count );
			case 'deleted':
				/* translators: %d: How many Google Drive files were deleted. */
				return sprintf( esc_html( _nx( '%d file deleted', '%d files deleted', $count, 'Google Drive', 'uncanny-automator' ) ), $count );
			case 'restored':
				/* translators: %d: How many Google Drive files were restored. */
				return sprintf( esc_html( _nx( '%d file restored', '%d files restored', $count, 'Google Drive', 'uncanny-automator' ) ), $count );
			case 'unavailable':
				/* translators: %d: How many Google Drive files are no longer available. */
				return sprintf( esc_html( _nx( '%d file no longer available', '%d files no longer available', $count, 'Google Drive', 'uncanny-automator' ) ), $count );
			case 'created':
				/* translators: %d: How many Google Drive files were created in a watched folder. */
				return sprintf( esc_html( _nx( '%d file created', '%d files created', $count, 'Google Drive', 'uncanny-automator' ) ), $count );
			case 'added':
				/* translators: %d: How many Google Drive files were added to a watched folder. */
				return sprintf( esc_html( _nx( '%d file added', '%d files added', $count, 'Google Drive', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * @param string $kind          What the event is about.
	 * @param array  $event         The event.
	 * @param string $event_id      The platform's event id.
	 * @param string $connection_id The connection it was delivered for.
	 *
	 * @return void
	 */
	protected function fire( $kind, array $event, $event_id, $connection_id ) {
		switch ( $kind ) {
			case 'updated':
				do_action( 'automator_google_drive_file_updated', $event, $event_id, $connection_id );
				return;
			case 'renamed':
				do_action( 'automator_google_drive_file_renamed', $event, $event_id, $connection_id );
				return;
			case 'moved':
				do_action( 'automator_google_drive_file_moved', $event, $event_id, $connection_id );
				return;
			case 'deleted':
				do_action( 'automator_google_drive_file_deleted', $event, $event_id, $connection_id );
				return;
			case 'restored':
				do_action( 'automator_google_drive_file_restored', $event, $event_id, $connection_id );
				return;
			case 'unavailable':
				do_action( 'automator_google_drive_file_unavailable', $event, $event_id, $connection_id );
				return;
			case 'created':
				do_action( 'automator_google_drive_file_created', $event, $event_id, $connection_id );
				return;
			case 'added':
				do_action( 'automator_google_drive_file_added', $event, $event_id, $connection_id );
				return;
		}
	}
}
