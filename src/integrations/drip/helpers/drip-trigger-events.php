<?php

namespace Uncanny_Automator\Integrations\Drip;

/**
 * The Drip events the platform delivers, each with its trigger and the fields
 * its body carries after the subscriber's (Automator-Platform `c0ee85f6a`,
 * `app/Integrations/Drip/WebhookEvents.php` and
 * `app/Integrations/Drip/Triggers/DripEventBody.php`, `OWN`). Every field is
 * text. A custom event also carries `properties`, an object of strings.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Drip_Trigger_Events {

	/**
	 * The trigger of each event, in byte order.
	 *
	 * @return array<string, string> The trigger's code, by event.
	 */
	public static function triggers() {
		return array(
			'subscriber.applied_tag'                   => 'DRIP_TAG_ADDED',
			'subscriber.became_lead'                   => 'DRIP_SUBSCRIBER_BECAME_LEAD',
			'subscriber.became_non_prospect'           => 'DRIP_SUBSCRIBER_BECAME_NON_PROSPECT',
			'subscriber.bounced'                       => 'DRIP_EMAIL_BOUNCED',
			'subscriber.clicked_email'                 => 'DRIP_EMAIL_LINK_CLICKED',
			'subscriber.clicked_trigger_link'          => 'DRIP_TRIGGER_LINK_CLICKED',
			'subscriber.complained'                    => 'DRIP_EMAIL_MARKED_AS_SPAM',
			'subscriber.completed_campaign'            => 'DRIP_CAMPAIGN_COMPLETED',
			'subscriber.created'                       => 'DRIP_SUBSCRIBER_CREATED',
			'subscriber.deleted'                       => 'DRIP_SUBSCRIBER_DELETED',
			'subscriber.marked_as_deliverable'         => 'DRIP_SUBSCRIBER_MARKED_DELIVERABLE',
			'subscriber.marked_as_undeliverable'       => 'DRIP_SUBSCRIBER_MARKED_UNDELIVERABLE',
			'subscriber.performed_custom_event'        => 'DRIP_CUSTOM_EVENT_PERFORMED',
			'subscriber.reactivated'                   => 'DRIP_SUBSCRIBER_REACTIVATED',
			'subscriber.removed_from_campaign'         => 'DRIP_CAMPAIGN_REMOVED',
			'subscriber.removed_tag'                   => 'DRIP_TAG_REMOVED',
			'subscriber.subscribed_to_campaign'        => 'DRIP_CAMPAIGN_SUBSCRIBED',
			'subscriber.subscribed_to_email_marketing' => 'DRIP_EMAIL_MARKETING_SUBSCRIBED',
			'subscriber.unsubscribed_all'              => 'DRIP_SUBSCRIBER_UNSUBSCRIBED_ALL',
			'subscriber.unsubscribed_from_campaign'    => 'DRIP_CAMPAIGN_UNSUBSCRIBED',
			'subscriber.updated_alias'                 => 'DRIP_ALIAS_UPDATED',
			'subscriber.updated_custom_field'          => 'DRIP_CUSTOM_FIELD_UPDATED',
			'subscriber.updated_email_address'         => 'DRIP_EMAIL_ADDRESS_UPDATED',
			'subscriber.updated_lead_score'            => 'DRIP_LEAD_SCORE_UPDATED',
			'subscriber.updated_lifetime_value'        => 'DRIP_LIFETIME_VALUE_UPDATED',
			'subscriber.updated_time_zone'             => 'DRIP_TIME_ZONE_UPDATED',
			'subscriber.visited_page'                  => 'DRIP_PAGE_VISITED',
		);
	}

	/**
	 * Whether a Drip trigger reads this event.
	 *
	 * @param mixed $event_type The event type.
	 *
	 * @return bool
	 */
	public static function is_trigger_event( $event_type ) {
		return is_string( $event_type ) && isset( self::triggers()[ $event_type ] );
	}

	/**
	 * The fields the event's body carries after the subscriber's, in the platform's order; none for an event no
	 * trigger reads.
	 *
	 * @param mixed $event_type The event type.
	 *
	 * @return string[]
	 */
	public static function own_fields( $event_type ) {
		$campaign     = array( 'campaign_id', 'campaign_name' );
		$field_change = array( 'identifier', 'value', 'previous_value', 'source' );
		$value_change = array( 'value', 'previous_value', 'source' );
		$email        = array( 'delivery_id', 'email_id', 'email_subject' );

		$own = array(
			'subscriber.applied_tag'                => array( 'tag' ),
			'subscriber.became_lead'                => array( 'lead_score' ),
			'subscriber.bounced'                    => $email,
			'subscriber.clicked_email'              => array( 'url', 'email_id', 'delivery_id', 'email_subject' ),
			'subscriber.clicked_trigger_link'       => array( 'url', 'trigger_id', 'source' ),
			'subscriber.complained'                 => $email,
			'subscriber.completed_campaign'         => $campaign,
			'subscriber.marked_as_deliverable'      => array( 'source' ),
			'subscriber.marked_as_undeliverable'    => array( 'source' ),
			'subscriber.performed_custom_event'     => array( 'action', 'properties' ),
			'subscriber.removed_from_campaign'      => $campaign,
			'subscriber.removed_tag'                => array( 'tag' ),
			'subscriber.subscribed_to_campaign'     => $campaign,
			'subscriber.unsubscribed_from_campaign' => $campaign,
			'subscriber.updated_alias'              => $field_change,
			'subscriber.updated_custom_field'       => $field_change,
			'subscriber.updated_email_address'      => $value_change,
			'subscriber.updated_lead_score'         => array( 'lead_score', 'previous_lead_score' ),
			'subscriber.updated_lifetime_value'     => $value_change,
			'subscriber.updated_time_zone'          => $value_change,
			'subscriber.visited_page'               => array( 'url' ),
		);

		return is_string( $event_type ) ? ( $own[ $event_type ] ?? array() ) : array();
	}
}
