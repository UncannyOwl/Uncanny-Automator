<?php

namespace Uncanny_Automator\Integrations\Aweber;

/**
 * The tokens of AWeber's subscriber triggers, from the event the platform
 * delivers (`{schema_version: 1, events: [event]}`; Automator-Platform
 * `app/Integrations/AWeber/Triggers/AWeberEventBody.php`): AWeber's snapshot
 * of the subscriber. The uuids are AWeber's (a webhook names a list by its
 * uuid, never by the integer id the actions take). Every member is always
 * present, the empty string where AWeber gave none. An unsubscribe adds two
 * more, last: `unsubscribed_at` and `unsubscribe_method`.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class Aweber_Event_Tokens {

	/**
	 * The trigger's tokens.
	 *
	 * @return array
	 */
	public static function define_tokens() {
		$tokens = array(
			'EVENT_TYPE'          => array( esc_html_x( 'Event type', 'AWeber', 'uncanny-automator' ), 'text' ),
			'SUBSCRIBER_EMAIL'    => array( esc_html_x( 'Subscriber email', 'AWeber', 'uncanny-automator' ), 'email' ),
			'SUBSCRIBER_NAME'     => array( esc_html_x( 'Subscriber name', 'AWeber', 'uncanny-automator' ), 'text' ),
			'SUBSCRIBER_ID'       => array( esc_html_x( 'Subscriber ID', 'AWeber', 'uncanny-automator' ), 'text' ),
			'SUBSCRIBER_STATUS'   => array( esc_html_x( 'Subscriber status', 'AWeber', 'uncanny-automator' ), 'text' ),
			'LIST_ID'             => array( esc_html_x( 'List ID', 'AWeber', 'uncanny-automator' ), 'text' ),
			'ACCOUNT_ID'          => array( esc_html_x( 'Account ID', 'AWeber', 'uncanny-automator' ), 'text' ),
			'TAGS'                => array( esc_html_x( 'Tags', 'AWeber', 'uncanny-automator' ), 'text' ),
			'CUSTOM_FIELDS'       => array( esc_html_x( 'Custom fields', 'AWeber', 'uncanny-automator' ), 'text' ),
			'SUBSCRIBED_AT'       => array( esc_html_x( 'Subscribed at', 'AWeber', 'uncanny-automator' ), 'text' ),
			'SIGNUP_IP'           => array( esc_html_x( 'Sign-up IP address', 'AWeber', 'uncanny-automator' ), 'text' ),
			'SUBSCRIPTION_METHOD' => array( esc_html_x( 'Subscription method', 'AWeber', 'uncanny-automator' ), 'text' ),
			'OCCURRED_AT'         => array( esc_html_x( 'Date', 'AWeber', 'uncanny-automator' ), 'text' ),
		);

		return self::defined( $tokens );
	}

	/**
	 * The unsubscribe trigger's two tokens, beside define_tokens().
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public static function define_unsubscribe_tokens() {
		return self::defined(
			array(
				'UNSUBSCRIBED_AT'    => array( esc_html_x( 'Unsubscribed at', 'AWeber', 'uncanny-automator' ), 'text' ),
				'UNSUBSCRIBE_METHOD' => array( esc_html_x( 'Unsubscribe method', 'AWeber', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * The unsubscribe trigger's two tokens' values: AWeber's method as it names it (`unsubscribe link`,
	 * `customer cp`, `undeliverable`, `api: unsubscribe`, `api: move`), '' where it gives none.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed  $event           The event the fanout passed.
	 * @param string $unsubscribed_at When the subscriber unsubscribed, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_unsubscribe_tokens( $event, $unsubscribed_at ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'UNSUBSCRIBED_AT'    => (string) $unsubscribed_at,
			'UNSUBSCRIBE_METHOD' => self::text( $event, 'unsubscribe_method' ),
		);
	}

	/**
	 * Tokens in the trigger's shape.
	 *
	 * @param array $tokens Token id => array( name, type ).
	 *
	 * @return array
	 */
	private static function defined( array $tokens ) {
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
	 * The tokens' values.
	 *
	 * @param mixed  $event         The event the fanout passed.
	 * @param string $occurred_at   The event's time, as the site shows it.
	 * @param string $subscribed_at When the subscriber subscribed, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_tokens( $event, $occurred_at, $subscribed_at ) {
		$event = is_array( $event ) ? $event : array();
		$tags  = is_array( $event['tags'] ?? null ) ? array_filter( $event['tags'], 'is_string' ) : array();

		return array(
			'EVENT_TYPE'          => self::text( $event, 'event_type' ),
			'SUBSCRIBER_EMAIL'    => self::text( $event, 'email' ),
			'SUBSCRIBER_NAME'     => self::text( $event, 'name' ),
			'SUBSCRIBER_ID'       => self::text( $event, 'subscriber_id' ),
			'SUBSCRIBER_STATUS'   => self::text( $event, 'status' ),
			'LIST_ID'             => self::text( $event, 'list_id' ),
			'ACCOUNT_ID'          => self::text( $event, 'account_id' ),
			'TAGS'                => implode( ', ', $tags ),
			'CUSTOM_FIELDS'       => self::custom_fields( $event['custom_fields'] ?? null ),
			'SUBSCRIBED_AT'       => (string) $subscribed_at,
			'SIGNUP_IP'           => self::text( $event, 'signup_ip' ),
			'SUBSCRIPTION_METHOD' => self::text( $event, 'subscription_method' ),
			'OCCURRED_AT'         => (string) $occurred_at,
		);
	}

	/**
	 * A text value; '' when it is missing or not text.
	 *
	 * @param array  $values The values.
	 * @param string $key    The key.
	 *
	 * @return string
	 */
	private static function text( array $values, $key ) {
		return is_string( $values[ $key ] ?? null ) ? $values[ $key ] : '';
	}

	/**
	 * Every custom field that holds a value, each "name: value", joined with ", ".
	 *
	 * @param mixed $fields The fields, by name.
	 *
	 * @return string
	 */
	private static function custom_fields( $fields ) {
		$lines = array();
		foreach ( is_array( $fields ) ? $fields : array() as $name => $value ) {
			if ( is_string( $name ) && is_string( $value ) && '' !== $value ) {
				$lines[] = $name . ': ' . $value;
			}
		}

		return implode( ', ', $lines );
	}
}
