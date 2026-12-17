<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

/**
 * The five Constant Contact events the platform delivers, and the trigger that
 * runs for each (Automator-Platform `app/Integrations/ConstantContact/WebhookEvents.php`).
 * The platform finds each one by polling the account; one target of the account
 * names the events its live triggers use. The list filter narrows the three
 * contact events; a new list and a sent campaign name no contact, so the platform
 * delivers them whatever the target's lists.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Constant_Contact_Trigger_Events {

	/**
	 * The trigger of each event, in byte order of the event.
	 *
	 * @return array<string, string> The trigger's code, by event.
	 */
	public static function triggers() {
		return array(
			'campaign.sent'        => 'CONSTANT_CONTACT_CAMPAIGN_SENT',
			'contact.created'      => 'CONSTANT_CONTACT_CONTACT_CREATED',
			'contact.unsubscribed' => 'CONSTANT_CONTACT_CONTACT_UNSUBSCRIBED',
			'contact.updated'      => 'CONSTANT_CONTACT_CONTACT_UPDATED',
			'list.created'         => 'CONSTANT_CONTACT_LIST_CREATED',
		);
	}

	/**
	 * Whether the event is about a contact, so its trigger has a List field and the target's lists narrow it.
	 *
	 * @param mixed $event_type The event type.
	 *
	 * @return bool
	 */
	public static function is_contact_event( $event_type ) {
		return in_array( $event_type, array( 'contact.created', 'contact.unsubscribed', 'contact.updated' ), true );
	}
}
