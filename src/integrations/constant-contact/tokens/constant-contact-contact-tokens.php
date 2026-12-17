<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

/**
 * The tokens of Constant Contact's contact triggers, from the event the platform
 * delivers (`{schema_version: 1, events: [event]}`; Automator-Platform
 * `app/Integrations/ConstantContact/Triggers/ConstantContactContactBody.php`):
 * the contact's id, email, names, first phone number, list and tag ids, how
 * Constant Contact says it was made, and when. A change (`contact.updated`) and
 * an opt-out (`contact.unsubscribed`) carry the same contact without how it was
 * made, plus its custom fields and the change's or opt-out's source and time.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class Constant_Contact_Contact_Tokens {

	/**
	 * The trigger's tokens.
	 *
	 * @return array
	 */
	public static function define_contact_tokens() {
		return self::defined(
			array_merge(
				self::contact_token_names(),
				array(
					'CREATE_SOURCE' => array( esc_html_x( 'Created by', 'Constant Contact', 'uncanny-automator' ), 'text' ),
					'CREATED_AT'    => array( esc_html_x( 'Date created', 'Constant Contact', 'uncanny-automator' ), 'text' ),
				)
			)
		);
	}

	/**
	 * The tokens of a contact's change (`contact.updated`) or opt-out (`contact.unsubscribed`).
	 *
	 * @param string $event_type The event type.
	 *
	 * @return array
	 */
	public static function define_change_tokens( $event_type ) {
		$when = 'contact.updated' === $event_type
			? array(
				'UPDATE_SOURCE' => array( esc_html_x( 'Updated by', 'Constant Contact', 'uncanny-automator' ), 'text' ),
				'UPDATED_AT'    => array( esc_html_x( 'Date updated', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			)
			: array(
				'OPT_OUT_SOURCE' => array( esc_html_x( 'Unsubscribed by', 'Constant Contact', 'uncanny-automator' ), 'text' ),
				'OPT_OUT_REASON' => array( esc_html_x( 'Unsubscribe reason', 'Constant Contact', 'uncanny-automator' ), 'text' ),
				'OPTED_OUT_AT'   => array( esc_html_x( 'Date unsubscribed', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			);

		return self::defined(
			array_merge(
				self::contact_token_names(),
				array(
					'CUSTOM_FIELDS' => array( esc_html_x( 'Custom fields', 'Constant Contact', 'uncanny-automator' ), 'text' ),
					'CREATED_AT'    => array( esc_html_x( 'Date created', 'Constant Contact', 'uncanny-automator' ), 'text' ),
				),
				$when
			)
		);
	}

	/**
	 * The values of a contact's change or opt-out.
	 *
	 * @param string                $event_type The event type.
	 * @param mixed                 $event      The event the fanout passed.
	 * @param callable              $date_time  Turns a platform time into the site's format.
	 * @param array<string, string> $names      Custom field names by id, as the site last read them.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_change_tokens( $event_type, $event, callable $date_time, array $names ) {
		$event  = is_array( $event ) ? $event : array();
		$values = array_merge(
			self::contact_values( $event ),
			array(
				'CUSTOM_FIELDS' => self::custom_fields( $event['custom_fields'] ?? null, $names ),
				'CREATED_AT'    => (string) $date_time( $event['created_at'] ?? '' ),
			)
		);

		if ( 'contact.updated' === $event_type ) {
			return array_merge(
				$values,
				array(
					'UPDATE_SOURCE' => self::text( $event['update_source'] ?? null ),
					'UPDATED_AT'    => (string) $date_time( $event['updated_at'] ?? '' ),
				)
			);
		}

		return array_merge(
			$values,
			array(
				'OPT_OUT_SOURCE' => self::text( $event['opt_out_source'] ?? null ),
				'OPT_OUT_REASON' => self::text( $event['opt_out_reason'] ?? null ),
				'OPTED_OUT_AT'   => (string) $date_time( $event['opted_out_at'] ?? '' ),
			)
		);
	}

	/**
	 * The names of the tokens every contact event fills.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function contact_token_names() {
		return array(
			'CONTACT_ID' => array( esc_html_x( 'Contact ID', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			'EMAIL'      => array( esc_html_x( 'Email', 'Constant Contact', 'uncanny-automator' ), 'email' ),
			'FIRST_NAME' => array( esc_html_x( 'First name', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			'LAST_NAME'  => array( esc_html_x( 'Last name', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			'PHONE'      => array( esc_html_x( 'Phone number', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			'LIST_IDS'   => array( esc_html_x( 'List IDs', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			'TAG_IDS'    => array( esc_html_x( 'Tag IDs', 'Constant Contact', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * Token definitions from names and types, by id.
	 *
	 * @param array<string, array{0: string, 1: string}> $tokens The tokens.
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
	 * The trigger's values.
	 *
	 * @param mixed  $event      The event the fanout passed.
	 * @param string $created_at The contact's creation time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_contact_tokens( $event, $created_at ) {
		$event = is_array( $event ) ? $event : array();

		return array_merge(
			self::contact_values( $event ),
			array(
				'CREATE_SOURCE' => self::text( $event['create_source'] ?? null ),
				'CREATED_AT'    => (string) $created_at,
			)
		);
	}

	/**
	 * The values every contact event fills.
	 *
	 * @param array $event The event.
	 *
	 * @return array<string, string>
	 */
	private static function contact_values( array $event ) {
		return array(
			'CONTACT_ID' => self::text( $event['contact_id'] ?? null ),
			'EMAIL'      => self::text( $event['email'] ?? null ),
			'FIRST_NAME' => self::text( $event['first_name'] ?? null ),
			'LAST_NAME'  => self::text( $event['last_name'] ?? null ),
			'PHONE'      => self::text( $event['phone'] ?? null ),
			'LIST_IDS'   => self::ids( $event['list_ids'] ?? null ),
			'TAG_IDS'    => self::ids( $event['tag_ids'] ?? null ),
		);
	}

	/**
	 * A contact's custom fields as one line, "Name: value, Name: value", in the order given: each by the name the
	 * site last read for it, else its id.
	 *
	 * @param mixed                 $fields The event's `custom_fields`, `{custom_field_id, value}` each.
	 * @param array<string, string> $names  Custom field names by id.
	 *
	 * @return string
	 */
	private static function custom_fields( $fields, array $names ) {
		$parts = array();
		foreach ( is_array( $fields ) ? $fields : array() as $field ) {
			$id    = is_array( $field ) && is_string( $field['custom_field_id'] ?? null ) ? $field['custom_field_id'] : '';
			$value = is_array( $field ) && is_string( $field['value'] ?? null ) ? $field['value'] : null;
			if ( '' === $id || null === $value ) {
				continue;
			}
			$parts[] = ( $names[ $id ] ?? $id ) . ': ' . $value;
		}

		return implode( ', ', $parts );
	}

	/**
	 * Text, or '' for anything else (the platform sends null for a value the contact has none of).
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text( $value ) {
		return is_string( $value ) ? $value : '';
	}

	/**
	 * A list of ids as one comma-separated text.
	 *
	 * @param mixed $value The ids.
	 *
	 * @return string
	 */
	private static function ids( $value ) {
		return is_array( $value ) ? implode( ', ', array_filter( $value, 'is_string' ) ) : '';
	}
}
