<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * The targets Drip's live triggers need: one per Drip account they name,
 * `{schema_version: 1, account_id}`, with the events its recipes need
 * (Automator-Platform `c0ee85f6a`, `app/Integrations/Drip/Triggers/README.md`,
 * "The target a site saves"). The platform refuses the whole set when one
 * account is one the sign-in doesn't reach, so an account the kept list
 * doesn't hold is left out and shown on the settings page.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Drip_Trigger_Targets {

	/**
	 * Logs a target left out.
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * The accounts the sign-in reaches, by id, or null when unknown.
	 *
	 * @var callable
	 */
	private $reachable;

	/**
	 * @param callable|null $log       Logs a line; automator_log() by default.
	 * @param callable|null $reachable The accounts the sign-in reaches; the helpers' kept list by default.
	 */
	public function __construct( ?callable $log = null, ?callable $reachable = null ) {
		$this->log       = $log ?? static function ( $message ) {
			automator_log( $message, 'Drip_Trigger_Targets', true );
		};
		$this->reachable = $reachable ?? static function () {
			return ( new Drip_App_Helpers( Drip_Integration::get_config() ) )->reachable_accounts();
		};
	}

	/**
	 * The targets of the live recipes.
	 *
	 * @return array[]
	 */
	public function collect() {
		return $this->build( $this->live_recipes() );
	}

	/**
	 * The targets of these recipes, each Drip account once, in key order.
	 *
	 * @param array<string, array[]> $recipes_by_code Recipes, by trigger code.
	 *
	 * @return array[]
	 */
	public function build( array $recipes_by_code ) {
		$set = $this->complete_set( $this->groups( $recipes_by_code ) );
		foreach ( $set['left_out'] as $line ) {
			( $this->log )( $line );
		}

		return $set['targets'];
	}

	/**
	 * Each Drip account the live recipes name, for the settings page.
	 *
	 * @return array<string, array>
	 */
	public function collect_accounts() {
		return $this->accounts( $this->live_recipes() );
	}

	/**
	 * Each Drip account these recipes name, by target key: its name, id and
	 * recipes, and whether it was left out over the limit, refused, or isn't
	 * one the sign-in reaches.
	 *
	 * @param array<string, array[]> $recipes_by_code Recipes, by trigger code.
	 *
	 * @return array<string, array>
	 */
	public function accounts( array $recipes_by_code ) {
		$groups     = $this->groups( $recipes_by_code );
		$set        = $this->complete_set( $groups );
		$over_limit = array_flip( $set['over_limit'] );
		$refused    = array_flip( $set['refused'] );

		$accounts = array();
		foreach ( $groups as $group ) {
			$key              = self::client_target_key( $group['account'] );
			$accounts[ $key ] = array(
				'name'          => $group['name'],
				'account'       => $group['account'],
				'recipes'       => $group['recipes'],
				'over_limit'    => isset( $over_limit[ $key ] ),
				'refused'       => isset( $refused[ $key ] ),
				'not_reachable' => ! isset( $refused[ $key ] ) && $group['not_reachable'],
			);
		}
		ksort( $accounts, SORT_STRING );

		return $accounts;
	}

	/**
	 * A Drip account's target key: `drip1-` and 40 hex of its id's SHA-256.
	 *
	 * @param string $account The Drip account's id.
	 *
	 * @return string
	 */
	public static function client_target_key( $account ) {
		return 'drip1-' . substr( hash( 'sha256', (string) $account ), 0, 40 );
	}

	/**
	 * The live recipes of each Drip trigger.
	 *
	 * @return array<string, array[]>
	 */
	private function live_recipes() {
		$recipes = array();
		foreach ( Drip_Trigger_Events::triggers() as $code ) {
			$recipes[ $code ] = Automator()->get->recipes_from_trigger_code( $code );
		}

		return $recipes;
	}

	/**
	 * The targets the platform would take, and why each other was left out.
	 *
	 * @param array<string, array> $groups The accounts.
	 *
	 * @return array{targets: array[], over_limit: string[], refused: string[], left_out: string[]}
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
				$left_out[] = sprintf( 'Drip target %s left out: %s', $target['client_target_key'], $refusal->getMessage() );
				continue;
			}
			if ( $group['not_reachable'] ) {
				$left_out[] = sprintf( "Drip target %s left out: the account isn't one the connected Drip sign-in reaches.", $target['client_target_key'] );
				continue;
			}
			$targets[ $target['client_target_key'] ] = $target;
		}
		ksort( $targets, SORT_STRING );

		$set = ( new Trigger_Target_Limits( 'drip' ) )->keep( array_values( $targets ), 'Drip' );

		return array(
			'targets'    => $set['targets'],
			'over_limit' => $set['over_limit'],
			'refused'    => $refused,
			'left_out'   => array_merge( $left_out, $set['left_out'] ),
		);
	}

	/**
	 * The recipes' triggers, by the Drip account they name.
	 *
	 * @param array<string, array[]> $recipes_by_code Recipes, by trigger code.
	 *
	 * @return array<string, array>
	 */
	private function groups( array $recipes_by_code ) {
		$groups    = array();
		$reachable = ( $this->reachable )();
		// A kept list naming none proves nothing about reach: unknown, so every account a trigger names is watched.
		$reachable = array() === $reachable ? null : $reachable;

		foreach ( Drip_Trigger_Events::triggers() as $event => $code ) {
			foreach ( (array) ( $recipes_by_code[ $code ] ?? array() ) as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$this->add( $groups, $trigger, $event, $reachable, absint( $recipe['ID'] ?? 0 ) );
				}
			}
		}

		foreach ( $groups as $account => $group ) {
			$ids = array_values( $group['recipes'] );
			sort( $ids, SORT_NUMERIC );
			$groups[ $account ]['recipes'] = $ids;
		}

		return $groups;
	}

	/**
	 * Add one trigger's account and event.
	 *
	 * @param array                    $groups    The accounts so far.
	 * @param mixed                    $trigger   The trigger.
	 * @param string                   $event     Its event.
	 * @param array<string, true>|null $reachable The accounts the sign-in reaches, or null when unknown.
	 * @param int                      $recipe    The recipe.
	 *
	 * @return void
	 */
	private function add( array &$groups, $trigger, $event, $reachable, $recipe ) {
		$meta    = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$account = is_scalar( $meta['DRIP_ACCOUNT'] ?? null ) ? trim( (string) $meta['DRIP_ACCOUNT'] ) : '';
		if ( '' === $account ) {
			return;
		}

		if ( ! isset( $groups[ $account ] ) ) {
			$groups[ $account ] = array(
				'account'       => $account,
				'name'          => $account,
				'not_reachable' => null !== $reachable && ! isset( $reachable[ $account ] ),
				'events'        => array(),
				'recipes'       => array(),
			);
		}
		if ( 0 < $recipe ) {
			$groups[ $account ]['recipes'][ $recipe ] = $recipe;
		}
		if ( is_string( $meta['DRIP_ACCOUNT_readable'] ?? null ) && '' !== $meta['DRIP_ACCOUNT_readable'] ) {
			$groups[ $account ]['name'] = $meta['DRIP_ACCOUNT_readable'];
		}
		$groups[ $account ]['events'][ $event ] = $event;
	}

	/**
	 * One account's target.
	 *
	 * @param array $group The account.
	 *
	 * @return array
	 */
	private function target( array $group ) {
		$events = array_values( $group['events'] );
		sort( $events, SORT_STRING );

		return array(
			'client_target_key' => self::client_target_key( $group['account'] ),
			'event_types'       => $events,
			'configuration'     => array(
				'schema_version' => 1,
				'account_id'     => $group['account'],
			),
		);
	}
}
