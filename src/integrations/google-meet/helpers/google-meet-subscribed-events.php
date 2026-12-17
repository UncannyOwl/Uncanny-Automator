<?php
/**
 * Google Meet Subscribed Events
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

/**
 * The Meet events this site asks the platform for: one subscription tuple for
 * each event a live recipe's Meet trigger waits for, in Meet's one scope,
 * `meetings` / `owned` (every meeting the connected Google account owns). The
 * platform publishes an event only to a site subscribed to its type, so a
 * recipe that waits for a call to start costs no participant events. Every
 * recipe with the trigger then runs, whichever meeting the event is in.
 *
 * @since 8.3.0
 */
final class Google_Meet_Subscribed_Events {

	/**
	 * The tuples for the live recipes.
	 *
	 * @return array
	 */
	public function collect() {
		return $this->build(
			array(
				'GOOGLE_MEET_MEETING_STARTED'    => Automator()->get->recipes_from_trigger_code( 'GOOGLE_MEET_MEETING_STARTED' ),
				'GOOGLE_MEET_MEETING_ENDED'      => Automator()->get->recipes_from_trigger_code( 'GOOGLE_MEET_MEETING_ENDED' ),
				'GOOGLE_MEET_PARTICIPANT_JOINED' => Automator()->get->recipes_from_trigger_code( 'GOOGLE_MEET_PARTICIPANT_JOINED' ),
				'GOOGLE_MEET_PARTICIPANT_LEFT'   => Automator()->get->recipes_from_trigger_code( 'GOOGLE_MEET_PARTICIPANT_LEFT' ),
			)
		);
	}

	/**
	 * The tuples for recipes as recipes_from_trigger_code() returns them, by
	 * trigger code: one for each code with a trigger in a live recipe, sorted
	 * by event type, so the same triggers give the same set in any order.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array
	 */
	public function build( array $recipes_by_code ) {
		$events = array(
			'GOOGLE_MEET_MEETING_STARTED'    => 'meeting.started',
			'GOOGLE_MEET_MEETING_ENDED'      => 'meeting.ended',
			'GOOGLE_MEET_PARTICIPANT_JOINED' => 'participant.joined',
			'GOOGLE_MEET_PARTICIPANT_LEFT'   => 'participant.left',
		);

		$tuples = array();
		foreach ( $events as $code => $event ) {
			if ( $this->has_trigger( (array) ( $recipes_by_code[ $code ] ?? array() ) ) ) {
				$tuples[ $event ] = array(
					'event_type' => $event,
					'scope_kind' => 'meetings',
					'scope_id'   => 'owned',
				);
			}
		}
		ksort( $tuples, SORT_STRING );

		return array_values( $tuples );
	}

	/**
	 * Whether any of the recipes holds a trigger.
	 *
	 * @param array $recipes Live recipes of one trigger code.
	 *
	 * @return bool
	 */
	private function has_trigger( array $recipes ) {
		foreach ( $recipes as $recipe ) {
			if ( is_array( $recipe ) && array() !== (array) ( $recipe['triggers'] ?? array() ) ) {
				return true;
			}
		}

		return false;
	}
}
