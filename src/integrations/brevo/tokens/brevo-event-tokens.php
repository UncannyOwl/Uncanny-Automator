<?php

namespace Uncanny_Automator\Integrations\Brevo;

/**
 * The tokens of Brevo's triggers, from the event the platform delivers
 * (`{schema_version: 1, events: [event]}`; Automator-Platform
 * `app/Integrations/Brevo/Triggers/BrevoEventBody.php`). Brevo's event names
 * no contact id and no field of the contact: a recipe that needs the contact's
 * name reads it with its own "get contact" call.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class Brevo_Event_Tokens {

	/**
	 * The list trigger's tokens.
	 *
	 * @return array
	 */
	public static function define_list_tokens() {
		return self::defined(
			array(
				'CONTACT_EMAIL' => array( esc_html_x( 'Contact email', 'Brevo', 'uncanny-automator' ), 'email' ),
				'LIST_IDS'      => array( esc_html_x( 'List IDs', 'Brevo', 'uncanny-automator' ), 'text' ),
				'API_KEY_NAME'  => array( esc_html_x( 'API key name', 'Brevo', 'uncanny-automator' ), 'text' ),
				'OCCURRED_AT'   => array( esc_html_x( 'Date', 'Brevo', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * The unsubscribe trigger's tokens.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public static function define_unsubscribe_tokens() {
		return self::defined(
			array(
				'CONTACT_EMAIL' => array( esc_html_x( 'Contact email', 'Brevo', 'uncanny-automator' ), 'email' ),
				'LIST_IDS'      => array( esc_html_x( 'List IDs', 'Brevo', 'uncanny-automator' ), 'text' ),
				'CAMPAIGN_ID'   => array( esc_html_x( 'Campaign ID', 'Brevo', 'uncanny-automator' ), 'text' ),
				'CAMPAIGN_NAME' => array( esc_html_x( 'Campaign name', 'Brevo', 'uncanny-automator' ), 'text' ),
				'OCCURRED_AT'   => array( esc_html_x( 'Date', 'Brevo', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * "A contact is updated"'s tokens.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public static function define_contact_updated_tokens() {
		return self::defined(
			array(
				'CONTACT_EMAIL' => array( esc_html_x( 'Contact email', 'Brevo', 'uncanny-automator' ), 'email' ),
				'API_KEY_NAME'  => array( esc_html_x( 'API key name', 'Brevo', 'uncanny-automator' ), 'text' ),
				'OCCURRED_AT'   => array( esc_html_x( 'Date', 'Brevo', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * "A contact is deleted"'s tokens.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public static function define_contact_deleted_tokens() {
		return self::defined(
			array(
				'CONTACT_EMAIL' => array( esc_html_x( 'Contact email', 'Brevo', 'uncanny-automator' ), 'email' ),
				'OCCURRED_AT'   => array( esc_html_x( 'Date', 'Brevo', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * The campaign triggers' tokens: the bounces and the spam report.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public static function define_campaign_tokens() {
		return self::defined(
			array(
				'CONTACT_EMAIL' => array( esc_html_x( 'Contact email', 'Brevo', 'uncanny-automator' ), 'email' ),
				'CAMPAIGN_ID'   => array( esc_html_x( 'Campaign ID', 'Brevo', 'uncanny-automator' ), 'text' ),
				'CAMPAIGN_NAME' => array( esc_html_x( 'Campaign name', 'Brevo', 'uncanny-automator' ), 'text' ),
				'REASON'        => array( esc_html_x( 'Reason', 'Brevo', 'uncanny-automator' ), 'text' ),
				'OCCURRED_AT'   => array( esc_html_x( 'Date', 'Brevo', 'uncanny-automator' ), 'text' ),
			)
		);
	}

	/**
	 * Token definitions from id => [name, type].
	 *
	 * @param array $tokens The tokens.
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
	 * The list trigger's values.
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_list_tokens( $event, $occurred_at ) {
		$event = is_array( $event ) ? $event : array();
		$lists = is_array( $event['list_ids'] ?? null ) ? array_filter( $event['list_ids'], 'is_scalar' ) : array();

		return array(
			'CONTACT_EMAIL' => is_string( $event['contact_email'] ?? null ) ? $event['contact_email'] : '',
			'LIST_IDS'      => implode( ', ', array_map( 'strval', $lists ) ),
			'API_KEY_NAME'  => is_string( $event['api_key_name'] ?? null ) ? $event['api_key_name'] : '',
			'OCCURRED_AT'   => (string) $occurred_at,
		);
	}

	/**
	 * The unsubscribe trigger's values. Brevo's `camp_id` is a number in its samples; text is taken as well. The platform
	 * always sends `campaign_name` as text, '' when Brevo gave none.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_unsubscribe_tokens( $event, $occurred_at ) {
		$event = is_array( $event ) ? $event : array();
		$lists = is_array( $event['list_ids'] ?? null ) ? array_filter( $event['list_ids'], 'is_scalar' ) : array();

		return array(
			'CONTACT_EMAIL' => is_string( $event['contact_email'] ?? null ) ? $event['contact_email'] : '',
			'LIST_IDS'      => implode( ', ', array_map( 'strval', $lists ) ),
			'CAMPAIGN_ID'   => self::text( $event['campaign_id'] ?? null ),
			'CAMPAIGN_NAME' => self::string( $event['campaign_name'] ?? null ),
			'OCCURRED_AT'   => (string) $occurred_at,
		);
	}

	/**
	 * "A contact is updated"'s values.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_contact_updated_tokens( $event, $occurred_at ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'CONTACT_EMAIL' => is_string( $event['contact_email'] ?? null ) ? $event['contact_email'] : '',
			'API_KEY_NAME'  => is_string( $event['api_key_name'] ?? null ) ? $event['api_key_name'] : '',
			'OCCURRED_AT'   => (string) $occurred_at,
		);
	}

	/**
	 * "A contact is deleted"'s values.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_contact_deleted_tokens( $event, $occurred_at ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'CONTACT_EMAIL' => is_string( $event['contact_email'] ?? null ) ? $event['contact_email'] : '',
			'OCCURRED_AT'   => (string) $occurred_at,
		);
	}

	/**
	 * The campaign triggers' values. Brevo's `camp_id` is taken as text or as a number. The platform always sends
	 * `campaign_name` and `reason` as text, '' when Brevo gave none (it turns a number or a missing member into '').
	 *
	 * @since 8.3.0
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_campaign_tokens( $event, $occurred_at ) {
		$event = is_array( $event ) ? $event : array();

		return array(
			'CONTACT_EMAIL' => is_string( $event['contact_email'] ?? null ) ? $event['contact_email'] : '',
			'CAMPAIGN_ID'   => self::text( $event['campaign_id'] ?? null ),
			'CAMPAIGN_NAME' => self::string( $event['campaign_name'] ?? null ),
			'REASON'        => self::string( $event['reason'] ?? null ),
			'OCCURRED_AT'   => (string) $occurred_at,
		);
	}

	/**
	 * A value Brevo may send as text or as a number, as text; '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text( $value ) {
		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}

		return self::string( $value );
	}

	/**
	 * A value the platform sends as text, as it is; '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function string( $value ) {
		return is_string( $value ) ? $value : '';
	}
}
