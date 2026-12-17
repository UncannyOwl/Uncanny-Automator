<?php

namespace Uncanny_Automator\Integrations\Drip;

/**
 * The tokens of Drip's triggers, from the event the platform delivers
 * (`{schema_version: 1, events: [event]}`; Automator-Platform `c0ee85f6a`,
 * `app/Integrations/Drip/Triggers/DripEventBody.php`). Every field is text:
 * the platform writes Drip's numbers as text, `subscriber_tags` as a list of
 * strings, and `subscriber_custom_fields` and a custom event's `properties`
 * as objects of strings.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class Drip_Event_Tokens {

	/**
	 * The tokens every Drip trigger has.
	 *
	 * @return array
	 */
	public static function define_common_tokens() {
		return self::tokens( self::common() );
	}

	/**
	 * The tag trigger's tokens: the common set and the tag.
	 *
	 * @return array
	 */
	public static function define_tag_tokens() {
		return self::define_event_tokens( 'subscriber.applied_tag' );
	}

	/**
	 * The click trigger's tokens: the common set and the click's.
	 *
	 * @return array
	 */
	public static function define_click_tokens() {
		return self::define_event_tokens( 'subscriber.clicked_email' );
	}

	/**
	 * An event's tokens: the common set, then one for each field its body carries after the subscriber's.
	 *
	 * @since 8.3.0
	 *
	 * @param string $event_type The event type.
	 *
	 * @return array
	 */
	public static function define_event_tokens( $event_type ) {
		return self::tokens( array_merge( self::common(), self::own( $event_type ) ) );
	}

	/**
	 * The common tokens' values.
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_common_tokens( $event, $occurred_at ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'SUBSCRIBER_ID'            => self::text( $event, 'subscriber_id' ),
			'SUBSCRIBER_EMAIL'         => self::text( $event, 'subscriber_email' ),
			'SUBSCRIBER_STATUS'        => self::text( $event, 'subscriber_status' ),
			'SUBSCRIBER_USER_ID'       => self::text( $event, 'subscriber_user_id' ),
			'SUBSCRIBER_TAGS'          => self::tags( $event['subscriber_tags'] ?? null ),
			'SUBSCRIBER_CUSTOM_FIELDS' => self::custom_fields( $event['subscriber_custom_fields'] ?? null ),
			'ACCOUNT_ID'               => self::text( $event, 'account_id' ),
			'OCCURRED_AT'              => (string) $occurred_at,
		);
	}

	/**
	 * The tag trigger's values.
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_tag_tokens( $event, $occurred_at ) {
		return self::hydrate_event_tokens( 'subscriber.applied_tag', $event, $occurred_at );
	}

	/**
	 * The click trigger's values.
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_click_tokens( $event, $occurred_at ) {
		return self::hydrate_event_tokens( 'subscriber.clicked_email', $event, $occurred_at );
	}

	/**
	 * An event's values: the common set, then each field its body carries after the subscriber's; '' for a field the
	 * event lacks.
	 *
	 * @since 8.3.0
	 *
	 * @param string $event_type  The event type.
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_event_tokens( $event_type, $event, $occurred_at ) {
		$event  = is_array( $event ) ? $event : array();
		$values = self::hydrate_common_tokens( $event, $occurred_at );
		$ids    = self::token_ids();

		foreach ( Drip_Trigger_Events::own_fields( $event_type ) as $field ) {
			$values[ $ids[ $field ] ] = 'properties' === $field ? self::custom_fields( $event['properties'] ?? null ) : self::text( $event, $field );
		}

		return $values;
	}

	/**
	 * The common tokens, by id: name and type.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function common() {
		return array(
			'SUBSCRIBER_ID'            => array( esc_html_x( 'Subscriber ID', 'Drip', 'uncanny-automator' ), 'text' ),
			'SUBSCRIBER_EMAIL'         => array( esc_html_x( 'Subscriber email', 'Drip', 'uncanny-automator' ), 'email' ),
			'SUBSCRIBER_STATUS'        => array( esc_html_x( 'Subscriber status', 'Drip', 'uncanny-automator' ), 'text' ),
			'SUBSCRIBER_USER_ID'       => array( esc_html_x( 'Subscriber user ID', 'Drip', 'uncanny-automator' ), 'text' ),
			'SUBSCRIBER_TAGS'          => array( esc_html_x( 'Subscriber tags', 'Drip', 'uncanny-automator' ), 'text' ),
			'SUBSCRIBER_CUSTOM_FIELDS' => array( esc_html_x( 'Custom fields', 'Drip', 'uncanny-automator' ), 'text' ),
			'ACCOUNT_ID'               => array( esc_html_x( 'Drip account ID', 'Drip', 'uncanny-automator' ), 'text' ),
			'OCCURRED_AT'              => array( esc_html_x( 'Date', 'Drip', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * The token of each field an event's body may carry after the subscriber's.
	 *
	 * @return array<string, string> The token's id, by field.
	 */
	private static function token_ids() {
		return array(
			'tag'                 => 'TAG',
			'url'                 => 'URL',
			'email_id'            => 'EMAIL_ID',
			'delivery_id'         => 'DELIVERY_ID',
			'email_subject'       => 'EMAIL_SUBJECT',
			'source'              => 'SOURCE',
			'campaign_id'         => 'CAMPAIGN_ID',
			'campaign_name'       => 'CAMPAIGN_NAME',
			'identifier'          => 'FIELD',
			'value'               => 'VALUE',
			'previous_value'      => 'PREVIOUS_VALUE',
			'trigger_id'          => 'TRIGGER_LINK_ID',
			'lead_score'          => 'LEAD_SCORE',
			'previous_lead_score' => 'PREVIOUS_LEAD_SCORE',
			'action'              => 'EVENT_NAME',
			'properties'          => 'EVENT_PROPERTIES',
		);
	}

	/**
	 * The tokens of the fields an event's body carries after the subscriber's, by id: name and type. A field's name
	 * says what it holds in this event (the new email address, the page's URL).
	 *
	 * @param string $event_type The event type.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function own( $event_type ) {
		$names = array(
			'tag'                 => array( esc_html_x( 'Tag', 'Drip', 'uncanny-automator' ), 'text' ),
			'url'                 => array( esc_html_x( 'Link', 'Drip', 'uncanny-automator' ), 'url' ),
			'email_id'            => array( esc_html_x( 'Email ID', 'Drip', 'uncanny-automator' ), 'text' ),
			'delivery_id'         => array( esc_html_x( 'Delivery ID', 'Drip', 'uncanny-automator' ), 'text' ),
			'email_subject'       => array( esc_html_x( 'Email subject', 'Drip', 'uncanny-automator' ), 'text' ),
			'source'              => array( esc_html_x( 'Source', 'Drip', 'uncanny-automator' ), 'text' ),
			'campaign_id'         => array( esc_html_x( 'Campaign ID', 'Drip', 'uncanny-automator' ), 'text' ),
			'campaign_name'       => array( esc_html_x( 'Campaign', 'Drip', 'uncanny-automator' ), 'text' ),
			'identifier'          => array( esc_html_x( 'Field', 'Drip', 'uncanny-automator' ), 'text' ),
			'value'               => array( esc_html_x( 'New value', 'Drip', 'uncanny-automator' ), 'text' ),
			'previous_value'      => array( esc_html_x( 'Previous value', 'Drip', 'uncanny-automator' ), 'text' ),
			'trigger_id'          => array( esc_html_x( 'Trigger link ID', 'Drip', 'uncanny-automator' ), 'text' ),
			'lead_score'          => array( esc_html_x( 'Lead score', 'Drip', 'uncanny-automator' ), 'text' ),
			'previous_lead_score' => array( esc_html_x( 'Previous lead score', 'Drip', 'uncanny-automator' ), 'text' ),
			'action'              => array( esc_html_x( 'Event name', 'Drip', 'uncanny-automator' ), 'text' ),
			'properties'          => array( esc_html_x( 'Event properties', 'Drip', 'uncanny-automator' ), 'text' ),
		);

		switch ( $event_type ) {
			case 'subscriber.visited_page':
				$names['url'] = array( esc_html_x( 'Page URL', 'Drip', 'uncanny-automator' ), 'url' );
				break;
			case 'subscriber.updated_alias':
				$names['identifier'] = array( esc_html_x( 'Alias', 'Drip', 'uncanny-automator' ), 'text' );
				break;
			case 'subscriber.updated_email_address':
				$names['value']          = array( esc_html_x( 'New email address', 'Drip', 'uncanny-automator' ), 'email' );
				$names['previous_value'] = array( esc_html_x( 'Previous email address', 'Drip', 'uncanny-automator' ), 'email' );
				break;
			case 'subscriber.updated_lifetime_value':
				$names['value']          = array( esc_html_x( 'New lifetime value', 'Drip', 'uncanny-automator' ), 'text' );
				$names['previous_value'] = array( esc_html_x( 'Previous lifetime value', 'Drip', 'uncanny-automator' ), 'text' );
				break;
			case 'subscriber.updated_time_zone':
				$names['value']          = array( esc_html_x( 'New time zone', 'Drip', 'uncanny-automator' ), 'text' );
				$names['previous_value'] = array( esc_html_x( 'Previous time zone', 'Drip', 'uncanny-automator' ), 'text' );
				break;
		}

		$ids    = self::token_ids();
		$tokens = array();
		foreach ( Drip_Trigger_Events::own_fields( $event_type ) as $field ) {
			$tokens[ $ids[ $field ] ] = $names[ $field ];
		}

		return $tokens;
	}

	/**
	 * Tokens as a trigger defines them.
	 *
	 * @param array<string, array{0: string, 1: string}> $tokens Name and type, by id.
	 *
	 * @return array
	 */
	private static function tokens( array $tokens ) {
		$defined = array();
		foreach ( $tokens as $id => $token ) {
			$defined[] = array(
				'tokenId'   => $id,
				'tokenName' => $token[0],
				'tokenType' => $token[1],
			);
		}

		return $defined;
	}

	/**
	 * The trigger's own field tokens: the Drip account the trigger watches, by the name the site owner picked, then
	 * the trigger's other field values (the tag that was added, the link that was clicked).
	 *
	 * @since 8.3.0
	 *
	 * @param mixed                 $trigger The trigger that completed, with its saved fields.
	 * @param array<string, string> $values  The trigger's other field tokens.
	 *
	 * @return array<string, string>
	 */
	public static function field_tokens( $trigger, array $values ) {
		$meta    = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$account = is_string( $meta['DRIP_ACCOUNT_readable'] ?? null ) ? $meta['DRIP_ACCOUNT_readable'] : '';

		return array_merge( array( 'DRIP_ACCOUNT' => $account ), $values );
	}

	/**
	 * A text field of the event; '' when it is missing or not text.
	 *
	 * @param array  $event The event.
	 * @param string $key   The field.
	 *
	 * @return string
	 */
	private static function text( array $event, $key ) {
		return is_string( $event[ $key ] ?? null ) ? $event[ $key ] : '';
	}

	/**
	 * The subscriber's tags, joined with ", ".
	 *
	 * @param mixed $tags The list.
	 *
	 * @return string
	 */
	private static function tags( $tags ) {
		return is_array( $tags ) ? implode( ', ', array_filter( $tags, 'is_string' ) ) : '';
	}

	/**
	 * The subscriber's custom fields, or a custom event's properties, each "name: value", joined with ", ".
	 *
	 * @param mixed $fields The object, decoded as an array.
	 *
	 * @return string
	 */
	private static function custom_fields( $fields ) {
		$pairs = array();
		foreach ( is_array( $fields ) ? $fields : array() as $name => $value ) {
			if ( is_scalar( $value ) ) {
				$pairs[] = $name . ': ' . $value;
			}
		}

		return implode( ', ', $pairs );
	}
}
