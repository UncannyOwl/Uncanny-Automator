<?php

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * The targets AWeber's live triggers need: one for the connection's own AWeber
 * account for each value of `confirmed_only`,
 * `{schema_version: 1, account_id, list_ids, confirmed_only}`
 * (Automator-Platform `app/Integrations/AWeber/README.md`, "The trigger";
 * `PlatformAWeberTargetConfiguration`). Two targets of one account differ in
 * exactly `confirmed_only`, as the platform asks.
 *
 * The join trigger's recipes go to the target of their "Only confirmed
 * subscribers", which picks the join event: `subscriber.subscribed` (true) or
 * `subscriber.added` (false). The unsubscribe trigger's recipes have a
 * `confirmed_only` false target of their own, `subscriber.unsubscribed` alone
 * on their own lists, except where the join's false target names exactly the
 * same lists: the same configuration under a second key is the platform's
 * conflict, so that target carries both events
 * ({@see Aweber_App_Helpers::events_taken()}). Each event reaches only the
 * lists its own recipes name. A site with no unsubscribe recipe sends the
 * bytes it sent before the unsubscribe trigger existed.
 *
 * `list_ids` is the union of the lists the target's recipes name, by uuid,
 * sorted; it is empty, every list, only when one of them takes "Any list".
 * A union past what one target takes (the `lists_per_target` the platform's
 * listing states for AWeber, {@see Capability_Discovery::trigger_limit()}) is
 * split into targets of that many, one key each: the platform filters before
 * delivery, so a subscriber of a list nobody picked never reaches the site.
 * While the listing states no figure, nothing is split and the target names
 * every list, as an undeclared capability is never assumed: the site's
 * trigger then filters each subscriber by its list itself
 * ({@see Aweber_App_Helpers::event_in_list()}).
 *
 * The account is the connection's `external_user_id`, the account's uuid. While
 * the site does not know it yet no target is sent and the build says so
 * ({@see left_out_the_account()}), so the work stays owed until connection
 * sync brings it.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Aweber_Trigger_Targets {

	/**
	 * Logs a target left out.
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * The connection's AWeber account uuid, '' while unknown.
	 *
	 * @var callable
	 */
	private $account;

	/**
	 * The live recipes that hold the join trigger.
	 *
	 * @var callable(): array[]
	 */
	private $live;

	/**
	 * The live recipes that hold the unsubscribe trigger.
	 *
	 * @var callable(): array[]
	 */
	private $leaving;

	/**
	 * The platform's listing, which states the most lists one target names.
	 *
	 * @var Capability_Discovery
	 */
	private $capabilities;

	/**
	 * Whether the last build left the targets out for want of the account's uuid.
	 *
	 * @var bool
	 */
	private $account_left_out = false;

	/**
	 * @param callable|null             $log          Logs a line; automator_log() by default.
	 * @param callable|null             $account      Returns the connection's AWeber account uuid; the helpers' by default.
	 * @param callable|null             $live         The live recipes that hold the join trigger; the trigger index's by default.
	 * @param callable|null             $leaving      The live recipes that hold the unsubscribe trigger; the trigger index's by default.
	 * @param Capability_Discovery|null $capabilities The platform's listing, for its trigger limits.
	 */
	public function __construct( ?callable $log = null, ?callable $account = null, ?callable $live = null, ?callable $leaving = null, ?Capability_Discovery $capabilities = null ) {
		$this->log          = $log ?? static function ( $message ) {
			automator_log( $message, 'Aweber_Trigger_Targets', true );
		};
		$this->account      = $account ?? static function () {
			return ( new Aweber_App_Helpers( Aweber_Integration::get_config() ) )->account_uuid();
		};
		$this->live         = $live ?? static function () {
			return array_values( (array) Automator()->get->recipes_from_trigger_code( 'AWEBER_SUBSCRIBER_ADDED_TO_LIST' ) );
		};
		$this->leaving      = $leaving ?? static function () {
			return array_values( (array) Automator()->get->recipes_from_trigger_code( 'AWEBER_SUBSCRIBER_UNSUBSCRIBED_FROM_LIST' ) );
		};
		$this->capabilities = $capabilities ?? new Capability_Discovery();
	}

	/**
	 * The targets of the live recipes.
	 *
	 * @return array[]
	 */
	public function collect() {
		return $this->build( (array) ( $this->live )(), (array) ( $this->leaving )() );
	}

	/**
	 * The targets of these recipes, in key order. None while the connection's account is unknown.
	 *
	 * @param array[] $recipes The recipes holding the join trigger.
	 * @param array[] $leaving The recipes holding the unsubscribe trigger.
	 *
	 * @return array[]
	 */
	public function build( array $recipes, array $leaving = array() ) {
		$this->account_left_out = false;

		$targets = array();
		foreach ( $this->watched( $recipes, $leaving ) as $key => $watched ) {
			if ( '' === $watched['account'] ) {
				$this->account_left_out = true;
				( $this->log )( sprintf( "AWeber target %s left out: the connection's AWeber account isn't known yet.", $key ) );
				continue;
			}
			if ( $watched['refused'] ) {
				( $this->log )( sprintf( 'AWeber target %s left out: the platform would refuse it.', $key ) );
				continue;
			}
			$targets[] = $this->target( $key, $watched );
		}

		return $targets;
	}

	/**
	 * Whether the last build left the targets out for want of the account's uuid.
	 *
	 * @return bool
	 */
	public function left_out_the_account() {
		return $this->account_left_out;
	}

	/**
	 * What the live trigger watches, for the settings page.
	 *
	 * @return array<string, array>
	 */
	public function collect_watched() {
		return $this->watched( (array) ( $this->live )(), (array) ( $this->leaving )() );
	}

	/**
	 * What these recipes watch, by target key: the account, whether only confirmed subscribers run them, the events,
	 * the lists, the recipes, and whether the platform would refuse it.
	 *
	 * Each event reaches only its own recipes' lists. An unsubscribe shares the `confirmed_only` false target only
	 * when that target names exactly its lists (the same configuration under a second key is the platform's
	 * conflict); otherwise it has a target of its own.
	 *
	 * @param array[] $recipes The recipes holding the join trigger.
	 * @param array[] $leaving The recipes holding the unsubscribe trigger.
	 *
	 * @return array<string, array>
	 */
	public function watched( array $recipes, array $leaving = array() ) {
		$account = Aweber_Target_Shape::uuid( ( $this->account )() );
		$joins   = array();
		$leave   = null;

		foreach ( $recipes as $recipe ) {
			// The index lists a recipe with the triggers that match the code, so each one is ours.
			foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
				$confirmed                 = Aweber_App_Helpers::confirmed_only( $trigger );
				$joins[ (int) $confirmed ] = $this->add( $joins[ (int) $confirmed ] ?? null, $recipe, $trigger );
			}
		}

		foreach ( $leaving as $recipe ) {
			foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
				$leave = $this->add( $leave, $recipe, $trigger );
			}
		}

		$watched = array();
		foreach ( $joins as $confirmed => $group ) {
			if ( null === $group ) {
				continue;
			}
			foreach ( $this->chunks( $group ) as $part => $chunk ) {
				$watched[ self::client_target_key( $account, 1 === $confirmed, $part ) ] = self::entry( $account, 1 === $confirmed, Aweber_App_Helpers::event_for( 1 === $confirmed ), $chunk, $part, $group['recipes'] );
			}
		}

		foreach ( null !== $leave ? $this->chunks( $leave ) : array() as $part => $chunk ) {
			$twin = self::twin( $watched, $chunk );
			if ( '' === $twin ) {
				$watched[ self::client_target_key( $account, false, $part, true ) ] = self::entry( $account, false, 'subscriber.unsubscribed', $chunk, $part, $leave['recipes'] );
				continue;
			}

			$watched[ $twin ]['events'][] = 'subscriber.unsubscribed';
			$recipe_ids                   = array_values( array_unique( array_merge( $watched[ $twin ]['recipes'], $leave['recipes'] ) ) );
			sort( $recipe_ids, SORT_NUMERIC );
			$watched[ $twin ]['recipes'] = $recipe_ids;
		}

		foreach ( $watched as $key => $entry ) {
			$watched[ $key ]['refused'] = '' !== $account && ! $this->takes( $this->target( $key, $entry ) );
		}
		ksort( $watched, SORT_STRING );

		return $watched;
	}

	/**
	 * The key of the `confirmed_only` false join target that names exactly these lists; '' for none.
	 *
	 * @param array    $watched The targets so far, by key.
	 * @param string[] $lists   The lists.
	 *
	 * @return string
	 */
	private static function twin( array $watched, array $lists ) {
		foreach ( $watched as $key => $entry ) {
			if ( false === $entry['confirmed'] && $lists === $entry['lists'] ) {
				return (string) $key;
			}
		}

		return '';
	}

	/**
	 * A group's lists as targets take them: "Any list" is every list (one empty filter); picked lists past one
	 * target's listed bound are split, never sent as every list. With no listed bound, every list.
	 *
	 * @param array $group The group.
	 *
	 * @return array<int, string[]>
	 */
	private function chunks( array $group ) {
		$lists = array_values( $group['lists'] );
		sort( $lists, SORT_STRING );
		$most = $this->capabilities->trigger_limit( 'aweber', 'lists_per_target' );

		return $group['any'] || null === $most ? array( array() ) : array_chunk( $lists, $most );
	}

	/**
	 * One watched target.
	 *
	 * @param string   $account   The account's uuid; '' while unknown.
	 * @param bool     $confirmed The target's `confirmed_only`.
	 * @param string   $event     Its event.
	 * @param string[] $lists     Its lists.
	 * @param int      $part      Which part of the picked lists.
	 * @param int[]    $recipes   Its recipes.
	 *
	 * @return array
	 */
	private static function entry( $account, $confirmed, $event, array $lists, $part, array $recipes ) {
		$recipe_ids = array_values( $recipes );
		sort( $recipe_ids, SORT_NUMERIC );

		return array(
			'account'   => $account,
			'confirmed' => $confirmed,
			'events'    => array( $event ),
			'lists'     => $lists,
			'part'      => $part,
			'recipes'   => $recipe_ids,
			'refused'   => false,
		);
	}

	/**
	 * The group, with one trigger added: its list ("Any list" is every list) and its recipe. A list that is neither
	 * "Any list" nor a list uuid matches nothing: it watches nothing.
	 *
	 * @param array|null $group   The group so far; null for none.
	 * @param array      $recipe  The recipe.
	 * @param mixed      $trigger The trigger, with its meta.
	 *
	 * @return array|null
	 */
	private function add( $group, array $recipe, $trigger ) {
		$list = Aweber_App_Helpers::trigger_list( $trigger );
		$uuid = Aweber_Target_Shape::uuid( $list );

		if ( '-1' !== $list && '' === $uuid ) {
			return $group;
		}

		$group = $group ?? array(
			'lists'   => array(),
			'any'     => false,
			'recipes' => array(),
		);

		if ( '-1' === $list ) {
			$group['any'] = true;
		} else {
			$group['lists'][ $uuid ] = $uuid;
		}

		$id = absint( $recipe['ID'] ?? 0 );
		if ( 0 < $id ) {
			$group['recipes'][ $id ] = $id;
		}

		return $group;
	}

	/**
	 * A target's key: `aweber1-` and 40 hex of the SHA-256 of the account's uuid, whether only confirmed subscribers
	 * run it, `unsubscribed` for an unsubscribe target of its own, and, past the first, which part of the picked lists
	 * it watches. Two targets of one account need different configurations, and these differ in exactly that.
	 *
	 * @param string $account   The account's uuid; '' while unknown.
	 * @param bool   $confirmed Whether only confirmed subscribers run it.
	 * @param int    $part      Which part of the picked lists, 0 for the first.
	 * @param bool   $leaving   Whether it is an unsubscribe target of its own.
	 *
	 * @return string
	 */
	public static function client_target_key( $account, $confirmed, $part = 0, $leaving = false ) {
		$suffix = ( $leaving ? '|unsubscribed' : '' ) . ( 0 < (int) $part ? '|' . (int) $part : '' );

		return 'aweber1-' . substr( hash( 'sha256', (string) $account . '|' . ( $confirmed ? '1' : '0' ) . $suffix ), 0, 40 );
	}

	/**
	 * One watched target, as the platform takes it.
	 *
	 * @param string $key     Its key.
	 * @param array  $watched The watched target.
	 *
	 * @return array
	 */
	private function target( $key, array $watched ) {
		return array(
			'client_target_key' => (string) $key,
			'event_types'       => $watched['events'],
			'configuration'     => array(
				'schema_version' => 1,
				'account_id'     => $watched['account'],
				'list_ids'       => $watched['lists'],
				'confirmed_only' => $watched['confirmed'],
			),
		);
	}

	/**
	 * Whether the platform takes the target: its events and its shape.
	 *
	 * @param array $target The target.
	 *
	 * @return bool
	 */
	private function takes( array $target ) {
		if ( ! Aweber_App_Helpers::events_taken( $target['configuration']['confirmed_only'], $target['event_types'] ) ) {
			return false;
		}

		try {
			Trigger_Intent_Snapshot::canonical_targets( array( $target ) );
		} catch ( \InvalidArgumentException $refusal ) {
			return false;
		}

		return true;
	}
}
