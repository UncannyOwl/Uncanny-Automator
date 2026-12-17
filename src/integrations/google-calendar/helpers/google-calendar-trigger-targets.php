<?php
/**
 * Google Calendar Trigger Targets
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * The complete list of calendars this site asks the platform to watch, built
 * from every live Google Calendar trigger. A calendar the connected account
 * can't reach is sent too: the platform saves it and says so per target
 * (`calendar_not_found`, `calendar_forbidden`). Google is never asked here.
 *
 * The platform keeps one target for each calendar on a site, so the recipes on
 * one calendar share it: its event types are the union of theirs. Each recipe
 * then runs only for its own trigger's event.
 *
 * @since 8.3.0
 */
final class Google_Calendar_Trigger_Targets {

	/** Each trigger code and the platform event it waits for. */
	private const EVENTS = array(
		'GOOGLE_CALENDAR_EVENT_CREATED'   => 'event.created',
		'GOOGLE_CALENDAR_EVENT_UPDATED'   => 'event.updated',
		'GOOGLE_CALENDAR_EVENT_CANCELLED' => 'event.cancelled',
		'GOOGLE_CALENDAR_GUEST_REPLIED'   => 'guest.replied',
	);

	/** @var callable( string ): void */
	private $log;

	/** @var callable(): string */
	private $own;

	/** @var callable(): string */
	private $connection;

	/** @var string|null The connection the triggers watch, once read. */
	private $connection_id = null;

	/**
	 * @param callable|null $log        Receives one line for each target left out.
	 * @param callable|null $own        Returns the connected account's address, lowercase, '' when unknown.
	 * @param callable|null $connection Returns the id of the connection the triggers watch, '' when there is none.
	 */
	public function __construct( $log = null, $own = null, $connection = null ) {
		$this->log        = $log ?? static function ( $message ) {
			automator_log( $message, 'Google_Calendar_Trigger_Targets', true );
		};
		$this->own        = $own ?? static function () {
			return ( new Google_Calendar_Helpers( Google_Calendar_Integration::get_config() ) )->own_calendar_address();
		};
		$this->connection = $connection ?? static function () {
			$connection = ( new Google_Calendar_Trigger_Intent() )->calendar_connection();

			return null === $connection ? '' : $connection->connection_id();
		};
	}

	/**
	 * The complete target list from the live recipes.
	 *
	 * @return array
	 */
	public function collect() {
		return $this->build( $this->live_recipes() );
	}

	/**
	 * The target list for recipes as recipes_from_trigger_code() returns them,
	 * by trigger code. Sorted by client_target_key, so the same triggers give
	 * the same list in any order.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array
	 */
	public function build( array $recipes_by_code ) {
		$set = $this->complete_set( $this->groups( $recipes_by_code ) );
		foreach ( $set['left_out'] as $line ) {
			( $this->log )( $line );
		}

		return $set['targets'];
	}

	/**
	 * Each calendar of the live recipes, by client_target_key.
	 *
	 * @return array<string, array{name: string, calendar: string, recipes: int[], over_limit: bool, refused: bool}>
	 */
	public function collect_calendars() {
		return $this->calendars( $this->live_recipes() );
	}

	/**
	 * Each calendar of the same recipes, by client_target_key and sorted as
	 * build() sorts: what the site owner calls it (the name the builder saved,
	 * "Primary calendar" for the account's own, else its id), whether the set
	 * leaves it out for the platform's event limit, and whether the platform's
	 * bounds refuse its id. Each also holds `calendar`, its id as the platform knows it (`primary` for the account's own), and
	 * `recipes`, the ids of the live recipes with a trigger on it. Nothing is logged: build() logs what it leaves out.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, array{name: string, calendar: string, recipes: int[], over_limit: bool, refused: bool}>
	 */
	public function calendars( array $recipes_by_code ) {
		$groups     = $this->groups( $recipes_by_code );
		$set        = $this->complete_set( $groups );
		$over_limit = array_flip( $set['over_limit'] );
		$refused    = array_flip( $set['refused'] );

		$calendars = array();
		foreach ( $groups as $group ) {
			$key               = $this->client_target_key( $group['calendar'] );
			$calendars[ $key ] = array(
				'name'       => $group['name'],
				'calendar'   => $group['calendar'],
				'recipes'    => $group['recipes'],
				'over_limit' => isset( $over_limit[ $key ] ),
				'refused'    => isset( $refused[ $key ] ),
			);
		}
		ksort( $calendars, SORT_STRING );

		return $calendars;
	}

	/**
	 * What the site owner calls each calendar of the live recipes.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, string> Name by calendar id.
	 */
	public function collect_names() {
		return $this->names( $this->live_recipes() );
	}

	/**
	 * What the site owner calls each calendar of the same recipes, as
	 * calendars() names it, by the calendar's id as the platform knows it
	 * (`primary` for the account's own).
	 *
	 * @since 8.3.0
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, string> Name by calendar id.
	 */
	public function names( array $recipes_by_code ) {
		return array_column( $this->groups( $recipes_by_code ), 'name', 'calendar' );
	}

	/**
	 * The live recipes of each Calendar trigger code.
	 *
	 * @return array
	 */
	private function live_recipes() {
		$recipes = array();
		foreach ( array_keys( self::EVENTS ) as $code ) {
			$recipes[ $code ] = Automator()->get->recipes_from_trigger_code( $code );
		}

		return $recipes;
	}

	/**
	 * The complete set the groups make: the targets, sorted and within the
	 * platform's bounds; the keys of the targets past the event limit and of
	 * those the bounds refuse; and one line for each target or group of
	 * targets left out, for the log. A refused calendar holds no events, so it
	 * never pushes another past the limit. The log names a calendar by its key: a calendar's id
	 * can be a person's address.
	 *
	 * @param array $groups The live triggers grouped by calendar.
	 *
	 * @return array{targets: array, over_limit: string[], refused: string[], left_out: string[]}
	 */
	private function complete_set( array $groups ) {
		$targets  = array();
		$refused  = array();
		$left_out = array();
		foreach ( $groups as $group ) {
			$target = $this->target( $group );
			try {
				Trigger_Intent_Snapshot::canonical_targets( array( $target ) );
			} catch ( \InvalidArgumentException $refusal ) {
				$refused[]  = $target['client_target_key'];
				$left_out[] = sprintf( 'Google Calendar target for calendar %s left out: %s', $target['client_target_key'], $refusal->getMessage() );
				continue;
			}
			$targets[ $target['client_target_key'] ] = $target;
		}
		ksort( $targets, SORT_STRING );

		$set = ( new Trigger_Target_Limits( 'google_calendar' ) )->keep( array_values( $targets ), 'Google Calendar' );

		return array(
			'targets'    => $set['targets'],
			'over_limit' => $set['over_limit'],
			'refused'    => $refused,
			'left_out'   => array_merge( $left_out, $set['left_out'] ),
		);
	}

	/**
	 * The live triggers grouped by calendar, each with the union of their
	 * events. A trigger with no calendar is left out: there is no "Any
	 * calendar".
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array
	 */
	private function groups( array $recipes_by_code ) {
		$groups = array();
		$own    = strtolower( trim( (string) ( $this->own )() ) );
		foreach ( self::EVENTS as $code => $event ) {
			foreach ( (array) ( $recipes_by_code[ $code ] ?? array() ) as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$this->add( $groups, $trigger, $event, $own, absint( $recipe['ID'] ?? 0 ) );
				}
			}
		}

		foreach ( $groups as $calendar => $group ) {
			$ids = array_values( $group['recipes'] );
			sort( $ids, SORT_NUMERIC );
			$groups[ $calendar ]['recipes'] = $ids;
		}

		return $groups;
	}

	/**
	 * Add one trigger's calendar and event to its group.
	 *
	 * @param array  $groups  Groups by calendar.
	 * @param mixed  $trigger One live trigger.
	 * @param string $event   Its event type.
	 * @param string $own     The connected account's address, lowercase, '' when unknown.
	 * @param int    $recipe  The trigger's recipe's id.
	 *
	 * @return void
	 */
	private function add( array &$groups, $trigger, $event, $own, $recipe = 0 ) {
		$meta     = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$calendar = is_string( $meta['CALENDAR'] ?? null ) ? $meta['CALENDAR'] : '';

		if ( '' === $calendar || '-1' === $calendar ) {
			return;
		}

		// The account's own calendar goes to the platform as `primary`, never as its address.
		if ( '' !== $own && strtolower( $calendar ) === $own ) {
			$calendar = 'primary';
		}

		if ( ! isset( $groups[ $calendar ] ) ) {
			$groups[ $calendar ] = array(
				'calendar' => $calendar,
				'name'     => 'primary' === $calendar ? esc_html_x( 'Primary calendar', 'Google Calendar', 'uncanny-automator' ) : $calendar,
				'events'   => array(),
				'recipes'  => array(),
			);
		}

		if ( 0 < $recipe ) {
			$groups[ $calendar ]['recipes'][ $recipe ] = $recipe;
		}

		if ( is_string( $meta['CALENDAR_readable'] ?? null ) && '' !== $meta['CALENDAR_readable'] ) {
			$groups[ $calendar ]['name'] = $meta['CALENDAR_readable'];
		}

		$groups[ $calendar ]['events'][ $event ] = $event;
	}

	/**
	 * One group as the platform's target.
	 *
	 * @param array $group One calendar, with the union of its triggers' events.
	 *
	 * @return array
	 */
	private function target( array $group ) {
		$events = array_values( $group['events'] );
		sort( $events, SORT_STRING );

		return array(
			'client_target_key' => $this->client_target_key( $group['calendar'] ),
			'event_types'       => $events,
			'configuration'     => array(
				'schema_version' => 1,
				'calendar_id'    => $group['calendar'],
			),
		);
	}

	/**
	 * A target's key: `gcal1-` and 40 hex characters of a hash of its
	 * calendar, so the key never holds a calendar's id, which can be a
	 * person's address. Every account names its own calendar `primary`, and
	 * the platform keeps a key once per site, so the own calendar's key also
	 * hashes the connection the triggers watch: two accounts' `primary`
	 * targets never share a key. Read once per set.
	 *
	 * @param string $calendar The calendar id.
	 *
	 * @return string
	 */
	private function client_target_key( $calendar ) {
		if ( 'primary' === $calendar ) {
			if ( null === $this->connection_id ) {
				$this->connection_id = (string) ( $this->connection )();
			}
			if ( '' !== $this->connection_id ) {
				$calendar = "primary\n" . $this->connection_id;
			}
		}

		return 'gcal1-' . substr( hash( 'sha256', $calendar ), 0, 40 );
	}
}
