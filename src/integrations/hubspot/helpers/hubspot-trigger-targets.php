<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * The targets HubSpot's live triggers need, all of the connection's own HubSpot
 * account (its portal); Automator-Platform `app/Integrations/HubSpot/README.md`,
 * "The target a site saves":
 *
 * - for "A contact is created in HubSpot", one target for each way its recipes
 *   take imports, `{schema_version: 1, hubspot_id, imported_contacts}` with the
 *   event `contact.creation`, byte for byte as before the other triggers existed;
 * - for every other trigger, one target, `{schema_version: 1, hubspot_id}`, with
 *   the events its live recipes use. The platform treats the whole configuration
 *   as the target, so one portal has one such target, whatever objects its events
 *   are about; saving or deleting a recipe edits its events under one key;
 * - for each trigger found by a timed read (a property updated, a form
 *   submitted), the target of what its field names (HubSpot_Timed_Targets).
 *
 * The set keeps to the trigger limits the platform's listing states for HubSpot
 * (Trigger_Target_Limits): targets past them are left out, in key order.
 *
 * The platform refuses a target of another portal than the connection's, so the
 * portal is the connection's own `external_user_id`: while connection sync hasn't
 * brought it, no target is sent and the live triggers wait for it.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Trigger_Targets {

	/**
	 * Logs a target left out.
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * The portal of the connection in use; '' while it is not known.
	 *
	 * @var callable
	 */
	private $portal;

	/**
	 * The live recipes that hold "A contact is created in HubSpot".
	 *
	 * @var callable(): array[]
	 */
	private $live;

	/**
	 * The live recipes of every other trigger, by its event.
	 *
	 * @var callable(): array<string, array[]>
	 */
	private $events;

	/**
	 * The platform's listing, which states HubSpot's trigger limits.
	 *
	 * @var Capability_Discovery
	 */
	private $capabilities;

	/**
	 * The log lines of the targets the listed limits left out of the last set read.
	 *
	 * @var string[]
	 */
	private $limit_lines = array();

	/**
	 * @param callable|null             $log          Logs a line; automator_log() by default.
	 * @param callable|null             $portal       The connection's portal; the helpers' by default.
	 * @param callable|null             $live         The live recipes that hold the contact-created trigger; the trigger index's by default.
	 * @param callable|null             $events       The live recipes of every other trigger, by its event; the trigger index's by default.
	 * @param Capability_Discovery|null $capabilities The platform's listing, for HubSpot's trigger limits.
	 */
	public function __construct( ?callable $log = null, ?callable $portal = null, ?callable $live = null, ?callable $events = null, ?Capability_Discovery $capabilities = null ) {
		$this->log          = $log ?? static function ( $message ) {
			automator_log( $message, 'HubSpot_Trigger_Targets', true );
		};
		$this->portal       = $portal ?? static function () {
			return ( new HubSpot_App_Helpers( HubSpot_Integration::get_config() ) )->portal_of_connection();
		};
		$this->live         = $live ?? static function () {
			return array_values( (array) Automator()->get->recipes_from_trigger_code( 'HUBSPOT_CONTACT_CREATED' ) );
		};
		$this->events       = $events ?? static function () {
			return array_map(
				static function ( $code ) {
					return array_values( (array) Automator()->get->recipes_from_trigger_code( $code ) );
				},
				array_merge( HubSpot_Trigger_Events::record_triggers(), HubSpot_Trigger_Events::timed_triggers() )
			);
		};
		$this->capabilities = $capabilities ?? new Capability_Discovery();
	}

	/**
	 * The targets of the live recipes.
	 *
	 * @return array[]
	 */
	public function collect() {
		return $this->build( $this->live_recipes(), $this->event_recipes() );
	}

	/**
	 * The targets of these recipes, in key order. None while the connection's portal is unknown.
	 *
	 * @param array[]                $recipes The recipes holding the contact-created trigger.
	 * @param array<string, array[]> $events  The recipes of every other trigger, by its event.
	 *
	 * @return array[]
	 */
	public function build( array $recipes, array $events = array() ) {
		$targets = array();
		foreach ( $this->watched( $recipes, $events ) as $key => $watched ) {
			$why = self::left_out_because( $watched );
			if ( '' !== $why ) {
				( $this->log )( sprintf( 'HubSpot target %s left out: %s', $key, $why ) );
				continue;
			}
			$targets[ $key ] = $this->target( $watched );
		}
		foreach ( $this->limit_lines as $line ) {
			( $this->log )( $line );
		}

		return array_values( $targets );
	}

	/**
	 * Why a watched target is not sent, for the log; '' when it is.
	 *
	 * @param array $watched The watched target.
	 *
	 * @return string
	 */
	private static function left_out_because( array $watched ) {
		if ( ! empty( $watched['invalid'] ) ) {
			return "the trigger's field names no property or form the platform takes.";
		}
		if ( ! empty( $watched['too_many'] ) ) {
			return sprintf( 'it watches %1$d properties, past the %2$d the platform takes.', count( $watched['value'] ), $watched['most'] );
		}
		if ( $watched['refused'] ) {
			return 'the platform would refuse it.';
		}
		if ( '' === $watched['portal'] ) {
			return "the connection's HubSpot account isn't known yet.";
		}
		if ( ! empty( $watched['past_limits'] ) ) {
			return 'past the trigger limits the platform takes.';
		}
		if ( ! empty( $watched['over_limit'] ) ) {
			return "the platform's listing states no properties_per_target for HubSpot yet.";
		}

		return '';
	}

	/**
	 * Whether live recipes wait for the connection's portal: a trigger is live, and the portal isn't known.
	 *
	 * @return bool
	 */
	public function waits_for_portal() {
		return ( array() !== $this->live_recipes() || array() !== array_filter( $this->event_recipes() ) ) && '' === (string) ( $this->portal )();
	}

	/**
	 * What the live triggers watch, for the settings page.
	 *
	 * @return array<string, array>
	 */
	public function collect_watched() {
		return $this->watched( $this->live_recipes(), $this->event_recipes() );
	}

	/**
	 * What these recipes watch, by target key: the portal, the events, whether imports are let through (`null` on the
	 * target of the other events), the recipes, and whether the platform would refuse it; a timed trigger's target also
	 * its kind and what it names (HubSpot_Timed_Targets::watched()). A target the listed trigger limits leave out is
	 * `over_limit` and `past_limits`.
	 *
	 * @param array[]                $recipes The recipes holding the contact-created trigger.
	 * @param array<string, array[]> $events  The recipes of every other trigger, by its event.
	 *
	 * @return array<string, array>
	 */
	public function watched( array $recipes, array $events = array() ) {
		$portal = trim( (string) ( $this->portal )() );
		$found  = array();

		foreach ( $recipes as $recipe ) {
			// The index lists a recipe with the triggers that match the code, so each one is ours.
			foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
				$imports = self::lets_imports_through( $trigger );
				$id      = absint( $recipe['ID'] ?? 0 );

				$found[ $imports ? 1 : 0 ]['imports'] = $imports;
				if ( 0 < $id ) {
					$found[ $imports ? 1 : 0 ]['recipes'][ $id ] = $id;
				}
			}
		}

		$watched = array();
		foreach ( $found as $group ) {
			$ids = array_values( $group['recipes'] ?? array() );
			sort( $ids, SORT_NUMERIC );

			$target = array(
				'portal'  => $portal,
				'imports' => $group['imports'],
			);

			$watched[ self::client_target_key( $portal, $group['imports'] ) ] = array(
				'portal'  => $portal,
				'events'  => array( 'contact.creation' ),
				'imports' => $group['imports'],
				'recipes' => $ids,
				'refused' => '' !== $portal && ! $this->takes( $this->target( $target ) ),
			);
		}

		$records = $this->records( $events );
		if ( null !== $records ) {
			$target = array(
				'portal'  => $portal,
				'events'  => $records['events'],
				'imports' => null,
			);

			$watched[ self::records_target_key( $portal ) ] = $target + array(
				'recipes' => $records['recipes'],
				'refused' => '' !== $portal && ! $this->takes( $this->target( $target ) ),
			);
		}

		$most = HubSpot_Timed_Watch::most_properties( $this->capabilities );
		foreach ( ( new HubSpot_Timed_Targets( $most ) )->watched( $portal, $events ) as $key => $timed ) {
			$timed['refused'] = $timed['refused'] || ( '' !== $portal && ! $this->takes( $this->target( $timed ) ) );
			$watched[ $key ]  = $timed;
		}
		ksort( $watched, SORT_STRING );

		return $this->within_limits( $watched );
	}

	/**
	 * The targets that would be sent kept to the listed trigger limits, in key order: each one past them is marked
	 * `over_limit` and `past_limits`, and the line that says why is kept for build()'s log.
	 *
	 * @param array<string, array> $watched The watched targets, in key order.
	 *
	 * @return array<string, array>
	 */
	private function within_limits( array $watched ) {
		$sent = array();
		foreach ( $watched as $entry ) {
			if ( '' === self::left_out_because( $entry ) ) {
				$sent[] = $this->target( $entry );
			}
		}

		$set               = ( new Trigger_Target_Limits( 'hubspot', $this->capabilities ) )->keep( $sent, 'HubSpot' );
		$this->limit_lines = $set['left_out'];
		foreach ( $set['over_limit'] as $key ) {
			$watched[ $key ]['over_limit']  = true;
			$watched[ $key ]['past_limits'] = true;
		}

		return $watched;
	}

	/**
	 * A target's key: `hubspot1-` and 40 hex of the SHA-256 of the portal and whether imports are let through. Two
	 * targets of one portal need different configurations, and these differ in exactly that.
	 *
	 * @param string $portal  The HubSpot portal's id.
	 * @param bool   $imports Whether a contact an import made fires the trigger.
	 *
	 * @return string
	 */
	public static function client_target_key( $portal, $imports ) {
		return 'hubspot1-' . substr( hash( 'sha256', (string) $portal . '|' . ( $imports ? '1' : '0' ) ), 0, 40 );
	}

	/**
	 * The key of the target of every event but `contact.creation`: `hubspot1-` and 40 hex of the SHA-256 of the portal
	 * and `records`. One key a portal, so its events are edited in place.
	 *
	 * @param string $portal The HubSpot portal's id.
	 *
	 * @return string
	 */
	public static function records_target_key( $portal ) {
		return 'hubspot1-' . substr( hash( 'sha256', (string) $portal . '|records' ), 0, 40 );
	}

	/**
	 * What the live triggers of every other event ask of the portal: the events, in byte order, and the recipes. Null
	 * when none is live. These triggers have no field: every trigger in a live recipe watches.
	 *
	 * @param array<string, array[]> $events The recipes of each trigger, by its event.
	 *
	 * @return array{events: string[], recipes: int[]}|null
	 */
	private function records( array $events ) {
		$watched = array();
		$ids     = array();

		foreach ( array_keys( HubSpot_Trigger_Events::record_triggers() ) as $event ) {
			foreach ( (array) ( $events[ $event ] ?? array() ) as $recipe ) {
				if ( array() === (array) ( $recipe['triggers'] ?? array() ) ) {
					continue;
				}
				$watched[ $event ] = $event;

				$id = absint( $recipe['ID'] ?? 0 );
				if ( 0 < $id ) {
					$ids[ $id ] = $id;
				}
			}
		}

		if ( array() === $watched ) {
			return null;
		}

		$events = array_values( $watched );
		sort( $events, SORT_STRING );
		$ids = array_values( $ids );
		sort( $ids, SORT_NUMERIC );

		return array(
			'events'  => $events,
			'recipes' => $ids,
		);
	}

	/**
	 * Whether a trigger lets a contact an import made fire it.
	 *
	 * @param mixed $trigger The trigger, with its saved fields.
	 *
	 * @return bool
	 */
	public static function lets_imports_through( $trigger ) {
		$meta = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();

		return is_scalar( $meta['HUBSPOT_IMPORTED_CONTACTS'] ?? null ) && filter_var( $meta['HUBSPOT_IMPORTED_CONTACTS'], FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Every live recipe that holds the trigger.
	 *
	 * @return array[]
	 */
	private function live_recipes() {
		return (array) ( $this->live )();
	}

	/**
	 * Every live recipe of every other trigger, by its event.
	 *
	 * @return array<string, array[]>
	 */
	private function event_recipes() {
		return (array) ( $this->events )();
	}

	/**
	 * One watched target, as the platform takes it: the import choice only on the new contacts target.
	 *
	 * @param array $watched The watched target.
	 *
	 * @return array
	 */
	private function target( array $watched ) {
		if ( isset( $watched['member'] ) ) {
			return HubSpot_Timed_Targets::target( $watched );
		}
		if ( null === $watched['imports'] ) {
			return array(
				'client_target_key' => self::records_target_key( $watched['portal'] ),
				'event_types'       => $watched['events'],
				'configuration'     => array(
					'schema_version' => 1,
					'hubspot_id'     => $watched['portal'],
				),
			);
		}

		return array(
			'client_target_key' => self::client_target_key( $watched['portal'], $watched['imports'] ),
			'event_types'       => array( 'contact.creation' ),
			'configuration'     => array(
				'schema_version'    => 1,
				'hubspot_id'        => $watched['portal'],
				'imported_contacts' => $watched['imports'],
			),
		);
	}

	/**
	 * Whether the platform's shape takes the target.
	 *
	 * @param array $target The target.
	 *
	 * @return bool
	 */
	private function takes( array $target ) {
		try {
			Trigger_Intent_Snapshot::canonical_targets( array( $target ) );
		} catch ( \InvalidArgumentException $refusal ) {
			return false;
		}

		return true;
	}
}
