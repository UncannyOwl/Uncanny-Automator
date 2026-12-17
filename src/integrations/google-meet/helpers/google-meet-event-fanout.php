<?php
/**
 * Google Meet Event Fanout
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Fires one WordPress hook per Google Meet event the platform delivers, one
 * hook per kind of event, so each trigger listens only to its own.
 *
 * The platform delivers a `vendor_event` in Google Sheets' row events'
 * envelope: `data` is `{ schema_version: 1, events: [ … ] }`, one or more
 * events, each naming itself in `event_type`: `meeting.started`,
 * `meeting.ended`, `participant.joined` or `participant.left`. Every event
 * carries `occurred_at`, `conference_record`, `meeting_space`, `meeting_code`,
 * `meeting_uri`, `conference_started_at` and `conference_ended_at`; a
 * participant event adds `participant_kind`, `display_name`, `user`,
 * `user_id`, `email` (always ''), `participant`, `participant_session`,
 * `session_started_at`, `session_ended_at`, `first_joined_at` and
 * `last_left_at`. A missing field is '', and a time is RFC 3339 in UTC.
 * A delivery with another `schema_version` is skipped and logged, as Sheets'.
 *
 * Every hook passes ( $event, $event_id, $connection_id ): an array and two
 * strings, which survive the trigger queue. The event id, 64 lowercase hex
 * characters, is the same on every redelivery of an event and is opaque: the
 * platform makes it for this license's watch of the account.
 *
 * The platform watches every meeting the connected Google account owns, and
 * publishes an event to this site only for a subscription to its type written
 * before the event occurred. Google_Meet_Trigger_Intent subscribes the site to
 * the events its live Meet triggers wait for.
 *
 * An event delivered for a connection that is not the one in use now (queued
 * before the site signed in again, or to another Google account) fires
 * nothing and is logged: it is decided by the delivery's outer `connection_id`.
 *
 * On the Logs page a delivery counts its events by kind ("1 meeting
 * started", "2 participants joined") and names each meeting once by the code
 * its event carries ("Meeting abc-mnop-xyz"): a Meet event carries no name.
 *
 * @since 8.3.0
 */
final class Google_Meet_Event_Fanout extends App_Event_Fanout {

	/**
	 * @var callable( string ): void
	 */
	private $log;

	/**
	 * @var callable(): string
	 */
	private $in_use;

	/**
	 * @param callable|null $log    Receives one line for an event that cannot be dispatched.
	 * @param callable|null $in_use Returns the platform connection in use now, by id; '' for none.
	 */
	public function __construct( ?callable $log = null, ?callable $in_use = null ) {
		$this->log    = $log ?? static function ( $message ) {
			automator_log( $message, 'Google_Meet_Event_Fanout', true );
		};
		$this->in_use = $in_use ?? static function () {
			return ( new Google_Meet_App_Helpers( Google_Meet_Integration::get_config() ) )->connection_in_use_id();
		};
	}

	/**
	 * Get integration slug.
	 *
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'google_meet';
	}

	/**
	 * The integration code Google Meet's triggers carry.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'GOOGLE_MEET';
	}

	/**
	 * An event's kind: its `event_type`, when it is one of the four the triggers take.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One Meet event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return in_array( $type, array( 'meeting.started', 'meeting.ended', 'participant.joined', 'participant.left' ), true ) ? $type : '';
	}

	/**
	 * "1 meeting started", "2 participants joined".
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
			case 'meeting.started':
				/* translators: %d: How many Google Meet meetings started. */
				return sprintf( esc_html( _nx( '%d meeting started', '%d meetings started', $count, 'Google Meet', 'uncanny-automator' ) ), $count );
			case 'meeting.ended':
				/* translators: %d: How many Google Meet meetings ended. */
				return sprintf( esc_html( _nx( '%d meeting ended', '%d meetings ended', $count, 'Google Meet', 'uncanny-automator' ) ), $count );
			case 'participant.joined':
				/* translators: %d: How many participants joined a Google Meet meeting. */
				return sprintf( esc_html( _nx( '%d participant joined', '%d participants joined', $count, 'Google Meet', 'uncanny-automator' ) ), $count );
			case 'participant.left':
				/* translators: %d: How many participants left a Google Meet meeting. */
				return sprintf( esc_html( _nx( '%d participant left', '%d participants left', $count, 'Google Meet', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * The meeting, by the code its event carries: "Meeting abc-mnop-xyz".
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One Meet event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		$code = is_string( $event['meeting_code'] ?? null ) ? trim( $event['meeting_code'] ) : '';

		/* translators: %s: A Google Meet meeting's code, e.g. "abc-mnop-xyz". */
		return '' !== $code ? sprintf( esc_html_x( 'Meeting %s', 'Google Meet', 'uncanny-automator' ), $code ) : '';
	}

	/**
	 * @param array<string, mixed> $event    One Meet event.
	 * @param array<string, mixed> $envelope The delivered payload: event_id, connection_id and data.
	 *
	 * @return void
	 */
	protected function dispatch_event( array $event, array $envelope ): void {

		$event_id      = isset( $envelope['event_id'] ) && is_string( $envelope['event_id'] ) ? $envelope['event_id'] : '';
		$connection_id = isset( $envelope['connection_id'] ) && is_string( $envelope['connection_id'] ) ? $envelope['connection_id'] : '';
		$schema        = $envelope['data']['schema_version'] ?? null;

		if ( 1 !== $schema ) {
			( $this->log )( sprintf( 'Google Meet event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$in_use = (string) ( $this->in_use )();
		if ( '' === $connection_id || $connection_id !== $in_use ) {
			( $this->log )( sprintf( 'Google Meet event %s skipped: it was delivered for a connection that is not the connection in use.', $event_id ) );
			return;
		}

		$name = $event['event_type'] ?? null;

		if ( 'meeting.started' === $name ) {
			do_action( 'automator_google_meet_meeting_started', $event, $event_id, $connection_id );
			return;
		}

		if ( 'meeting.ended' === $name ) {
			do_action( 'automator_google_meet_meeting_ended', $event, $event_id, $connection_id );
			return;
		}

		if ( 'participant.joined' === $name ) {
			do_action( 'automator_google_meet_participant_joined', $event, $event_id, $connection_id );
			return;
		}

		if ( 'participant.left' === $name ) {
			do_action( 'automator_google_meet_participant_left', $event, $event_id, $connection_id );
			return;
		}

		( $this->log )( sprintf( 'Google Meet event %s skipped: event_type %s is not a Meet trigger event.', $event_id, wp_json_encode( $name ) ) );
	}
}
