<?php

namespace Uncanny_Automator\Integrations\HubSpot;

/**
 * The tokens of every HubSpot trigger, from the event the platform delivers
 * (`{schema_version: 1, events: [event]}`; Automator-Platform `openapi.yaml`,
 * `HubSpotTriggerEvents`): a token for each field of the event, in its order,
 * and for each usual property of its object, then every property that holds a
 * value. Which fields an event has follows its kind (HubSpot_Trigger_Events):
 *
 * - every event: the record's id, the HubSpot account, the time and the change source;
 * - a merge: the primary record, the merged records and the new record;
 * - an association change: the other record, the association type, whether it was removed and whether it is primary;
 * - a property updated: the property that changed, its new value and its value before;
 * - a record, a merge, an association change and an update: the record's properties (none for a record that is gone).
 *
 * Every value is text: the platform writes HubSpot's numbers and yes/no as the
 * text HubSpot writes. A contact created reads the tokens it always had.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class HubSpot_Record_Tokens {

	/**
	 * The trigger's tokens, for its event type.
	 *
	 * @param string $event_type The event type.
	 *
	 * @return array
	 */
	public static function define_tokens( $event_type ) {
		$crm_object = HubSpot_Trigger_Events::object_of( $event_type );
		$kind       = HubSpot_Trigger_Events::kind_of( $event_type );
		$labels     = self::object_labels( $crm_object );

		$tokens = array(
			$labels['id'][0] => array( $labels['id'][1], 'text' ),
			'PORTAL_ID'      => array( esc_html_x( 'HubSpot account ID', 'HubSpot', 'uncanny-automator' ), 'text' ),
			'OCCURRED_AT'    => array( esc_html_x( 'Date', 'HubSpot', 'uncanny-automator' ), 'text' ),
			'CHANGE_SOURCE'  => array( esc_html_x( 'Change source', 'HubSpot', 'uncanny-automator' ), 'text' ),
		);

		if ( 'merge' === $kind ) {
			$tokens['PRIMARY_OBJECT_ID'] = array( esc_html_x( 'Primary record ID', 'HubSpot', 'uncanny-automator' ), 'text' );
			$tokens['MERGED_OBJECT_IDS'] = array( esc_html_x( 'Merged record IDs', 'HubSpot', 'uncanny-automator' ), 'text' );
			$tokens['NEW_OBJECT_ID']     = array( esc_html_x( 'New record ID', 'HubSpot', 'uncanny-automator' ), 'text' );
		}

		if ( 'association' === $kind ) {
			$tokens['ASSOCIATED_OBJECT_ID']   = array( esc_html_x( 'Associated record ID', 'HubSpot', 'uncanny-automator' ), 'text' );
			$tokens['ASSOCIATION_TYPE']       = array( esc_html_x( 'Association type', 'HubSpot', 'uncanny-automator' ), 'text' );
			$tokens['ASSOCIATION_REMOVED']    = array( esc_html_x( 'Association removed', 'HubSpot', 'uncanny-automator' ), 'text' );
			$tokens['IS_PRIMARY_ASSOCIATION'] = array( esc_html_x( 'Primary association', 'HubSpot', 'uncanny-automator' ), 'text' );
		}

		if ( 'updated' === $kind ) {
			$tokens['PROPERTY']       = array( esc_html_x( 'Changed property', 'HubSpot', 'uncanny-automator' ), 'text' );
			$tokens['VALUE']          = array( esc_html_x( 'New value', 'HubSpot', 'uncanny-automator' ), 'text' );
			$tokens['PREVIOUS_VALUE'] = array( esc_html_x( 'Previous value', 'HubSpot', 'uncanny-automator' ), 'text' );
		}

		if ( 'gone' !== $kind ) {
			foreach ( self::properties( $crm_object ) as $id => $property ) {
				$tokens[ $id ] = array( $labels['properties'][ $id ], $property[1] );
			}
			$tokens[ $labels['all'][0] ] = array( $labels['all'][1], 'text' );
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
	 * @param string $event_type  The trigger's event type.
	 * @param mixed  $event       The event the fanout passed.
	 * @param string $occurred_at The event's time, as the site shows it.
	 *
	 * @return array<string, string>
	 */
	public static function hydrate_tokens( $event_type, $event, $occurred_at ) {
		$crm_object = HubSpot_Trigger_Events::object_of( $event_type );
		$kind       = HubSpot_Trigger_Events::kind_of( $event_type );
		$labels     = self::object_labels( $crm_object );
		$event      = is_array( $event ) ? $event : array();
		$properties = is_array( $event['properties'] ?? null ) ? $event['properties'] : array();

		$values = array(
			$labels['id'][0] => self::text( $event, $crm_object . '_id' ),
			'PORTAL_ID'      => self::text( $event, 'portal_id' ),
			'OCCURRED_AT'    => (string) $occurred_at,
			'CHANGE_SOURCE'  => self::text( $event, 'change_source' ),
		);

		if ( 'merge' === $kind ) {
			$values['PRIMARY_OBJECT_ID'] = self::text( $event, 'primary_object_id' );
			$values['MERGED_OBJECT_IDS'] = self::joined( $event['merged_object_ids'] ?? null );
			$values['NEW_OBJECT_ID']     = self::text( $event, 'new_object_id' );
		}

		if ( 'association' === $kind ) {
			$values['ASSOCIATED_OBJECT_ID']   = self::text( $event, 'associated_object_id' );
			$values['ASSOCIATION_TYPE']       = self::text( $event, 'association_type' );
			$values['ASSOCIATION_REMOVED']    = self::yes_no( $event['association_removed'] ?? null );
			$values['IS_PRIMARY_ASSOCIATION'] = self::yes_no( $event['is_primary_association'] ?? null );
		}

		if ( 'updated' === $kind ) {
			$values['PROPERTY']       = self::text( $event, 'property' );
			$values['VALUE']          = self::text( $event, 'value' );
			$values['PREVIOUS_VALUE'] = self::text( $event, 'previous_value' );
		}

		if ( 'gone' !== $kind ) {
			foreach ( self::properties( $crm_object ) as $id => $property ) {
				$values[ $id ] = self::text( $properties, $property[0] );
			}
			$values[ $labels['all'][0] ] = self::all( $properties );
		}

		return $values;
	}

	/**
	 * The usual properties of an object that have a token of their own, by token id: the property and its token type.
	 *
	 * @param string $crm_object The object: contact, company, deal or product.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	private static function properties( $crm_object ) {
		$properties = array(
			'contact' => array(
				'EMAIL'           => array( 'email', 'email' ),
				'FIRST_NAME'      => array( 'firstname', 'text' ),
				'LAST_NAME'       => array( 'lastname', 'text' ),
				'PHONE'           => array( 'phone', 'text' ),
				'COMPANY'         => array( 'company', 'text' ),
				'JOB_TITLE'       => array( 'jobtitle', 'text' ),
				'LIFECYCLE_STAGE' => array( 'lifecyclestage', 'text' ),
			),
			'company' => array(
				'COMPANY_NAME'    => array( 'name', 'text' ),
				'DOMAIN'          => array( 'domain', 'text' ),
				'INDUSTRY'        => array( 'industry', 'text' ),
				'PHONE'           => array( 'phone', 'text' ),
				'CITY'            => array( 'city', 'text' ),
				'STATE'           => array( 'state', 'text' ),
				'COUNTRY'         => array( 'country', 'text' ),
				'LIFECYCLE_STAGE' => array( 'lifecyclestage', 'text' ),
			),
			'deal'    => array(
				'DEAL_NAME'  => array( 'dealname', 'text' ),
				'AMOUNT'     => array( 'amount', 'text' ),
				'DEAL_STAGE' => array( 'dealstage', 'text' ),
				'PIPELINE'   => array( 'pipeline', 'text' ),
				'CLOSE_DATE' => array( 'closedate', 'text' ),
				'DEAL_TYPE'  => array( 'dealtype', 'text' ),
			),
			'product' => array(
				'PRODUCT_NAME' => array( 'name', 'text' ),
				'PRICE'        => array( 'price', 'text' ),
				'SKU'          => array( 'hs_sku', 'text' ),
				'DESCRIPTION'  => array( 'description', 'text' ),
			),
		);

		return $properties[ $crm_object ] ?? array();
	}

	/**
	 * An object's token labels: its id token, its property tokens and its every-property token.
	 *
	 * @param string $crm_object The object: contact, company, deal or product.
	 *
	 * @return array{id: array{0: string, 1: string}, properties: array<string, string>, all: array{0: string, 1: string}}
	 */
	private static function object_labels( $crm_object ) {
		switch ( $crm_object ) {
			case 'company':
				return array(
					'id'         => array( 'COMPANY_ID', esc_html_x( 'Company ID', 'HubSpot', 'uncanny-automator' ) ),
					'properties' => array(
						'COMPANY_NAME'    => esc_html_x( 'Company name', 'HubSpot', 'uncanny-automator' ),
						'DOMAIN'          => esc_html_x( 'Company domain', 'HubSpot', 'uncanny-automator' ),
						'INDUSTRY'        => esc_html_x( 'Industry', 'HubSpot', 'uncanny-automator' ),
						'PHONE'           => esc_html_x( 'Phone number', 'HubSpot', 'uncanny-automator' ),
						'CITY'            => esc_html_x( 'City', 'HubSpot', 'uncanny-automator' ),
						'STATE'           => esc_html_x( 'State/Region', 'HubSpot', 'uncanny-automator' ),
						'COUNTRY'         => esc_html_x( 'Country/Region', 'HubSpot', 'uncanny-automator' ),
						'LIFECYCLE_STAGE' => esc_html_x( 'Lifecycle stage', 'HubSpot', 'uncanny-automator' ),
					),
					'all'        => array( 'COMPANY_PROPERTIES', esc_html_x( 'All company properties', 'HubSpot', 'uncanny-automator' ) ),
				);
			case 'deal':
				return array(
					'id'         => array( 'DEAL_ID', esc_html_x( 'Deal ID', 'HubSpot', 'uncanny-automator' ) ),
					'properties' => array(
						'DEAL_NAME'  => esc_html_x( 'Deal name', 'HubSpot', 'uncanny-automator' ),
						'AMOUNT'     => esc_html_x( 'Amount', 'HubSpot', 'uncanny-automator' ),
						'DEAL_STAGE' => esc_html_x( 'Deal stage', 'HubSpot', 'uncanny-automator' ),
						'PIPELINE'   => esc_html_x( 'Pipeline', 'HubSpot', 'uncanny-automator' ),
						'CLOSE_DATE' => esc_html_x( 'Close date', 'HubSpot', 'uncanny-automator' ),
						'DEAL_TYPE'  => esc_html_x( 'Deal type', 'HubSpot', 'uncanny-automator' ),
					),
					'all'        => array( 'DEAL_PROPERTIES', esc_html_x( 'All deal properties', 'HubSpot', 'uncanny-automator' ) ),
				);
			case 'product':
				return array(
					'id'         => array( 'PRODUCT_ID', esc_html_x( 'Product ID', 'HubSpot', 'uncanny-automator' ) ),
					'properties' => array(
						'PRODUCT_NAME' => esc_html_x( 'Product name', 'HubSpot', 'uncanny-automator' ),
						'PRICE'        => esc_html_x( 'Unit price', 'HubSpot', 'uncanny-automator' ),
						'SKU'          => esc_html_x( 'SKU', 'HubSpot', 'uncanny-automator' ),
						'DESCRIPTION'  => esc_html_x( 'Description', 'HubSpot', 'uncanny-automator' ),
					),
					'all'        => array( 'PRODUCT_PROPERTIES', esc_html_x( 'All product properties', 'HubSpot', 'uncanny-automator' ) ),
				);
		}

		return array(
			'id'         => array( 'CONTACT_ID', esc_html_x( 'Contact ID', 'HubSpot', 'uncanny-automator' ) ),
			'properties' => array(
				'EMAIL'           => esc_html_x( 'Email', 'HubSpot', 'uncanny-automator' ),
				'FIRST_NAME'      => esc_html_x( 'First name', 'HubSpot', 'uncanny-automator' ),
				'LAST_NAME'       => esc_html_x( 'Last name', 'HubSpot', 'uncanny-automator' ),
				'PHONE'           => esc_html_x( 'Phone number', 'HubSpot', 'uncanny-automator' ),
				'COMPANY'         => esc_html_x( 'Company name', 'HubSpot', 'uncanny-automator' ),
				'JOB_TITLE'       => esc_html_x( 'Job title', 'HubSpot', 'uncanny-automator' ),
				'LIFECYCLE_STAGE' => esc_html_x( 'Lifecycle stage', 'HubSpot', 'uncanny-automator' ),
			),
			'all'        => array( 'CONTACT_PROPERTIES', esc_html_x( 'All contact properties', 'HubSpot', 'uncanny-automator' ) ),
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
	 * A list of ids on one line, joined with ", "; '' when it is not a list of text.
	 *
	 * @param mixed $ids The ids.
	 *
	 * @return string
	 */
	private static function joined( $ids ) {
		if ( ! is_array( $ids ) ) {
			return '';
		}

		return implode( ', ', array_filter( $ids, 'is_string' ) );
	}

	/**
	 * Yes or No for a yes/no field; '' when HubSpot named none.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function yes_no( $value ) {
		if ( ! is_bool( $value ) ) {
			return '';
		}

		return $value ? esc_html_x( 'Yes', 'HubSpot', 'uncanny-automator' ) : esc_html_x( 'No', 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * Every property that holds a value, each "name: value", joined with ", ".
	 *
	 * @param array $properties The properties, by internal name.
	 *
	 * @return string
	 */
	private static function all( array $properties ) {
		$lines = array();
		foreach ( $properties as $name => $value ) {
			if ( is_string( $value ) && '' !== $value ) {
				$lines[] = $name . ': ' . $value;
			}
		}

		return implode( ', ', $lines );
	}
}
