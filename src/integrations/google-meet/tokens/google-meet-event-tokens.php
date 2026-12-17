<?php
/**
 * Google Meet event tokens
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

/**
 * Token groups shared by the Google Meet triggers: the meeting and its call,
 * which every event carries, and the participant, which a participant event
 * adds. Each token is a field of the platform's event;
 * a time is shown in the site's date and time format, as the Meet actions
 * show theirs.
 *
 * @since 8.3.0
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 */
class Google_Meet_Event_Tokens {

	/**
	 * The meeting and call tokens.
	 *
	 * @return array
	 */
	public static function define_meeting_tokens() {
		return array(
			array(
				'tokenId'   => 'MEETING_ID',
				'tokenName' => esc_html_x( 'Meeting ID', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'MEETING_CODE',
				'tokenName' => esc_html_x( 'Meeting code', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'MEETING_LINK',
				'tokenName' => esc_html_x( 'Meeting link', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'url',
			),
			array(
				'tokenId'   => 'CALL_ID',
				'tokenName' => esc_html_x( 'Call ID', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'OCCURRED_AT',
				'tokenName' => esc_html_x( 'Occurred at', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'CALL_STARTED_AT',
				'tokenName' => esc_html_x( 'Call started at', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'CALL_ENDED_AT',
				'tokenName' => esc_html_x( 'Call ended at', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
		);
	}

	/**
	 * Every token of define_meeting_tokens(), with its value from `$event`: ''
	 * when the event does not carry it.
	 *
	 * @param mixed                   $event   The event the fanout passed.
	 * @param Google_Meet_App_Helpers $helpers The integration's helpers, for the times.
	 *
	 * @return array
	 */
	public static function hydrate_meeting_tokens( $event, Google_Meet_App_Helpers $helpers ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'MEETING_ID'      => self::text( $event, 'meeting_space' ),
			'MEETING_CODE'    => self::text( $event, 'meeting_code' ),
			'MEETING_LINK'    => self::text( $event, 'meeting_uri' ),
			'CALL_ID'         => self::text( $event, 'conference_record' ),
			'OCCURRED_AT'     => $helpers->date_time_text( $event['occurred_at'] ?? null ),
			'CALL_STARTED_AT' => $helpers->date_time_text( $event['conference_started_at'] ?? null ),
			'CALL_ENDED_AT'   => $helpers->date_time_text( $event['conference_ended_at'] ?? null ),
		);
	}

	/**
	 * The participant tokens of a participant event. No email: Google gives
	 * none, so the platform's `email` field is always '' and no token reads it.
	 *
	 * @return array
	 */
	public static function define_participant_tokens() {
		return array(
			array(
				'tokenId'   => 'PARTICIPANT_NAME',
				'tokenName' => esc_html_x( 'Participant name', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'PARTICIPANT_TYPE',
				'tokenName' => esc_html_x( 'Participant type', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'GOOGLE_USER_ID',
				'tokenName' => esc_html_x( 'Google user ID', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'GOOGLE_ACCOUNT_ID',
				'tokenName' => esc_html_x( 'Google account ID', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'PARTICIPANT_ID',
				'tokenName' => esc_html_x( 'Participant ID', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'SESSION_ID',
				'tokenName' => esc_html_x( 'Session ID', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'JOINED_AT',
				'tokenName' => esc_html_x( 'Joined at', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'LEFT_AT',
				'tokenName' => esc_html_x( 'Left at', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'FIRST_JOINED',
				'tokenName' => esc_html_x( 'First joined', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'LAST_LEFT',
				'tokenName' => esc_html_x( 'Last left', 'Google Meet', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
		);
	}

	/**
	 * Every token of define_participant_tokens(), with its value from
	 * `$event`: '' when the event does not carry it. Joined at and Left at are
	 * this session's; First joined and Last left, the participant's across the
	 * call ('' while they are still in it).
	 *
	 * @param mixed                   $event   The event the fanout passed.
	 * @param Google_Meet_App_Helpers $helpers The integration's helpers, for the times.
	 *
	 * @return array
	 */
	public static function hydrate_participant_tokens( $event, Google_Meet_App_Helpers $helpers ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'PARTICIPANT_NAME'  => self::text( $event, 'display_name' ),
			'PARTICIPANT_TYPE'  => self::text( $event, 'participant_kind' ),
			'GOOGLE_USER_ID'    => self::text( $event, 'user' ),
			'GOOGLE_ACCOUNT_ID' => self::text( $event, 'user_id' ),
			'PARTICIPANT_ID'    => self::text( $event, 'participant' ),
			'SESSION_ID'        => self::text( $event, 'participant_session' ),
			'JOINED_AT'         => $helpers->date_time_text( $event['session_started_at'] ?? null ),
			'LEFT_AT'           => $helpers->date_time_text( $event['session_ended_at'] ?? null ),
			'FIRST_JOINED'      => $helpers->date_time_text( $event['first_joined_at'] ?? null ),
			'LAST_LEFT'         => $helpers->date_time_text( $event['last_left_at'] ?? null ),
		);
	}

	/**
	 * The text under `$key` of an event, '' when there is none.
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
