<?php

namespace Uncanny_Automator\Integrations\HubSpot;

/**
 * The tokens of "A form is submitted in HubSpot", from the event the platform
 * delivers (Automator-Platform `openapi.yaml`, `HubSpotFormSubmittedEvent`): a
 * token for each field of the event, in its order, then the email field and
 * every field of the submission in one line, then one token for each field
 * of the chosen form, as the trigger's save read them (HubSpot_Form_Fields).
 * Every value is text.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class HubSpot_Form_Tokens {

	/**
	 * @param array $fields The chosen form's fields, as HubSpot_Form_Fields::stored() gives them.
	 *
	 * @return array
	 */
	public static function define_tokens( array $fields = array() ) {
		$tokens = array(
			'FORM_ID'       => array( esc_html_x( 'Form ID', 'HubSpot', 'uncanny-automator' ), 'text' ),
			'FORM_NAME'     => array( esc_html_x( 'Form name', 'HubSpot', 'uncanny-automator' ), 'text' ),
			'PORTAL_ID'     => array( esc_html_x( 'HubSpot account ID', 'HubSpot', 'uncanny-automator' ), 'text' ),
			'OCCURRED_AT'   => array( esc_html_x( 'Date', 'HubSpot', 'uncanny-automator' ), 'text' ),
			'SUBMISSION_ID' => array( esc_html_x( 'Submission ID', 'HubSpot', 'uncanny-automator' ), 'text' ),
			'PAGE_URL'      => array( esc_html_x( 'Page URL', 'HubSpot', 'uncanny-automator' ), 'url' ),
			'EMAIL'         => array( esc_html_x( 'Email', 'HubSpot', 'uncanny-automator' ), 'email' ),
			'FORM_VALUES'   => array( esc_html_x( 'All submitted fields', 'HubSpot', 'uncanny-automator' ), 'text' ),
		);

		foreach ( $fields as $field ) {
			$label                     = sanitize_text_field( $field['label'] );
			$tokens[ $field['token'] ] = array( '' !== $label ? $label : $field['name'], 'email' === $field['type'] ? 'email' : 'text' );
		}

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
	 * The tokens' values: the full keyset of define_tokens(), '' for a field the event lacks.
	 *
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The submission's time, as the site shows it.
	 * @param array  $fields      The chosen form's fields, as HubSpot_Form_Fields::stored() gives them.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_tokens( $event, $occurred_at, array $fields = array() ) {
		$event  = is_array( $event ) ? $event : array();
		$values = is_array( $event['values'] ?? null ) ? $event['values'] : array();

		$tokens = array(
			'FORM_ID'       => self::text( $event, 'form_id' ),
			'FORM_NAME'     => self::text( $event, 'form_name' ),
			'PORTAL_ID'     => self::text( $event, 'portal_id' ),
			'OCCURRED_AT'   => (string) $occurred_at,
			'SUBMISSION_ID' => self::text( $event, 'submission_id' ),
			'PAGE_URL'      => self::text( $event, 'page_url' ),
			'EMAIL'         => self::text( $event, 'email' ),
			'FORM_VALUES'   => self::values( $values ),
		);

		foreach ( $fields as $field ) {
			$tokens[ $field['token'] ] = is_string( $values[ $field['name'] ] ?? null ) ? $values[ $field['name'] ] : '';
		}

		return $tokens;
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
	 * Every submitted field, "name: value", joined with ", ", in the platform's order (by name); a field given twice is
	 * already one value joined with `;`.
	 *
	 * @param mixed $values The submission's values, by field name.
	 *
	 * @return string
	 */
	private static function values( $values ) {
		$lines = array();
		foreach ( is_array( $values ) ? $values : array() as $name => $value ) {
			if ( is_string( $name ) && is_string( $value ) ) {
				$lines[] = $name . ': ' . $value;
			}
		}

		return implode( ', ', $lines );
	}
}
