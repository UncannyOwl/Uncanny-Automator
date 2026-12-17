<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;

/**
 * What a HubSpot trigger found by a timed read watches (Automator-Platform
 * `app/Integrations/HubSpot/README.md`, "Records updated and forms submitted",
 * and `PlatformHubSpotTargetConfiguration` in `docs/openapi-platform.yaml`):
 *
 * - "A contact's, company's or deal's property is updated": the properties its
 *   field names, HubSpot's internal names, each `^[a-z][a-z0-9_]{0,99}$`, sent
 *   sorted without repeats as the target's `{object}_properties`. A target lists
 *   at least one and never every property; the most it lists is the listing's
 *   `properties_per_target` ({@see Capability_Discovery::trigger_limit()}), never
 *   a copy kept here;
 * - "A form is submitted": the form its field names, by its GUID, sent in lower
 *   case as the target's `form_id`.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Timed_Watch {

	/** A HubSpot property's internal name, as the platform takes it. */
	const PROPERTY_PATTERN = '/^[a-z][a-z0-9_]{0,99}$/';

	/** A HubSpot form's id: a GUID, in either case. */
	const FORM_ID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * Each updated event's field (the trigger's meta) and the target member it fills.
	 *
	 * @return array<string, array{0: string, 1: string}> By event: the option code, the configuration member.
	 */
	public static function updated_members() {
		return array(
			'company.updated' => array( 'HUBSPOT_COMPANY_PROPERTIES', 'company_properties' ),
			'contact.updated' => array( 'HUBSPOT_CONTACT_PROPERTIES', 'contact_properties' ),
			'deal.updated'    => array( 'HUBSPOT_DEAL_PROPERTIES', 'deal_properties' ),
		);
	}

	/**
	 * The properties an updated trigger watches: its field's names in byte order, each once, and whether any it names
	 * is not a property name the platform takes. An empty list watches nothing.
	 *
	 * @param string $event_type The trigger's event, such as `deal.updated`.
	 * @param mixed  $trigger    The trigger, with its saved fields.
	 *
	 * @return array{names: string[], invalid: bool}
	 */
	public static function properties_of( $event_type, $trigger ) {
		$member = self::updated_members()[ $event_type ] ?? null;
		$meta   = is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();

		return self::properties( null === $member ? null : ( $meta[ $member[0] ] ?? null ) );
	}

	/**
	 * Property names from a field's saved value: a picker's list (an array, or its JSON), or names typed and
	 * separated by commas or spaces.
	 *
	 * @param mixed $value The saved value.
	 *
	 * @return array{names: string[], invalid: bool}
	 */
	public static function properties( $value ) {
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : preg_split( '/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY );
		}

		$names   = array();
		$invalid = false;
		foreach ( is_array( $value ) ? $value : array() as $name ) {
			$name = is_string( $name ) ? trim( $name ) : '';
			if ( 1 !== preg_match( self::PROPERTY_PATTERN, $name ) ) {
				$invalid = true;
				continue;
			}
			$names[ $name ] = $name;
		}

		$names = array_values( $names );
		sort( $names, SORT_STRING );

		return array(
			'names'   => $names,
			'invalid' => $invalid,
		);
	}

	/**
	 * The form a form trigger watches, in lower case; '' when its field names no form id.
	 *
	 * @param mixed $trigger The trigger, with its saved fields.
	 *
	 * @return string
	 */
	public static function form_of( $trigger ) {
		$meta = is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();

		return self::form_id( $meta['HUBSPOT_FORM'] ?? null );
	}

	/**
	 * A form id in lower case; '' when it is not one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public static function form_id( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';

		return 1 === preg_match( self::FORM_ID_PATTERN, $value ) ? strtolower( $value ) : '';
	}

	/**
	 * The most properties one target lists, as the platform's listing states it for HubSpot; null while it states none.
	 *
	 * @param Capability_Discovery|null $capabilities The listing; the cached one by default.
	 *
	 * @return int|null
	 */
	public static function most_properties( ?Capability_Discovery $capabilities = null ) {
		return ( $capabilities ?? new Capability_Discovery() )->trigger_limit( 'hubspot', 'properties_per_target' );
	}
}
