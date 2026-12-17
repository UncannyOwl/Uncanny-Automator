<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Turns each HubSpot event the platform delivers into its trigger's hook
 * (Automator-Platform `app/Integrations/HubSpot/WebhookEvents.php`; every event
 * of HubSpot_Trigger_Events), with the event, the platform's event id and the
 * connection. An event delivered for a connection that is not the one in use is
 * not dispatched.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Event_Fanout extends App_Event_Fanout {

	/**
	 * Logs a skipped event.
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * Returns the platform connection in use now, by id; '' for none.
	 *
	 * @var callable(): string
	 */
	private $in_use;

	/**
	 * @param callable|null $log    Logs a line; automator_log() by default.
	 * @param callable|null $in_use Returns the platform connection in use now, by id; '' for none.
	 */
	public function __construct( ?callable $log = null, ?callable $in_use = null ) {
		$this->log    = $log ?? static function ( $message ) {
			automator_log( $message, 'HubSpot_Event_Fanout', true );
		};
		$this->in_use = $in_use ?? static function () {
			$connection = ( new HubSpot_Route() )->connection();

			return null !== $connection ? $connection->connection_id() : '';
		};
	}

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'hubspot';
	}

	/**
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'HUBSPOT';
	}

	/**
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return '' !== HubSpot_Trigger_Events::object_of( $type ) ? $type : '';
	}

	/**
	 * @param string $kind  The event type.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		$counts = array(
			/* translators: %d: How many HubSpot contacts were created. */
			'contact.creation'           => _nx( '%d contact created', '%d contacts created', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot contacts were deleted. */
			'contact.deletion'           => _nx( '%d contact deleted', '%d contacts deleted', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot contacts were merged. */
			'contact.merge'              => _nx( '%d contact merged', '%d contacts merged', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot contacts were restored. */
			'contact.restore'            => _nx( '%d contact restored', '%d contacts restored', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot contact associations changed. */
			'contact.association_change' => _nx( '%d contact association changed', '%d contact associations changed', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot contacts were deleted for privacy. */
			'contact.privacy_deletion'   => _nx( '%d contact deleted for privacy', '%d contacts deleted for privacy', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot companies were created. */
			'company.creation'           => _nx( '%d company created', '%d companies created', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot companies were deleted. */
			'company.deletion'           => _nx( '%d company deleted', '%d companies deleted', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot companies were merged. */
			'company.merge'              => _nx( '%d company merged', '%d companies merged', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot companies were restored. */
			'company.restore'            => _nx( '%d company restored', '%d companies restored', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot company associations changed. */
			'company.association_change' => _nx( '%d company association changed', '%d company associations changed', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot deals were created. */
			'deal.creation'              => _nx( '%d deal created', '%d deals created', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot deals were deleted. */
			'deal.deletion'              => _nx( '%d deal deleted', '%d deals deleted', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot deals were merged. */
			'deal.merge'                 => _nx( '%d deal merged', '%d deals merged', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot deals were restored. */
			'deal.restore'               => _nx( '%d deal restored', '%d deals restored', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot deal associations changed. */
			'deal.association_change'    => _nx( '%d deal association changed', '%d deal associations changed', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot products were created. */
			'product.creation'           => _nx( '%d product created', '%d products created', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot products were deleted. */
			'product.deletion'           => _nx( '%d product deleted', '%d products deleted', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot products were restored. */
			'product.restore'            => _nx( '%d product restored', '%d products restored', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot contact property changes were read. */
			'contact.updated'            => _nx( '%d contact property changed', '%d contact properties changed', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot company property changes were read. */
			'company.updated'            => _nx( '%d company property changed', '%d company properties changed', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot deal property changes were read. */
			'deal.updated'               => _nx( '%d deal property changed', '%d deal properties changed', $count, 'HubSpot', 'uncanny-automator' ),
			/* translators: %d: How many HubSpot form submissions were read. */
			'form.submitted'             => _nx( '%d form submitted', '%d forms submitted', $count, 'HubSpot', 'uncanny-automator' ),
		);

		return isset( $counts[ $kind ] ) ? sprintf( esc_html( $counts[ $kind ] ), $count ) : '';
	}

	/**
	 * The event in a word: a contact's email, a company's, a deal's or a product's name, else the record's id; a form
	 * submission's email, else its form's name, else the form's id.
	 *
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		if ( 'form.submitted' === ( $event['event_type'] ?? null ) ) {
			foreach ( array( 'email', 'form_name', 'form_id' ) as $field ) {
				if ( is_string( $event[ $field ] ?? null ) && '' !== trim( $event[ $field ] ) ) {
					return trim( $event[ $field ] );
				}
			}

			return '';
		}

		$names = array(
			'contact' => 'email',
			'company' => 'name',
			'deal'    => 'dealname',
			'product' => 'name',
		);
		$name  = $names[ HubSpot_Trigger_Events::object_of( $event['event_type'] ?? null ) ] ?? '';
		$value = '' !== $name ? ( $event['properties'][ $name ] ?? null ) : null;
		if ( is_string( $value ) && '' !== trim( $value ) ) {
			return trim( $value );
		}

		return trim( HubSpot_Trigger_Events::record_id( $event ) );
	}

	/**
	 * Fire the event's hook with the event, its id and the connection.
	 *
	 * @param array $event    The event.
	 * @param array $envelope The callback.
	 *
	 * @return void
	 */
	protected function dispatch_event( array $event, array $envelope ): void {
		$event_id      = isset( $envelope['event_id'] ) && is_string( $envelope['event_id'] ) ? $envelope['event_id'] : '';
		$connection_id = isset( $envelope['connection_id'] ) && is_string( $envelope['connection_id'] ) ? $envelope['connection_id'] : '';
		$schema        = $envelope['data']['schema_version'] ?? null;

		if ( 1 !== $schema ) {
			( $this->log )( sprintf( 'HubSpot event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$in_use = (string) ( $this->in_use )();
		if ( '' === $connection_id || $connection_id !== $in_use ) {
			( $this->log )( sprintf( 'HubSpot event %s skipped: it was delivered for a connection that is not the connection in use.', $event_id ) );
			return;
		}

		$type = $event['event_type'] ?? null;
		switch ( $type ) {
			case 'contact.creation':
				do_action( 'automator_hubspot_contact_created', $event, $event_id, $connection_id );
				return;
			case 'contact.deletion':
				do_action( 'automator_hubspot_contact_deleted', $event, $event_id, $connection_id );
				return;
			case 'contact.merge':
				do_action( 'automator_hubspot_contact_merged', $event, $event_id, $connection_id );
				return;
			case 'contact.restore':
				do_action( 'automator_hubspot_contact_restored', $event, $event_id, $connection_id );
				return;
			case 'contact.association_change':
				do_action( 'automator_hubspot_contact_association_changed', $event, $event_id, $connection_id );
				return;
			case 'contact.privacy_deletion':
				do_action( 'automator_hubspot_contact_privacy_deleted', $event, $event_id, $connection_id );
				return;
			case 'company.creation':
				do_action( 'automator_hubspot_company_created', $event, $event_id, $connection_id );
				return;
			case 'company.deletion':
				do_action( 'automator_hubspot_company_deleted', $event, $event_id, $connection_id );
				return;
			case 'company.merge':
				do_action( 'automator_hubspot_company_merged', $event, $event_id, $connection_id );
				return;
			case 'company.restore':
				do_action( 'automator_hubspot_company_restored', $event, $event_id, $connection_id );
				return;
			case 'company.association_change':
				do_action( 'automator_hubspot_company_association_changed', $event, $event_id, $connection_id );
				return;
			case 'deal.creation':
				do_action( 'automator_hubspot_deal_created', $event, $event_id, $connection_id );
				return;
			case 'deal.deletion':
				do_action( 'automator_hubspot_deal_deleted', $event, $event_id, $connection_id );
				return;
			case 'deal.merge':
				do_action( 'automator_hubspot_deal_merged', $event, $event_id, $connection_id );
				return;
			case 'deal.restore':
				do_action( 'automator_hubspot_deal_restored', $event, $event_id, $connection_id );
				return;
			case 'deal.association_change':
				do_action( 'automator_hubspot_deal_association_changed', $event, $event_id, $connection_id );
				return;
			case 'product.creation':
				do_action( 'automator_hubspot_product_created', $event, $event_id, $connection_id );
				return;
			case 'product.deletion':
				do_action( 'automator_hubspot_product_deleted', $event, $event_id, $connection_id );
				return;
			case 'product.restore':
				do_action( 'automator_hubspot_product_restored', $event, $event_id, $connection_id );
				return;
			case 'contact.updated':
				do_action( 'automator_hubspot_contact_updated', $event, $event_id, $connection_id );
				return;
			case 'company.updated':
				do_action( 'automator_hubspot_company_updated', $event, $event_id, $connection_id );
				return;
			case 'deal.updated':
				do_action( 'automator_hubspot_deal_updated', $event, $event_id, $connection_id );
				return;
			case 'form.submitted':
				do_action( 'automator_hubspot_form_submitted', $event, $event_id, $connection_id );
				return;
		}

		( $this->log )( sprintf( 'HubSpot event %s skipped: event_type %s is not a HubSpot trigger event.', $event_id, wp_json_encode( $type ) ) );
	}
}
