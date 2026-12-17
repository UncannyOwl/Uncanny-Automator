<?php
/**
 * Google Slides Event Fanout
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App_Integrations\Google_File_Event_Fanout;

/**
 * Fires one Google Slides trigger hook for each file event the platform delivers (callback slug `google_slides`), each with
 * ( $event, $event_id, $connection_id ). The platform tells only Slides presentations here. "Is deleted" takes the trash
 * and a deletion that skips it.
 *
 * @since 8.3.0
 */
final class Google_Slides_Event_Fanout extends Google_File_Event_Fanout {

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'google_slides';
	}

	/**
	 * The integration code Google Slides' triggers carry.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'GOOGLE_SLIDES';
	}

	/**
	 * How many presentations a kind of event changed: "2 presentations updated".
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
				/* translators: %d: How many Google Slides presentations were updated. */
				return sprintf( esc_html( _nx( '%d presentation updated', '%d presentations updated', $count, 'Google Slides', 'uncanny-automator' ) ), $count );
			case 'renamed':
				/* translators: %d: How many Google Slides presentations were renamed. */
				return sprintf( esc_html( _nx( '%d presentation renamed', '%d presentations renamed', $count, 'Google Slides', 'uncanny-automator' ) ), $count );
			case 'moved':
				/* translators: %d: How many Google Slides presentations were moved. */
				return sprintf( esc_html( _nx( '%d presentation moved', '%d presentations moved', $count, 'Google Slides', 'uncanny-automator' ) ), $count );
			case 'deleted':
				/* translators: %d: How many Google Slides presentations were deleted. */
				return sprintf( esc_html( _nx( '%d presentation deleted', '%d presentations deleted', $count, 'Google Slides', 'uncanny-automator' ) ), $count );
			case 'restored':
				/* translators: %d: How many Google Slides presentations were restored. */
				return sprintf( esc_html( _nx( '%d presentation restored', '%d presentations restored', $count, 'Google Slides', 'uncanny-automator' ) ), $count );
			case 'unavailable':
				/* translators: %d: How many Google Slides presentations are no longer available. */
				return sprintf( esc_html( _nx( '%d presentation no longer available', '%d presentations no longer available', $count, 'Google Slides', 'uncanny-automator' ) ), $count );
			case 'created':
				/* translators: %d: How many Google Slides presentations were created in a watched folder. */
				return sprintf( esc_html( _nx( '%d presentation created', '%d presentations created', $count, 'Google Slides', 'uncanny-automator' ) ), $count );
			case 'added':
				/* translators: %d: How many Google Slides presentations were added to a watched folder. */
				return sprintf( esc_html( _nx( '%d presentation added', '%d presentations added', $count, 'Google Slides', 'uncanny-automator' ) ), $count );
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
				do_action( 'automator_google_slides_presentation_updated', $event, $event_id, $connection_id );
				return;
			case 'renamed':
				do_action( 'automator_google_slides_presentation_renamed', $event, $event_id, $connection_id );
				return;
			case 'moved':
				do_action( 'automator_google_slides_presentation_moved', $event, $event_id, $connection_id );
				return;
			case 'deleted':
				do_action( 'automator_google_slides_presentation_deleted', $event, $event_id, $connection_id );
				return;
			case 'restored':
				do_action( 'automator_google_slides_presentation_restored', $event, $event_id, $connection_id );
				return;
			case 'unavailable':
				do_action( 'automator_google_slides_presentation_unavailable', $event, $event_id, $connection_id );
				return;
			case 'created':
				do_action( 'automator_google_slides_presentation_created', $event, $event_id, $connection_id );
				return;
			case 'added':
				do_action( 'automator_google_slides_presentation_added', $event, $event_id, $connection_id );
				return;
		}
	}
}
