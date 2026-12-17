<?php

namespace Uncanny_Automator\Integrations\HubSpot;

/**
 * The targets of HubSpot's triggers found by a timed read (Automator-Platform
 * `app/Integrations/HubSpot/README.md`, "Records updated and forms submitted"):
 * a target names a member past `hubspot_id` exactly with the one event that
 * reads it.
 *
 * - An updated trigger's target is `{schema_version: 1, hubspot_id, {object}_properties}`
 *   with its object's `.updated` alone: one target for each set of properties
 *   the live triggers watch, since the platform treats the whole configuration
 *   as the target, so two recipes watching the same properties share one.
 * - A form trigger's target is `{schema_version: 1, hubspot_id, form_id}` with
 *   `form.submitted` alone: one target a form.
 *
 * A trigger whose field names no valid property or form is never sent: the
 * platform would refuse the whole set. A set of more properties than the
 * listing's `properties_per_target` is not sent either, and while the listing
 * states no figure no updated target is sent, since an undeclared capability is
 * never assumed and the platform offers no target of every property.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Timed_Targets {

	/**
	 * The most properties one target lists, as the listing states it; null while it states none.
	 *
	 * @var int|null
	 */
	private $most;

	/**
	 * @param int|null $most_properties The listing's `properties_per_target`; null while it states none.
	 */
	public function __construct( $most_properties ) {
		$this->most = $most_properties;
	}

	/**
	 * What these recipes' timed triggers watch, by target key: the portal, the event, the target's kind and member and
	 * what it names, the recipes, and why it would not be sent (`invalid`: the field names nothing the platform takes;
	 * `too_many`: more properties than the listed figure; `over_limit`: no figure is listed yet).
	 *
	 * @param string                 $portal The connection's portal; '' while unknown.
	 * @param array<string, array[]> $events The live recipes of each trigger, by its event.
	 *
	 * @return array<string, array>
	 */
	public function watched( $portal, array $events ) {
		$watched = array();

		foreach ( HubSpot_Timed_Watch::updated_members() as $event => $member ) {
			foreach ( self::triggers( $events[ $event ] ?? array() ) as $found ) {
				$read = HubSpot_Timed_Watch::properties_of( $event, $found['trigger'] );
				$this->add( $watched, $portal, $event, $member[1], $read['names'], $read['invalid'] || array() === $read['names'], $found );
			}
		}

		foreach ( self::triggers( $events['form.submitted'] ?? array() ) as $found ) {
			$form = HubSpot_Timed_Watch::form_of( $found['trigger'] );
			$this->add( $watched, $portal, 'form.submitted', 'form_id', $form, '' === $form, $found );
		}

		return $watched;
	}

	/**
	 * One watched timed target, as the platform takes it.
	 *
	 * @param array $watched The watched target.
	 *
	 * @return array
	 */
	public static function target( array $watched ) {
		return array(
			'client_target_key' => self::key( $watched['portal'], $watched['member'], $watched['value'] ),
			'event_types'       => $watched['events'],
			'configuration'     => array(
				'schema_version'   => 1,
				'hubspot_id'       => $watched['portal'],
				$watched['member'] => $watched['value'],
			),
		);
	}

	/**
	 * A timed target's key: `hubspot1-` and 40 hex of the SHA-256 of the portal, the member and what it names (the
	 * properties joined with commas, or the form). Its configuration differs from every other target's in exactly that.
	 *
	 * @param string          $portal The HubSpot portal's id.
	 * @param string          $member The configuration member, such as `deal_properties` or `form_id`.
	 * @param string[]|string $value  The properties, sorted, or the form's id in lower case.
	 *
	 * @return string
	 */
	public static function key( $portal, $member, $value ) {
		return 'hubspot1-' . substr( hash( 'sha256', (string) $portal . '|' . $member . '|' . ( is_array( $value ) ? implode( ',', $value ) : (string) $value ) ), 0, 40 );
	}

	/**
	 * The target's kind, as the platform names its source: `contact_updates`, `company_updates`, `deal_updates` or
	 * `forms`.
	 *
	 * @param string $event The event.
	 *
	 * @return string
	 */
	public static function kind_of( $event ) {
		return 'form.submitted' === $event ? 'forms' : strstr( $event, '.', true ) . '_updates';
	}

	/**
	 * Add one trigger's target, or its recipe to the target of the same configuration.
	 *
	 * @param array           $watched The targets so far.
	 * @param string          $portal  The portal.
	 * @param string          $event   The event.
	 * @param string          $member  The configuration member.
	 * @param string[]|string $value   What the trigger names.
	 * @param bool            $invalid Whether it names nothing the platform takes.
	 * @param array           $found   The trigger and its recipe.
	 *
	 * @return void
	 */
	private function add( array &$watched, $portal, $event, $member, $value, $invalid, array $found ) {
		// A trigger that names nothing valid has a target of its own, so the page can point at it.
		$key = $invalid ? self::key( $portal, $member, 'invalid|' . $found['trigger_id'] ) : self::key( $portal, $member, $value );

		if ( ! isset( $watched[ $key ] ) ) {
			$too_many        = ! $invalid && is_array( $value ) && null !== $this->most && $this->most < count( $value );
			$watched[ $key ] = array(
				'portal'     => $portal,
				'events'     => array( $event ),
				'imports'    => null,
				'kind'       => self::kind_of( $event ),
				'member'     => $member,
				'value'      => $value,
				'recipes'    => array(),
				'invalid'    => $invalid,
				'too_many'   => $too_many,
				'most'       => $this->most,
				'refused'    => $invalid || $too_many,
				'over_limit' => ! $invalid && is_array( $value ) && null === $this->most,
			);
		}

		if ( 0 < $found['recipe'] && ! in_array( $found['recipe'], $watched[ $key ]['recipes'], true ) ) {
			$watched[ $key ]['recipes'][] = $found['recipe'];
			sort( $watched[ $key ]['recipes'], SORT_NUMERIC );
		}
	}

	/**
	 * Every trigger of these recipes, with its recipe's id and its own.
	 *
	 * @param mixed $recipes The live recipes of one trigger, as the trigger index gives them.
	 *
	 * @return array<int, array{trigger: array, recipe: int, trigger_id: int}>
	 */
	private static function triggers( $recipes ) {
		$found = array();
		foreach ( (array) $recipes as $recipe ) {
			// The index lists a recipe with the triggers that match the code, so each one is ours.
			foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
				$found[] = array(
					'trigger'    => is_array( $trigger ) ? $trigger : array(),
					'recipe'     => absint( $recipe['ID'] ?? 0 ),
					'trigger_id' => absint( is_array( $trigger ) ? ( $trigger['ID'] ?? 0 ) : 0 ),
				);
			}
		}

		return $found;
	}
}
