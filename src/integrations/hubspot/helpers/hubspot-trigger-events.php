<?php

namespace Uncanny_Automator\Integrations\HubSpot;

/**
 * The HubSpot events the platform delivers beside `contact.creation`, and what
 * each one is (Automator-Platform `app/Integrations/HubSpot/README.md`, "The
 * triggers", and the `HubSpotTriggerEvents` schema of its `openapi.yaml`): its
 * object (the event's id is `{object}_id`), and its body, one of four:
 *
 * | Kind | Events | After `change_source` |
 * |---|---|---|
 * | record | `*.creation`, `*.restore` | `properties` |
 * | gone | `*.deletion`, `contact.privacy_deletion` | nothing |
 * | merge | `*.merge` | `primary_object_id`, `merged_object_ids`, `new_object_id`, `properties` |
 * | association | `*.association_change` | `associated_object_id`, `association_type`, `association_removed`, `is_primary_association`, `properties` when HubSpot still shows the record |
 * | updated | `contact.updated`, `company.updated`, `deal.updated` | `property`, `value`, `previous_value`, `properties` |
 * | submission | `form.submitted` | (no `change_source`) `form_name`, `submission_id`, `page_url`, `email`, `values` |
 *
 * The updated events and `form.submitted` are found by a timed read, not a
 * webhook ("Records updated and forms submitted"): each target names the
 * properties it watches (`{object}_properties`) or the form (`form_id`), so each
 * of their triggers has a field of its own (HubSpot_Timed_Targets).
 *
 * Company, deal and product events need a HubSpot permission a connection made
 * before them lacks, and `form.submitted` needs HubSpot's optional `forms`
 * permission; the platform then tells the target `stopped`,
 * `hubspot_scope_missing` (HubSpot_Watch_Status).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Trigger_Events {

	/**
	 * The trigger of each event but `contact.creation`, which keeps a target of its own, in byte order.
	 *
	 * @return array<string, string> The trigger's code, by event.
	 */
	public static function record_triggers() {
		return array(
			'company.association_change' => 'HUBSPOT_COMPANY_ASSOCIATION_CHANGED',
			'company.creation'           => 'HUBSPOT_COMPANY_CREATED',
			'company.deletion'           => 'HUBSPOT_COMPANY_DELETED',
			'company.merge'              => 'HUBSPOT_COMPANY_MERGED',
			'company.restore'            => 'HUBSPOT_COMPANY_RESTORED',
			'contact.association_change' => 'HUBSPOT_CONTACT_ASSOCIATION_CHANGED',
			'contact.deletion'           => 'HUBSPOT_CONTACT_DELETED',
			'contact.merge'              => 'HUBSPOT_CONTACT_MERGED',
			'contact.privacy_deletion'   => 'HUBSPOT_CONTACT_PRIVACY_DELETED',
			'contact.restore'            => 'HUBSPOT_CONTACT_RESTORED',
			'deal.association_change'    => 'HUBSPOT_DEAL_ASSOCIATION_CHANGED',
			'deal.creation'              => 'HUBSPOT_DEAL_CREATED',
			'deal.deletion'              => 'HUBSPOT_DEAL_DELETED',
			'deal.merge'                 => 'HUBSPOT_DEAL_MERGED',
			'deal.restore'               => 'HUBSPOT_DEAL_RESTORED',
			'product.creation'           => 'HUBSPOT_PRODUCT_CREATED',
			'product.deletion'           => 'HUBSPOT_PRODUCT_DELETED',
			'product.restore'            => 'HUBSPOT_PRODUCT_RESTORED',
		);
	}

	/**
	 * The trigger of each event a timed read finds, in byte order: a record's watched property changed, a form submitted.
	 *
	 * @return array<string, string> The trigger's code, by event.
	 */
	public static function timed_triggers() {
		return array(
			'company.updated' => 'HUBSPOT_COMPANY_UPDATED',
			'contact.updated' => 'HUBSPOT_CONTACT_UPDATED',
			'deal.updated'    => 'HUBSPOT_DEAL_UPDATED',
			'form.submitted'  => 'HUBSPOT_FORM_SUBMITTED',
		);
	}

	/**
	 * Every event a HubSpot trigger reads.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array_merge( array( 'contact.creation' ), array_keys( self::record_triggers() ), array_keys( self::timed_triggers() ) );
	}

	/**
	 * The event's object: `contact`, `company`, `deal`, `product` or `form`; '' for an event no trigger reads.
	 *
	 * @param mixed $event_type The event type.
	 *
	 * @return string
	 */
	public static function object_of( $event_type ) {
		if ( ! in_array( $event_type, self::all(), true ) ) {
			return '';
		}

		return strstr( $event_type, '.', true );
	}

	/**
	 * The event's body: `record`, `gone`, `merge`, `association`, `updated` or `submission`; '' for an event no trigger
	 * reads.
	 *
	 * @param mixed $event_type The event type.
	 *
	 * @return string
	 */
	public static function kind_of( $event_type ) {
		if ( '' === self::object_of( $event_type ) ) {
			return '';
		}

		$kinds = array(
			'creation'           => 'record',
			'restore'            => 'record',
			'deletion'           => 'gone',
			'privacy_deletion'   => 'gone',
			'merge'              => 'merge',
			'association_change' => 'association',
			'updated'            => 'updated',
			'submitted'          => 'submission',
		);

		return $kinds[ substr( strstr( $event_type, '.' ), 1 ) ];
	}

	/**
	 * The id of the event's record (`contact_id`, `company_id`, `deal_id`, `product_id`, or a submission's `form_id`), ''
	 * when it names none.
	 *
	 * @param mixed $event The event.
	 *
	 * @return string
	 */
	public static function record_id( $event ) {
		$object = is_array( $event ) ? self::object_of( $event['event_type'] ?? null ) : '';
		if ( '' === $object ) {
			return '';
		}

		$id = $event[ $object . '_id' ] ?? null;

		return is_string( $id ) ? $id : '';
	}
}
