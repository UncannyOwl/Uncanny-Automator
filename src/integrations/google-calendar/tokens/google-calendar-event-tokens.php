<?php
/**
 * Google Calendar event tokens
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

/**
 * Token groups shared by the Google Calendar triggers: the event, which every
 * event carries; its changed parts, which "is updated" adds; and the guest's
 * reply, which "a guest replies" adds (the lead, G35). Each token is a field
 * of the platform's event. Start and End show at the event's own offset, an
 * all-day event's as dates; Created at and Updated at in the site's time zone.
 *
 * @since 8.3.0
 *
 * @package Uncanny_Automator\Integrations\Google_Calendar
 */
class Google_Calendar_Event_Tokens {

	/**
	 * The platform's part names a changed event names, in plain words.
	 */
	private const PARTS = array(
		'place'             => 'location',
		'recurrence'        => 'repetition',
		'conference'        => 'meeting link',
		'color'             => 'colour',
		'guest_permissions' => 'guest permissions',
		'event_type'        => 'event type',
	);

	/**
	 * The event tokens.
	 *
	 * @return array
	 */
	public static function define_event_tokens() {
		$tokens = array(
			'EVENT_ID'        => array( esc_html_x( 'Event ID', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'TITLE'           => array( esc_html_x( 'Title', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'DESCRIPTION'     => array( esc_html_x( 'Description', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'LOCATION'        => array( esc_html_x( 'Location', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'START'           => array( esc_html_x( 'Start', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'END'             => array( esc_html_x( 'End', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'ALL_DAY'         => array( esc_html_x( 'All day', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'TIME_ZONE'       => array( esc_html_x( 'Time zone', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'ORGANIZER_EMAIL' => array( esc_html_x( 'Organizer email', 'Google Calendar', 'uncanny-automator' ), 'email' ),
			'GUESTS'          => array( esc_html_x( 'Guests', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'MEETING_LINK'    => array( esc_html_x( 'Meeting link', 'Google Calendar', 'uncanny-automator' ), 'url' ),
			'EVENT_LINK'      => array( esc_html_x( 'Event link', 'Google Calendar', 'uncanny-automator' ), 'url' ),
			'STATUS'          => array( esc_html_x( 'Status', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'CREATED_AT'      => array( esc_html_x( 'Created at', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'UPDATED_AT'      => array( esc_html_x( 'Updated at', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			'SERIES_ID'       => array( esc_html_x( 'Recurring series ID', 'Google Calendar', 'uncanny-automator' ), 'text' ),
		);

		return self::tokens( $tokens );
	}

	/**
	 * Every token of define_event_tokens(), with its value from `$event`: ''
	 * when the event does not carry it.
	 *
	 * @param mixed                   $event   The event the fanout passed.
	 * @param Google_Calendar_Helpers $helpers The integration's helpers, for the times.
	 *
	 * @return array
	 */
	public static function hydrate_event_tokens( $event, Google_Calendar_Helpers $helpers ) {
		$event   = is_array( $event ) ? $event : array();
		$all_day = true === ( $event['all_day'] ?? false );
		$id      = self::text( $event, 'event_id' );
		$series  = self::text( $event, 'series_id' );

		return array(
			'EVENT_ID'        => $id,
			'TITLE'           => self::text( $event, 'title' ),
			'DESCRIPTION'     => self::text( $event, 'description' ),
			'LOCATION'        => self::text( $event, 'location' ),
			'START'           => $helpers->event_time_text( self::text( $event, 'start' ), $all_day ),
			'END'             => $helpers->event_time_text( self::text( $event, 'end' ), $all_day ),
			'ALL_DAY'         => $all_day ? 'yes' : 'no',
			'TIME_ZONE'       => self::text( $event, 'time_zone' ),
			'ORGANIZER_EMAIL' => self::text( $event, 'organizer_email' ),
			'GUESTS'          => implode( ', ', self::guest_emails( $event['attendees'] ?? null ) ),
			'MEETING_LINK'    => self::text( $event, 'meeting_link' ),
			'EVENT_LINK'      => self::text( $event, 'html_link' ),
			'STATUS'          => self::text( $event, 'status' ),
			'CREATED_AT'      => $helpers->date_time_text( self::text( $event, 'created_at' ) ),
			'UPDATED_AT'      => $helpers->date_time_text( self::text( $event, 'updated_at' ) ),
			// A series is its own series; an occurrence names the series it belongs to.
			'SERIES_ID'       => '' === $series && 'series' === ( $event['event_kind'] ?? '' ) ? $id : $series,
		);
	}

	/**
	 * The changed parts token of "is updated".
	 *
	 * @return array
	 */
	public static function define_changed_tokens() {
		return self::tokens(
			array(
				'CHANGED_FIELDS' => array( esc_html_x( 'Changed fields', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * The parts an update changed, in the platform's order, each in plain
	 * words and joined with ", ". A part this build has no words for reads as
	 * its name with spaces.
	 *
	 * @param mixed $event The event the fanout passed.
	 *
	 * @return array
	 */
	public static function hydrate_changed_tokens( $event ) {
		$parts = is_array( $event ) && is_array( $event['changed'] ?? null ) ? $event['changed'] : array();
		$words = array();
		foreach ( $parts as $part ) {
			if ( is_string( $part ) && '' !== $part ) {
				$words[] = self::PARTS[ $part ] ?? str_replace( '_', ' ', $part );
			}
		}

		return array( 'CHANGED_FIELDS' => implode( ', ', $words ) );
	}

	/**
	 * The changed dates tokens of "is updated" and "is cancelled": the dates of a
	 * repeating event that had changes of their own and went with a change or
	 * cancellation of the whole series (the platform's `occurrences`, empty on
	 * every other event).
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public static function define_changed_dates_tokens() {
		return self::tokens(
			array(
				'CHANGED_DATE_IDS' => array( esc_html_x( "Changed dates' event IDs", 'Google Calendar', 'uncanny-automator' ), 'text' ),
				'CHANGED_DATES'    => array( esc_html_x( 'Changed dates', 'Google Calendar', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * Each changed date's own event ID, and its original start shown as Start
	 * shows a time, in the platform's order, the IDs joined with ", " and the
	 * dates with "; " (a date format may hold commas). A date with no
	 * event ID is left out of both.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed                   $event   The event the fanout passed.
	 * @param Google_Calendar_Helpers $helpers The integration's helpers, for the times.
	 *
	 * @return array
	 */
	public static function hydrate_changed_dates_tokens( $event, Google_Calendar_Helpers $helpers ) {
		$dates   = is_array( $event ) && is_array( $event['occurrences'] ?? null ) ? $event['occurrences'] : array();
		$all_day = is_array( $event ) && true === ( $event['all_day'] ?? false );
		$ids     = array();
		$starts  = array();
		foreach ( $dates as $date ) {
			$id = is_array( $date ) ? self::text( $date, 'event_id' ) : '';
			if ( '' === $id ) {
				continue;
			}
			$ids[]    = $id;
			$starts[] = $helpers->event_time_text( self::text( $date, 'original_start' ), $all_day );
		}

		return array(
			'CHANGED_DATE_IDS' => implode( ', ', $ids ),
			// A site's date format may hold commas of its own.
			'CHANGED_DATES'    => implode( '; ', array_filter( $starts, 'strlen' ) ),
		);
	}

	/**
	 * The guest tokens of "a guest replies".
	 *
	 * @return array
	 */
	public static function define_guest_tokens() {
		return self::tokens(
			array(
				'GUEST_EMAIL'       => array( esc_html_x( 'Guest email', 'Google Calendar', 'uncanny-automator' ), 'email' ),
				'GUEST_NAME'        => array( esc_html_x( 'Guest name', 'Google Calendar', 'uncanny-automator' ), 'text' ),
				'GUEST_RESPONSE'    => array( esc_html_x( 'Response', 'Google Calendar', 'uncanny-automator' ), 'text' ),
				'GUEST_COMMENT'     => array( esc_html_x( 'Guest comment', 'Google Calendar', 'uncanny-automator' ), 'text' ),
				'ADDITIONAL_GUESTS' => array( esc_html_x( 'Additional guests', 'Google Calendar', 'uncanny-automator' ), 'int' ),
			)
		);
	}

	/**
	 * The guest's reply. The response is Google's word: accepted, declined,
	 * tentative, or needsAction for a reply taken back.
	 *
	 * @param mixed $event The event the fanout passed.
	 *
	 * @return array
	 */
	public static function hydrate_guest_tokens( $event ) {
		$event      = is_array( $event ) ? $event : array();
		$additional = $event['guest_additional_guests'] ?? 0;

		return array(
			'GUEST_EMAIL'       => self::text( $event, 'guest_email' ),
			'GUEST_NAME'        => self::text( $event, 'guest_display_name' ),
			'GUEST_RESPONSE'    => self::text( $event, 'guest_response' ),
			'GUEST_COMMENT'     => self::text( $event, 'guest_comment' ),
			'ADDITIONAL_GUESTS' => is_int( $additional ) && 0 < $additional ? $additional : 0,
		);
	}

	/**
	 * Token definitions from id => array( name, type ).
	 *
	 * @param array $tokens The tokens.
	 *
	 * @return array
	 */
	private static function tokens( array $tokens ) {
		$defined = array();
		foreach ( $tokens as $id => $token ) {
			$defined[] = array(
				'tokenId'   => $id,
				'tokenName' => $token[0],
				'tokenType' => $token[1],
			);
		}

		return $defined;
	}

	/**
	 * Each guest's address, as Google lists them.
	 *
	 * @param mixed $attendees The event's attendees.
	 *
	 * @return string[]
	 */
	private static function guest_emails( $attendees ) {
		$emails = array();
		foreach ( is_array( $attendees ) ? $attendees : array() as $guest ) {
			if ( is_array( $guest ) && is_string( $guest['email'] ?? null ) && '' !== $guest['email'] ) {
				$emails[] = $guest['email'];
			}
		}

		return $emails;
	}

	/**
	 * A string field of the event, '' when it is missing or not a string.
	 *
	 * @param array  $event The event.
	 * @param string $key   The field.
	 *
	 * @return string
	 */
	private static function text( array $event, $key ) {
		return is_string( $event[ $key ] ?? null ) ? $event[ $key ] : '';
	}
}
