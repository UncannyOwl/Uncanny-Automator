<?php

namespace Uncanny_Automator\Integrations\Drip;

/**
 * The checks a Drip trigger's own field makes against the event: the platform
 * delivers every event of a watched account, and a filter on a value the body
 * carries (a campaign, a field, a link, a custom event) is the site's
 * (Automator-Platform `c0ee85f6a`, `app/Integrations/Drip/Triggers/README.md`,
 * "The target a site saves").
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Drip_Event_Filters {

	/**
	 * Whether the event's value is the one picked or typed into the field; "Any" (-1) matches every value, an event
	 * with no value matches nothing.
	 *
	 * @param mixed  $trigger     The trigger.
	 * @param string $code        The field.
	 * @param mixed  $value       The event's value.
	 * @param bool   $ignore_case Whether case is ignored.
	 *
	 * @return bool
	 */
	public static function picked( $trigger, $code, $value, $ignore_case = false ) {
		$wanted = self::meta( $trigger, $code );
		// A value typed into the field is saved beside it; the field itself holds the custom-value marker.
		if ( 'automator_custom_value' === $wanted ) {
			$wanted = self::meta( $trigger, $code . '_custom' );
		}
		$value = is_string( $value ) ? trim( $value ) : '';

		if ( '' === $value || '' === $wanted ) {
			return false;
		}

		if ( '-1' === $wanted ) {
			return true;
		}

		return $ignore_case ? 0 === strcasecmp( $wanted, $value ) : $wanted === $value;
	}

	/**
	 * Whether the event's value contains the field's text, ignoring case; an empty field matches every value, an event
	 * with no value matches nothing.
	 *
	 * @param mixed  $trigger The trigger.
	 * @param string $code    The field.
	 * @param mixed  $value   The event's value.
	 *
	 * @return bool
	 */
	public static function contains( $trigger, $code, $value ) {
		$wanted = self::meta( $trigger, $code );
		$value  = is_string( $value ) ? $value : '';

		return '' !== $value && ( '' === $wanted || false !== stripos( $value, $wanted ) );
	}

	/**
	 * Whether the event's value is the field's text, ignoring case; an empty field matches every value, an event with
	 * no value matches nothing.
	 *
	 * @param mixed  $trigger The trigger.
	 * @param string $code    The field.
	 * @param mixed  $value   The event's value.
	 *
	 * @return bool
	 */
	public static function named( $trigger, $code, $value ) {
		$wanted = self::meta( $trigger, $code );
		$value  = is_string( $value ) ? trim( $value ) : '';

		return '' !== $value && ( '' === $wanted || self::lower( $wanted ) === self::lower( $value ) );
	}

	/**
	 * Text case-folded, every letter (`Événement` and `événement` are one name, as `Σ` and `ς` are). WordPress doesn't
	 * polyfill mbstring's case functions, so a host without mbstring folds ASCII letters only, as core's template search
	 * does (Template_Usage_Service::record_search()).
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private static function lower( $text ) {
		return function_exists( 'mb_convert_case' ) ? mb_convert_case( $text, MB_CASE_FOLD, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * A saved field of the trigger, trimmed; '' when it is missing or not text.
	 *
	 * @param mixed  $trigger The trigger.
	 * @param string $code    The field.
	 *
	 * @return string
	 */
	private static function meta( $trigger, $code ) {
		$meta = is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();

		return is_scalar( $meta[ $code ] ?? null ) ? trim( (string) $meta[ $code ] ) : '';
	}
}
