<?php
/**
 * Google Calendar Watch Status
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * What a site owner is told about a watched calendar (groups C1 to C9 of the
 * platform's CalendarTargetStatus, worded by the lead on G36): the shared
 * lines of every app with platform triggers ({@see Trigger_Target_Words})
 * with the noun "calendar", the lines of the Calendar reasons, for a calendar
 * the site leaves out of its set, and for a sync the platform refused.
 *
 * Calendar reads a reason with no words by its state even when the platform
 * calls it temporary, and words every refused list the same, whatever its type.
 *
 * @since 8.3.0
 */
final class Google_Calendar_Watch_Status extends Trigger_Target_Words {

	/**
	 * The line of one calendar's status.
	 *
	 * @param Trigger_Target_Status $status The platform's status.
	 *
	 * @return string
	 */
	public function line( Trigger_Target_Status $status ) {
		$line = $this->reason( $status->reason() );
		if ( '' === $line ) {
			$line = $this->shared_reason( $status->reason() );
		}

		return '' !== $line ? $line : $this->state_line( $status );
	}

	/**
	 * The line of a calendar a live recipe names that the platform reports no
	 * status for: the last sync's refusal, or that the calendar is being set up.
	 *
	 * @param string $outcome    The last sync's outcome, '' before the first.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	public function unreported( $outcome, $error_type ) {
		$refusal = $this->sync_refusal( $outcome, $error_type );

		return '' !== $refusal ? $refusal : $this->starting();
	}

	/**
	 * The line of a calendar the set leaves out because the site already sends
	 * as many events as the platform takes.
	 *
	 * @return string
	 */
	public function over_limit() {
		return esc_html_x( "This site has reached its limit of watched calendars. Remove another calendar's trigger to watch this one.", 'Google Calendar', 'uncanny-automator' );
	}

	/**
	 * The line of a calendar the set leaves out because the platform's bounds
	 * refuse its id.
	 *
	 * @return string
	 */
	public function out_of_bounds() {
		return esc_html_x( "This calendar can't be watched: it isn't recognized. Choose the calendar again, then save the trigger.", 'Google Calendar', 'uncanny-automator' );
	}

	/**
	 * The line of a Calendar reason, '' for a reason with none.
	 *
	 * @param string $reason The platform's reason.
	 *
	 * @return string
	 */
	private function reason( $reason ) {
		switch ( $reason ) {
			case 'calendar_not_found':
				return esc_html_x( "Automator can't find this calendar. Check that it still exists, then choose it again in the trigger.", 'Google Calendar', 'uncanny-automator' );
			case 'calendar_forbidden':
				return $this->stopped( '' );
			case 'calendar_not_granted':
				return esc_html_x( "Google Calendar wasn't approved at sign-in. Sign in to Google Calendar again and allow access to your calendars.", 'Google Calendar', 'uncanny-automator' );
			case 'calendar_watch_down':
				return esc_html_x( 'Google is slow to send updates for this calendar, so changes may arrive late.', 'Google Calendar', 'uncanny-automator' );
		}

		return '';
	}

	//
	// What the shared lines need from Calendar.
	//

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Google Calendar';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'Google';
	}

	/**
	 * @param string $kind Unused: Calendar watches calendars.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return esc_html_x( 'calendar', 'Google Calendar', 'uncanny-automator' );
	}

	/**
	 * @param string $kind Unused: Calendar watches calendars.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return esc_html_x( 'calendars', 'Google Calendar', 'uncanny-automator' );
	}

	/**
	 * C7: Google slow or limited; every one passes by itself.
	 *
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array( 'calendar_unavailable', 'calendar_rate_limited' );
	}

	/**
	 * C9: the platform's to fix.
	 *
	 * @return string[]
	 */
	protected function our_reasons() {
		return array( 'calendar_bad_request' );
	}

	/**
	 * C1: the connected account can't open the calendar.
	 *
	 * @param string $kind Unused.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return esc_html_x( "The connected Google account can't open this calendar. Check that the calendar is shared with it, or connect the account that owns it.", 'Google Calendar', 'uncanny-automator' );
	}

	/**
	 * Every refused list reads the same, whatever its type.
	 *
	 * @param string $error_type Unused.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return esc_html_x( "Triggers couldn't be turned on. Check that each recipe's calendar still exists, then try again.", 'Google Calendar', 'uncanny-automator' );
	}
}
