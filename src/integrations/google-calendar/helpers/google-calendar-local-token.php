<?php
/**
 * Google Calendar Local Token
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App_Integrations\App_Live_Actions;
use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;
use RuntimeException;

/**
 * The `/v2` Calendar grant (the option `automator_google_calendar_credentials`),
 * as the shared gate that deletes it once `/v3` is proven sees it
 * ({@see \Uncanny_Automator\App_Integrations\App_Local_Token_Retirement}).
 *
 * The one resource is the account's calendar list, the "Linked calendars" the
 * settings page shows and every Calendar field offers: while a live recipe
 * uses a Calendar action or trigger, the gate reads it on both paths
 * (`list_calendars`, `list-calendars`: free, and the same operation on the
 * platform) and compares each calendar's id and name, in Google's order. A
 * different account behind the take-over answers a different list. Events are
 * not compared: `/v3` reads every page of the calendar named, where `/v2` read
 * later pages of `primary`. Nothing is written. On core's
 * App_V3_Route_Local_Token.
 *
 * @property Google_Calendar_Helpers $helpers
 *
 * @since 8.3.0
 */
final class Google_Calendar_Local_Token extends App_V3_Route_Local_Token {

	/** The actions. */
	private const ACTION_CODES = array( 'GCALENDAR_ADDEVENT_CODE', 'GCALENDAR_ADDATTENDEE_CODE', 'GCALENDAR_REMOVEATTENDEE_CODE' );

	/** The triggers. */
	private const TRIGGER_CODES = array( 'GOOGLE_CALENDAR_EVENT_CREATED', 'GOOGLE_CALENDAR_EVENT_UPDATED', 'GOOGLE_CALENDAR_EVENT_CANCELLED', 'GOOGLE_CALENDAR_GUEST_REPLIED' );

	/** The one resource: the account's calendar list. */
	private const CALENDARS = 'calendars';

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * @return array<string, string> The calendar list, named as the settings page names it, while a live recipe uses Calendar.
	 */
	public function live_resources(): array {

		if ( array() === App_Live_Actions::of( self::ACTION_CODES ) && ! $this->a_live_trigger() ) {
			return array();
		}

		return array( self::CALENDARS => esc_html_x( 'Linked calendars', 'Google Calendar', 'uncanny-automator' ) );
	}

	/**
	 * @param string $resource_id The calendar list.
	 * @param bool   $v3          Whether the read goes to `/v3/google-calendar`.
	 *
	 * @return array{calendars: array<int, array{0: string, 1: string}>}
	 * @throws RuntimeException When there is no caller to read with, or the resource is not the calendar list.
	 * @throws \Exception       When the path cannot read the list.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		$caller = $this->caller();

		if ( self::CALENDARS !== $resource_id ) {
			throw new RuntimeException( 'Google Calendar reads only its calendar list.' );
		}

		return $caller->on_route(
			$v3,
			function ( Google_Calendar_Api_Caller $api ): array {
				return array( self::CALENDARS => $this->calendars( $api->api_request( 'list_calendars' ) ) );
			}
		);
	}

	/**
	 * Whether a live recipe holds a Calendar trigger.
	 *
	 * @return bool
	 */
	private function a_live_trigger(): bool {

		foreach ( self::TRIGGER_CODES as $code ) {
			if ( array() !== (array) Automator()->get->recipes_from_trigger_code( $code ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Each calendar as its id and name, in the order Google lists them.
	 *
	 * @param mixed $response The list-calendars answer.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function calendars( $response ): array {

		$calendars = array();
		foreach ( (array) ( $response['data'] ?? array() ) as $calendar ) {
			$calendar    = is_array( $calendar ) ? $calendar : array();
			$calendars[] = array( (string) ( $calendar['id'] ?? '' ), (string) ( $calendar['summary'] ?? '' ) );
		}

		return $calendars;
	}
}
