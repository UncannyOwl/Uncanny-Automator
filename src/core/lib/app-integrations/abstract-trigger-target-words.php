<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure_Message;
use Uncanny_Automator\App\Infrastructure\Connections\Trigger_Intent_Sync_Result;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;

/**
 * Class Trigger_Target_Words
 *
 * What a site owner is told about a watched target of an app's platform triggers: the one table of the lines keyed on
 * the platform's reason codes that every app shares, and the sentences of a sync the platform refused. A shared line
 * reads the same in every app, with the app's noun ("sheet", "form", "calendar", "file", "folder"); an app adds only
 * the lines of its own reasons, and words a shared line itself only where its approved wording differs.
 *
 * The shared reasons:
 *
 * | Reason | Line |
 * |---|---|
 * | `not_enrolled`, state `starting` | starting(): being set up |
 * | `capacity_waitlist` | busy(): watched shortly |
 * | `quota_wait`, `run_failed`, the app's slow_reasons() | slow(): the vendor is slow, tried again |
 * | `license_limit` | limit_line(): the site has reached its limit |
 * | `license_lapsed` | lapsed(): paused until the license is renewed |
 * | `credits_exhausted` | credits_used_up(): a free license has used its credits |
 * | `triggers_off`, `pass_died`, `quota_unavailable`, the app's our_reasons() | ours(): paused on our side |
 * | state `watching` | no line: the Watching chip says it |
 * | state `waiting` | slow() |
 * | a stop the platform fixes | ours() |
 * | any other stop | stopped(): the app's own |
 *
 * While the app's default connection is revoked, every watched target reads revoked(), whatever the platform last said.
 *
 * A code this release has no words for reads by its state and by who fixes it, so a newer platform's code never
 * leaves a stopped target unexplained.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class Trigger_Target_Words {

	/**
	 * Codes whose state another try may clear, in every app.
	 */
	private const SLOW = array( 'quota_wait', 'run_failed' );

	/**
	 * Codes that are the platform's to fix, in every app.
	 */
	private const OURS = array( 'triggers_off', 'pass_died', 'quota_unavailable' );

	//
	// What each app names.
	//

	/**
	 * @return string The app's name, e.g. "Google Sheets".
	 */
	abstract protected function app_name();

	/**
	 * @return string The vendor whose answers the platform waits on, e.g. "Google".
	 */
	abstract protected function vendor();

	/**
	 * What is watched, translated, singular.
	 *
	 * @param string $kind The target's kind, for an app that watches more than one ('file' or 'folder'); '' otherwise.
	 *
	 * @return string e.g. "sheet".
	 */
	abstract protected function noun( $kind );

	/**
	 * What is watched, translated, plural.
	 *
	 * @param string $kind The target's kind; '' when the app watches one.
	 *
	 * @return string e.g. "sheets".
	 */
	abstract protected function nouns( $kind );

	/**
	 * @return string[] The app's own codes for the vendor being slow or limiting, which another try may clear.
	 */
	abstract protected function slow_reasons();

	/**
	 * A stop the customer fixes, or none: the app's own words.
	 *
	 * @param string $kind The target's kind.
	 *
	 * @return string
	 */
	abstract protected function stopped( $kind );

	/**
	 * The platform refused the app's list, as a conflict (`TARGET_CONFLICT`) or otherwise.
	 *
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	abstract protected function refused_sync( $error_type );

	/**
	 * @return string[] The app's own codes that are the platform's to fix.
	 */
	protected function our_reasons() {
		return array();
	}

	//
	// The shared lines; an app words one itself only where its approved wording differs.
	//

	/**
	 * Being set up: the first read of a target.
	 *
	 * @return string
	 */
	protected function starting() {
		return esc_html_x( "Changes made before watching starts don't run this recipe.", 'App triggers', 'uncanny-automator' );
	}

	/**
	 * Waiting for a place to be watched.
	 *
	 * @return string
	 */
	protected function busy() {
		return esc_html_x( 'Not watched yet. Watching starts shortly.', 'App triggers', 'uncanny-automator' );
	}

	/**
	 * The vendor slow, a quota wait or a failed run: tried again.
	 *
	 * @return string
	 */
	protected function slow() {
		/* translators: %s: the vendor, e.g. "Google" */
		return sprintf( esc_html_x( '%s is slow to answer. Automator will try again shortly.', 'App triggers', 'uncanny-automator' ), esc_html( $this->vendor() ) );
	}

	/**
	 * The site has reached the most targets it may watch.
	 *
	 * @param string $kind The target's kind.
	 *
	 * @return string
	 */
	protected function limit_line( $kind ) {
		return sprintf(
			/* translators: 1: what is watched, plural, e.g. "forms", 2: singular, e.g. "form" */
			esc_html_x( "This site has reached its limit of watched %1\$s. Remove another %2\$s's trigger to watch this one.", 'App triggers', 'uncanny-automator' ),
			esc_html( $this->nouns( $kind ) ),
			esc_html( $this->noun( $kind ) )
		);
	}

	/**
	 * Paused by a lapsed license.
	 *
	 * @param string $kind The target's kind.
	 *
	 * @return string
	 */
	protected function lapsed( $kind ) {
		/* translators: %s: what is watched, e.g. "sheet" */
		return sprintf( esc_html_x( "Your license isn't active, so this %s's trigger is paused. Renew it to start watching again.", 'App triggers', 'uncanny-automator' ), esc_html( $this->noun( $kind ) ) );
	}

	/**
	 * Paused because a free license has used its credits.
	 *
	 * @return string
	 */
	protected function credits_used_up() {
		return esc_html_x( 'Your free credits are used up, so your triggers are paused. Upgrade to turn them back on.', 'App triggers', 'uncanny-automator' );
	}

	/**
	 * Paused on the platform's side.
	 *
	 * @return string
	 */
	protected function ours() {
		return esc_html_x( 'Paused by Automator. Nothing is needed from you.', 'App triggers', 'uncanny-automator' );
	}

	/**
	 * The app's connection was revoked (its access was removed at the vendor): nothing is watched until the app is
	 * connected again.
	 *
	 * @since 8.3.0
	 *
	 * @param string $kind The target's kind.
	 *
	 * @return string
	 */
	public function revoked( $kind = '' ) {
		return sprintf(
			/* translators: 1: what is watched, e.g. "calendar", 2: the app, e.g. "Google Calendar" */
			esc_html_x( "Automator isn't watching this %1\$s until %2\$s is reconnected.", 'App triggers', 'uncanny-automator' ),
			esc_html( $this->noun( $kind ) ),
			esc_html( $this->app_name() )
		);
	}

	/**
	 * The same, said once for a group of targets that are all unwatched while the app's connection is revoked.
	 *
	 * @since 8.3.0
	 *
	 * @param string $kind The targets' kind.
	 *
	 * @return string
	 */
	public function revoked_all( $kind = '' ) {
		return sprintf(
			/* translators: 1: what is watched, plural, e.g. "calendars", 2: the app, e.g. "Google Calendar" */
			esc_html_x( "Automator isn't watching these %1\$s until %2\$s is reconnected.", 'App triggers', 'uncanny-automator' ),
			esc_html( $this->nouns( $kind ) ),
			esc_html( $this->app_name() )
		);
	}

	//
	// The table.
	//

	/**
	 * The line of a shared reason, '' for a code the table does not hold.
	 *
	 * @param string $reason The platform's code.
	 * @param string $kind   The target's kind.
	 *
	 * @return string
	 */
	protected function shared_reason( $reason, $kind = '' ) {
		switch ( $reason ) {
			case 'not_enrolled':
				return $this->starting();
			case 'capacity_waitlist':
				return $this->busy();
			case 'license_limit':
				return $this->limit_line( $kind );
			case 'license_lapsed':
				return $this->lapsed( $kind );
			case 'credits_exhausted':
				return $this->credits_used_up();
		}

		if ( in_array( $reason, array_merge( self::SLOW, $this->slow_reasons() ), true ) ) {
			return $this->slow();
		}

		if ( in_array( $reason, array_merge( self::OURS, $this->our_reasons() ), true ) ) {
			return $this->ours();
		}

		return '';
	}

	/**
	 * The line of a status whose code has no words of its own: starting and waiting by their state, and no line for
	 * watching (the Watching chip says it); a stop by who is to fix it.
	 *
	 * @param Trigger_Target_Status $status The platform's status.
	 * @param string                $kind   The target's kind.
	 *
	 * @return string
	 */
	protected function state_line( Trigger_Target_Status $status, $kind = '' ) {
		switch ( $status->state() ) {
			case Trigger_Target_Status::STATE_WATCHING:
				return '';
			case Trigger_Target_Status::STATE_STARTING:
				return $this->starting();
			case Trigger_Target_Status::STATE_WAITING:
				return $this->slow();
		}

		return Trigger_Target_Status::FIX_PLATFORM === $status->fix() ? $this->ours() : $this->stopped( $kind );
	}

	//
	// A sync the platform refused.
	//

	/**
	 * The sentence of a sync the platform refused, '' for an outcome that is not a refusal: what keeps Enable triggers
	 * off, and what a target the platform reports no status for says after such a sync. A local site's refusal reads
	 * as the sentence its triggers switch already shows ({@see Platform_Failure_Message::local_site()}).
	 *
	 * @param string $outcome    One of Trigger_Intent_Sync_Result's OUTCOME_* constants.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	public function sync_refusal( $outcome, $error_type ) {
		switch ( $outcome ) {
			case Trigger_Intent_Sync_Result::OUTCOME_UNAVAILABLE:
				return $this->unavailable();
			case Trigger_Intent_Sync_Result::OUTCOME_REFUSED:
				return $this->refused_sync( $error_type );
			case Trigger_Intent_Sync_Result::OUTCOME_LOCAL_SITE:
				return Platform_Failure_Message::local_site()->text();
			case Trigger_Intent_Sync_Result::OUTCOME_UNBOUND:
			case Trigger_Intent_Sync_Result::OUTCOME_INVALID:
				return $this->not_turned_on();
		}

		return '';
	}

	/**
	 * Why Enable triggers can't be turned on while the platform takes none of the app's triggers.
	 *
	 * @return string
	 */
	public function unavailable() {
		return sprintf(
			/* translators: %s: the app, e.g. "Google Sheets" */
			esc_html_x( "%s triggers aren't available right now. Please try again shortly.", 'App triggers', 'uncanny-automator' ),
			esc_html( $this->app_name() )
		);
	}

	/**
	 * The triggers could not be turned on, for a reason that may pass.
	 *
	 * @return string
	 */
	protected function not_turned_on() {
		return sprintf(
			/* translators: %s: the app, e.g. "Google Sheets" */
			esc_html_x( "%s triggers couldn't be turned on. Please try again shortly.", 'App triggers', 'uncanny-automator' ),
			esc_html( $this->app_name() )
		);
	}

	/**
	 * A name as the page can show it, unescaped: each control character as its Unicode control picture (a tab as ␉, a
	 * line break as ␊), and each sequence that is not UTF-8 as �, since esc_html() drops the whole text for one.
	 *
	 * @param string $text A target's name, or a column header.
	 *
	 * @return string
	 */
	public function visible( $text ) {
		$pictures = array( "\x7f" => "\u{2421}" );
		for ( $byte = 0; 32 > $byte; $byte++ ) {
			// U+2400 plus the byte, in UTF-8.
			$pictures[ chr( $byte ) ] = "\xE2\x90" . chr( 0x80 + $byte );
		}
		$text = strtr( (string) $text, $pictures );

		if ( 1 !== preg_match( '//u', $text ) ) {
			// ENT_SUBSTITUTE writes U+FFFD for each invalid sequence; the decode undoes only the escaping.
			$text = htmlspecialchars_decode( htmlspecialchars( $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' ), ENT_NOQUOTES );
		}

		return $text;
	}
}
