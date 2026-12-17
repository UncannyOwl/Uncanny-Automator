<?php

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * The targets Brevo's live triggers need, per Brevo account at most two, never
 * mixed (Automator-Platform `app/Integrations/Brevo/README.md`, "What a site
 * saves": a target mixing the list events with the others is refused 422):
 *
 * - the list target, `{schema_version: 1, account_id, list_ids}`, with the
 *   list events its live recipes use, `list_addition` and `unsubscribe`;
 * - the events target, `{schema_version: 1, account_id}`, with the events that
 *   name no list its live recipes use (`contact_updated`, `contact_deleted`,
 *   `hard_bounce`, `soft_bounce`, `spam`).
 *
 * `list_ids` is the union of the lists the live list recipes name, sorted; it is
 * empty, every event, when a recipe takes "Any list" or the union is more than
 * the platform takes: the `lists_per_target` its listing states for Brevo
 * ({@see Capability_Discovery::trigger_limit()}), and while the listing states
 * none, every union is more, as an undeclared capability is never assumed. The
 * site then filters each event itself, as it does for every recipe whatever is
 * sent. Brevo's add names every list the contact
 * is in after the add, so a list filter also fires for a contact already in
 * the list who joins another; an unsubscribe names the lists the contact left,
 * and one that names none reaches only an unfiltered target. A site with only
 * "A contact is added to a list" recipes sends the target it sent before the
 * other triggers existed, byte for byte.
 *
 * The account is the connection's `external_user_id`. While the site does not
 * know it yet the targets are left out and the build says so
 * ({@see left_out_the_account()}), so the work stays owed until connection
 * sync brings it.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Brevo_Trigger_Targets {

	/**
	 * Logs a target left out.
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * The connection's Brevo account id, '' while unknown.
	 *
	 * @var callable
	 */
	private $account;

	/**
	 * The platform's listing, which states the most lists one target names.
	 *
	 * @var Capability_Discovery
	 */
	private $capabilities;

	/**
	 * Whether the last build left the target out for want of the account's id.
	 *
	 * @var bool
	 */
	private $account_left_out = false;

	/**
	 * @param callable|null             $log          Logs a line; automator_log() by default.
	 * @param callable|null             $account      Returns the connection's Brevo account id; the helpers' by default.
	 * @param Capability_Discovery|null $capabilities The platform's listing, for its trigger limits.
	 */
	public function __construct( ?callable $log = null, ?callable $account = null, ?Capability_Discovery $capabilities = null ) {
		$this->log          = $log ?? static function ( $message ) {
			automator_log( $message, 'Brevo_Trigger_Targets', true );
		};
		$this->account      = $account ?? static function () {
			return ( new Brevo_App_Helpers( Brevo_Integration::get_config() ) )->account_id();
		};
		$this->capabilities = $capabilities ?? new Capability_Discovery();
	}

	/**
	 * The targets of the live recipes.
	 *
	 * @return array[]
	 */
	public function collect() {
		return $this->build( self::recipes_of( 'BREVO_CONTACT_ADDED_TO_LIST' ), self::recipes_of( 'BREVO_CONTACT_UNSUBSCRIBED_FROM_LIST' ), self::event_recipes() );
	}

	/**
	 * The targets of these recipes: none, the account's list target, its events target, or both.
	 *
	 * @param array[]            $additions    The recipes of "A contact is added to a list".
	 * @param array[]            $unsubscribes The recipes of "A contact is unsubscribed from a list".
	 * @param array<string, array[]> $events   The recipes of each trigger of an event that names no list, by event.
	 *
	 * @return array[]
	 */
	public function build( array $additions, array $unsubscribes = array(), array $events = array() ) {
		$this->account_left_out = false;

		$lists  = $this->list_group( $additions, $unsubscribes );
		$others = $this->events_group( $events );
		if ( null === $lists && null === $others ) {
			return array();
		}

		$account = (string) ( $this->account )();
		if ( '' === $account ) {
			$this->account_left_out = true;
			( $this->log )( 'Brevo target left out: the account is not known yet.' );
			return array();
		}

		$targets = array();
		if ( null !== $lists ) {
			$targets[] = $this->list_target( $account, $lists['events'], $lists['lists'] );
		}
		if ( null !== $others ) {
			$targets[] = $this->events_target( $account, $others['events'] );
		}

		return array_values( array_filter( $targets, array( $this, 'taken' ) ) );
	}

	/**
	 * Whether the journal takes a target; one it refuses is left out and logged.
	 *
	 * @param array $target The target.
	 *
	 * @return bool
	 */
	private function taken( array $target ) {
		try {
			Trigger_Intent_Snapshot::canonical_targets( array( $target ) );
		} catch ( \InvalidArgumentException $refusal ) {
			( $this->log )( sprintf( 'Brevo target %s left out: %s', $target['client_target_key'], $refusal->getMessage() ) );
			return false;
		}

		return true;
	}

	/**
	 * Whether the last build left the targets out for want of the account's id.
	 *
	 * @return bool
	 */
	public function left_out_the_account() {
		return $this->account_left_out;
	}

	/**
	 * The watched account, for the settings page: by target key, with its recipes.
	 *
	 * @return array<string, array>
	 */
	public function collect_accounts() {
		return $this->accounts( self::recipes_of( 'BREVO_CONTACT_ADDED_TO_LIST' ), self::recipes_of( 'BREVO_CONTACT_UNSUBSCRIBED_FROM_LIST' ), self::event_recipes() );
	}

	/**
	 * The watched account of these recipes, by target key: its list target and its events target, which the page
	 * shows as one account (`item`).
	 *
	 * @param array[]            $additions    The recipes of "A contact is added to a list".
	 * @param array[]            $unsubscribes The recipes of "A contact is unsubscribed from a list".
	 * @param array<string, array[]> $events   The recipes of each trigger of an event that names no list, by event.
	 *
	 * @return array<string, array>
	 */
	public function accounts( array $additions, array $unsubscribes = array(), array $events = array() ) {
		$account = (string) ( $this->account )();
		$key     = '' !== $account ? self::client_target_key( $account ) : 'brevo1-unknown';
		$entries = array();

		foreach ( array(
			$key             => $this->list_group( $additions, $unsubscribes ),
			$key . '-events' => $this->events_group( $events ),
		) as $target_key => $group ) {
			if ( null === $group ) {
				continue;
			}
			$entries[ $target_key ] = array(
				'name'    => esc_html_x( 'Brevo account', 'Brevo', 'uncanny-automator' ),
				'item'    => $key,
				'account' => $account,
				'recipes' => $group['recipes'],
				'unknown' => '' === $account,
			);
		}

		return $entries;
	}

	/**
	 * A Brevo account's list target key: `brevo1-` and 40 hex of its id's SHA-256. Its events target's key adds
	 * `-events`.
	 *
	 * @param string $account The Brevo account's id.
	 *
	 * @return string
	 */
	public static function client_target_key( $account ) {
		return 'brevo1-' . substr( hash( 'sha256', (string) $account ), 0, 40 );
	}

	/**
	 * The live recipes of one trigger.
	 *
	 * @param string $code The trigger's code.
	 *
	 * @return array[]
	 */
	private static function recipes_of( $code ) {
		return (array) Automator()->get->recipes_from_trigger_code( $code );
	}

	/**
	 * The live recipes of each trigger of an event that names no list, by event.
	 *
	 * @return array<string, array[]>
	 */
	private static function event_recipes() {
		return array_map( array( self::class, 'recipes_of' ), self::event_triggers() );
	}

	/**
	 * The trigger of each event that names no list, in the platform's byte order.
	 *
	 * @return array<string, string>
	 */
	private static function event_triggers() {
		return array(
			'contact_deleted' => 'BREVO_CONTACT_DELETED',
			'contact_updated' => 'BREVO_CONTACT_UPDATED',
			'hard_bounce'     => 'BREVO_CAMPAIGN_EMAIL_HARD_BOUNCED',
			'soft_bounce'     => 'BREVO_CAMPAIGN_EMAIL_SOFT_BOUNCED',
			'spam'            => 'BREVO_CAMPAIGN_EMAIL_MARKED_SPAM',
		);
	}

	/**
	 * What the live list triggers ask of the account: the list events, the lists, and the recipes. Null when no list
	 * trigger is live.
	 *
	 * @param array[] $additions    The recipes of "A contact is added to a list".
	 * @param array[] $unsubscribes The recipes of "A contact is unsubscribed from a list".
	 *
	 * @return array{events: string[], lists: int[], recipes: int[]}|null
	 */
	private function list_group( array $additions, array $unsubscribes ) {
		$lists       = array();
		$any         = false;
		$events      = array();
		$recipes_ids = array();

		// In the platform's byte order, as the journal keeps a target's events.
		foreach ( array(
			'list_addition' => $additions,
			'unsubscribe'   => $unsubscribes,
		) as $event => $recipes ) {
			foreach ( $recipes as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$meta = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
					$list = is_scalar( $meta['BREVO_LIST'] ?? null ) ? trim( (string) $meta['BREVO_LIST'] ) : '';

					if ( '-1' === $list ) {
						$any = true;
					} elseif ( 1 === preg_match( '/\A[1-9][0-9]{0,17}\z/', $list ) ) {
						$lists[ (int) $list ] = (int) $list;
					} else {
						continue;
					}

					$events[ $event ] = $event;
					$recipes_ids      = self::with_recipe( $recipes_ids, $recipe );
				}
			}
		}

		if ( array() === $events ) {
			return null;
		}

		$lists = array_values( $lists );
		sort( $lists, SORT_NUMERIC );
		$most = $this->capabilities->trigger_limit( 'brevo', 'lists_per_target' );
		if ( $any || null === $most || $most < count( $lists ) ) {
			$lists = array();
		}

		return array(
			'events'  => array_values( $events ),
			'lists'   => $lists,
			'recipes' => self::sorted( $recipes_ids ),
		);
	}

	/**
	 * What the live triggers of events that name no list ask of the account: the events and the recipes. Null when
	 * none is live. Such a trigger has no field: every live trigger watches.
	 *
	 * @param array<string, array[]> $events The recipes of each trigger, by event.
	 *
	 * @return array{events: string[], recipes: int[]}|null
	 */
	private function events_group( array $events ) {
		$watched     = array();
		$recipes_ids = array();

		foreach ( array_keys( self::event_triggers() ) as $event ) {
			foreach ( (array) ( $events[ $event ] ?? array() ) as $recipe ) {
				if ( array() === (array) ( $recipe['triggers'] ?? array() ) ) {
					continue;
				}
				$watched[ $event ] = $event;
				$recipes_ids       = self::with_recipe( $recipes_ids, $recipe );
			}
		}

		if ( array() === $watched ) {
			return null;
		}

		return array(
			'events'  => array_values( $watched ),
			'recipes' => self::sorted( $recipes_ids ),
		);
	}

	/**
	 * The recipe ids with this recipe's.
	 *
	 * @param int[] $ids    The ids so far, keyed by id.
	 * @param array $recipe The recipe.
	 *
	 * @return int[]
	 */
	private static function with_recipe( array $ids, array $recipe ) {
		$id = absint( $recipe['ID'] ?? 0 );
		if ( 0 < $id ) {
			$ids[ $id ] = $id;
		}

		return $ids;
	}

	/**
	 * The ids, ascending.
	 *
	 * @param int[] $ids The ids.
	 *
	 * @return int[]
	 */
	private static function sorted( array $ids ) {
		$ids = array_values( $ids );
		sort( $ids, SORT_NUMERIC );

		return $ids;
	}

	/**
	 * The account's list target.
	 *
	 * @param string   $account The account's id.
	 * @param string[] $events  The list events, in byte order.
	 * @param int[]    $lists   The lists, sorted; none is every event.
	 *
	 * @return array
	 */
	private function list_target( $account, array $events, array $lists ) {
		return array(
			'client_target_key' => self::client_target_key( $account ),
			'event_types'       => $events,
			'configuration'     => array(
				'schema_version' => 1,
				'account_id'     => $account,
				'list_ids'       => $lists,
			),
		);
	}

	/**
	 * The account's events target: no list, since none could be applied.
	 *
	 * @param string   $account The account's id.
	 * @param string[] $events  The events, in byte order.
	 *
	 * @return array
	 */
	private function events_target( $account, array $events ) {
		return array(
			'client_target_key' => self::client_target_key( $account ) . '-events',
			'event_types'       => $events,
			'configuration'     => array(
				'schema_version' => 1,
				'account_id'     => $account,
			),
		);
	}
}
