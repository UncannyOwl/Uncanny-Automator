<?php
/**
 * Google Calendar Event Fanout
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Fires one WordPress hook per Google Calendar event the platform delivers,
 * one hook per kind of change, so each trigger listens only to its own.
 *
 * The platform delivers a `vendor_event` in Google Sheets' and Google Meet's
 * envelope: `data` is `{ schema_version: 1, events: [ <one event> ] }`, the
 * event named in `event_type`: `event.created`, `event.updated`,
 * `event.cancelled` or `guest.replied`. Every event carries `calendar_id` (as
 * the target saved it, so `primary` for the account's own), `event_id`,
 * `event_kind`, `series_id`, `original_start`, `status`, `title`,
 * `description`, `location`, `start`, `end`, `all_day`, `time_zone`,
 * `organizer_email`, `attendees`, `recurrence`, `meeting_link`, `html_link`,
 * `created_at`, `updated_at`, `changed` and `observed_at`; `guest.replied`
 * adds `guest_email`, `guest_display_name`, `guest_response`,
 * `guest_comment` and `guest_additional_guests`. A field Google leaves out is
 * '', an empty list or false. Another `schema_version` is skipped and logged.
 *
 * Every hook passes ( $event, $event_id, $connection_id ): an array and two
 * strings, which survive the trigger queue.
 *
 * On the Logs page a delivery counts its events by kind ("1 event created",
 * "1 guest replied") and names each event by its title and its calendar
 * ("Standup (Team)"): "Primary calendar" for the account's own, else the
 * name a live trigger saved for the calendar, else its id.
 *
 * @since 8.3.0
 */
final class Google_Calendar_Event_Fanout extends App_Event_Fanout {

	/**
	 * @var callable( string ): void
	 */
	private $log;

	/**
	 * The connected account's address and the names the live triggers saved for their calendars, read once.
	 *
	 * @var array{helpers: Google_Calendar_Helpers, own: string, names: array<string, string>}|null
	 */
	private $calendars = null;

	/**
	 * @param callable|null $log Receives one line for an event that cannot be dispatched.
	 */
	public function __construct( ?callable $log = null ) {
		$this->log = $log ?? static function ( $message ) {
			automator_log( $message, 'Google_Calendar_Event_Fanout', true );
		};
	}

	/**
	 * Get integration slug.
	 *
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'google_calendar';
	}

	/**
	 * The integration code Google Calendar's triggers carry.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'GOOGLE_CALENDAR';
	}

	/**
	 * An event's kind: its `event_type`, when it is one of the four the triggers take.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One Calendar event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return in_array( $type, array( 'event.created', 'event.updated', 'event.cancelled', 'guest.replied' ), true ) ? $type : '';
	}

	/**
	 * "1 event created", "2 guests replied".
	 *
	 * @since 8.3.0
	 *
	 * @param string $kind  An event type summary_kind() gave.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		switch ( $kind ) {
			case 'event.created':
				/* translators: %d: How many Google Calendar events were created. */
				return sprintf( esc_html( _nx( '%d event created', '%d events created', $count, 'Google Calendar', 'uncanny-automator' ) ), $count );
			case 'event.updated':
				/* translators: %d: How many Google Calendar events were updated. */
				return sprintf( esc_html( _nx( '%d event updated', '%d events updated', $count, 'Google Calendar', 'uncanny-automator' ) ), $count );
			case 'event.cancelled':
				/* translators: %d: How many Google Calendar events were cancelled. */
				return sprintf( esc_html( _nx( '%d event cancelled', '%d events cancelled', $count, 'Google Calendar', 'uncanny-automator' ) ), $count );
			case 'guest.replied':
				/* translators: %d: How many guests replied to a Google Calendar event. */
				return sprintf( esc_html( _nx( '%d guest replied', '%d guests replied', $count, 'Google Calendar', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * The event's title and its calendar: "Standup (Team)". An event with no
	 * title (a cancelled one) is named by its calendar.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One Calendar event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		$title    = is_string( $event['title'] ?? null ) ? trim( $event['title'] ) : '';
		$calendar = is_string( $event['calendar_id'] ?? null ) ? $this->calendar_name( trim( $event['calendar_id'] ) ) : '';

		if ( '' === $title || '' === $calendar ) {
			return '' !== $title ? $title : $calendar;
		}

		/* translators: 1: A Google Calendar event's title. 2: Its calendar's name. */
		return sprintf( esc_html_x( '%1$s (%2$s)', 'Google Calendar', 'uncanny-automator' ), $title, $calendar );
	}

	/**
	 * What the site owner calls a calendar: "Primary calendar" for the
	 * account's own, else the name a live trigger saved, else its id.
	 *
	 * @param string $calendar_id The calendar's id, as the event names it.
	 *
	 * @return string
	 */
	private function calendar_name( $calendar_id ) {
		if ( '' === $calendar_id ) {
			return '';
		}

		$calendars   = $this->calendars();
		$calendar_id = $calendars['helpers']->platform_calendar_id( $calendar_id, $calendars['own'] );

		if ( 'primary' === $calendar_id ) {
			return esc_html_x( 'Primary calendar', 'Google Calendar', 'uncanny-automator' );
		}

		return $calendars['names'][ $calendar_id ] ?? $calendar_id;
	}

	/**
	 * The connected account's address, and the names the live triggers saved
	 * for their calendars, by the calendar's id as the platform knows it.
	 *
	 * @return array{helpers: Google_Calendar_Helpers, own: string, names: array<string, string>}
	 */
	private function calendars() {
		if ( null !== $this->calendars ) {
			return $this->calendars;
		}

		$helpers         = new Google_Calendar_Helpers( Google_Calendar_Integration::get_config() );
		$own             = $helpers->own_calendar_address();
		$this->calendars = array(
			'helpers' => $helpers,
			'own'     => $own,
			'names'   => ( new Google_Calendar_Trigger_Targets(
				null,
				static function () use ( $own ) {
					return $own;
				}
			) )->collect_names(),
		);

		return $this->calendars;
	}

	/**
	 * @param array<string, mixed> $event    One Calendar event.
	 * @param array<string, mixed> $envelope The delivered payload: event_id, connection_id and data.
	 *
	 * @return void
	 */
	protected function dispatch_event( array $event, array $envelope ): void {

		$event_id      = isset( $envelope['event_id'] ) && is_string( $envelope['event_id'] ) ? $envelope['event_id'] : '';
		$connection_id = isset( $envelope['connection_id'] ) && is_string( $envelope['connection_id'] ) ? $envelope['connection_id'] : '';
		$schema        = $envelope['data']['schema_version'] ?? null;

		if ( 1 !== $schema ) {
			( $this->log )( sprintf( 'Google Calendar event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$type = $event['event_type'] ?? null;

		if ( 'event.created' === $type ) {
			do_action( 'automator_google_calendar_event_created', $event, $event_id, $connection_id );
			return;
		}

		if ( 'event.updated' === $type ) {
			do_action( 'automator_google_calendar_event_updated', $event, $event_id, $connection_id );
			return;
		}

		if ( 'event.cancelled' === $type ) {
			do_action( 'automator_google_calendar_event_cancelled', $event, $event_id, $connection_id );
			return;
		}

		if ( 'guest.replied' === $type ) {
			do_action( 'automator_google_calendar_guest_replied', $event, $event_id, $connection_id );
			return;
		}

		( $this->log )( sprintf( 'Google Calendar event %s skipped: event_type %s is not a Calendar trigger event.', $event_id, wp_json_encode( $type ) ) );
	}
}
