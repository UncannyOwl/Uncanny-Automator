<?php
/**
 * Google Docs Event Fanout
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App_Integrations\Google_File_Event_Fanout;

/**
 * Fires one Google Docs trigger hook for each file event the platform delivers (callback slug `google_docs`), each with
 * ( $event, $event_id, $connection_id ). The platform tells only Google Docs here. "Is deleted" takes the trash
 * and a deletion that skips it.
 *
 * @since 8.3.0
 */
final class Google_Docs_Event_Fanout extends Google_File_Event_Fanout {

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'google_docs';
	}

	/**
	 * The integration code Google Docs' triggers carry.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'GOOGLE_DOCS';
	}

	/**
	 * How many documents a kind of event changed: "2 documents updated".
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
				/* translators: %d: How many Google Docs documents were updated. */
				return sprintf( esc_html( _nx( '%d document updated', '%d documents updated', $count, 'Google Docs', 'uncanny-automator' ) ), $count );
			case 'renamed':
				/* translators: %d: How many Google Docs documents were renamed. */
				return sprintf( esc_html( _nx( '%d document renamed', '%d documents renamed', $count, 'Google Docs', 'uncanny-automator' ) ), $count );
			case 'moved':
				/* translators: %d: How many Google Docs documents were moved. */
				return sprintf( esc_html( _nx( '%d document moved', '%d documents moved', $count, 'Google Docs', 'uncanny-automator' ) ), $count );
			case 'deleted':
				/* translators: %d: How many Google Docs documents were deleted. */
				return sprintf( esc_html( _nx( '%d document deleted', '%d documents deleted', $count, 'Google Docs', 'uncanny-automator' ) ), $count );
			case 'restored':
				/* translators: %d: How many Google Docs documents were restored. */
				return sprintf( esc_html( _nx( '%d document restored', '%d documents restored', $count, 'Google Docs', 'uncanny-automator' ) ), $count );
			case 'unavailable':
				/* translators: %d: How many Google Docs documents are no longer available. */
				return sprintf( esc_html( _nx( '%d document no longer available', '%d documents no longer available', $count, 'Google Docs', 'uncanny-automator' ) ), $count );
			case 'created':
				/* translators: %d: How many Google Docs documents were created in a watched folder. */
				return sprintf( esc_html( _nx( '%d document created', '%d documents created', $count, 'Google Docs', 'uncanny-automator' ) ), $count );
			case 'added':
				/* translators: %d: How many Google Docs documents were added to a watched folder. */
				return sprintf( esc_html( _nx( '%d document added', '%d documents added', $count, 'Google Docs', 'uncanny-automator' ) ), $count );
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
				do_action( 'automator_google_docs_document_updated', $event, $event_id, $connection_id );
				return;
			case 'renamed':
				do_action( 'automator_google_docs_document_renamed', $event, $event_id, $connection_id );
				return;
			case 'moved':
				do_action( 'automator_google_docs_document_moved', $event, $event_id, $connection_id );
				return;
			case 'deleted':
				do_action( 'automator_google_docs_document_deleted', $event, $event_id, $connection_id );
				return;
			case 'restored':
				do_action( 'automator_google_docs_document_restored', $event, $event_id, $connection_id );
				return;
			case 'unavailable':
				do_action( 'automator_google_docs_document_unavailable', $event, $event_id, $connection_id );
				return;
			case 'created':
				do_action( 'automator_google_docs_document_created', $event, $event_id, $connection_id );
				return;
			case 'added':
				do_action( 'automator_google_docs_document_added', $event, $event_id, $connection_id );
				return;
		}
	}
}
