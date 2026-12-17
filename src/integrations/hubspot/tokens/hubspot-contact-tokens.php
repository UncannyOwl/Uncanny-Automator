<?php

namespace Uncanny_Automator\Integrations\HubSpot;

/**
 * The tokens of HubSpot's contact-created trigger: the `contact.creation` tokens
 * of HubSpot_Record_Tokens (the contact's id, the portal, the time, the change
 * source, a few of the contact's usual properties and every property that holds
 * a value).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class HubSpot_Contact_Tokens {

	/**
	 * The trigger's tokens.
	 *
	 * @return array
	 */
	public static function define_tokens() {
		return HubSpot_Record_Tokens::define_tokens( 'contact.creation' );
	}

	/**
	 * The tokens' values.
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_tokens( $event, $occurred_at ) {
		return HubSpot_Record_Tokens::hydrate_tokens( 'contact.creation', $event, $occurred_at );
	}
}
