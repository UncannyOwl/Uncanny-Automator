<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Turns each Constant Contact event the platform delivers into its trigger's
 * hook (Constant_Contact_Trigger_Events), with the event, the platform's event
 * id and the connection it came on.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Constant_Contact_Event_Fanout extends App_Event_Fanout {

	/**
	 * Logs a skipped event.
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * @param callable|null $log Logs a line; automator_log() by default.
	 */
	public function __construct( ?callable $log = null ) {
		$this->log = $log ?? static function ( $message ) {
			automator_log( $message, 'Constant_Contact_Event_Fanout', true );
		};
	}

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'constant-contact';
	}

	/**
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'CONSTANT_CONTACT';
	}

	/**
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return is_string( $type ) && isset( Constant_Contact_Trigger_Events::triggers()[ $type ] ) ? $type : '';
	}

	/**
	 * @param string $kind  The event type.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		switch ( $kind ) {
			case 'contact.created':
				/* translators: %d: How many Constant Contact contacts were created. */
				return sprintf( esc_html( _nx( '%d contact created', '%d contacts created', $count, 'Constant Contact', 'uncanny-automator' ) ), $count );
			case 'contact.updated':
				/* translators: %d: How many Constant Contact contacts were updated. */
				return sprintf( esc_html( _nx( '%d contact updated', '%d contacts updated', $count, 'Constant Contact', 'uncanny-automator' ) ), $count );
			case 'contact.unsubscribed':
				/* translators: %d: How many Constant Contact contacts unsubscribed. */
				return sprintf( esc_html( _nx( '%d contact unsubscribed', '%d contacts unsubscribed', $count, 'Constant Contact', 'uncanny-automator' ) ), $count );
			case 'list.created':
				/* translators: %d: How many Constant Contact lists were created. */
				return sprintf( esc_html( _nx( '%d list created', '%d lists created', $count, 'Constant Contact', 'uncanny-automator' ) ), $count );
			case 'campaign.sent':
				/* translators: %d: How many Constant Contact email campaigns were sent. */
				return sprintf( esc_html( _nx( '%d email campaign sent', '%d email campaigns sent', $count, 'Constant Contact', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * The event in a word: the contact's email, or the list's or campaign's name.
	 *
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		$item = Constant_Contact_Trigger_Events::is_contact_event( $event['event_type'] ?? null ) ? ( $event['email'] ?? null ) : ( $event['name'] ?? null );

		return is_string( $item ) ? trim( $item ) : '';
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
			( $this->log )( sprintf( 'Constant Contact event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$type = $event['event_type'] ?? null;
		switch ( $type ) {
			case 'contact.created':
				do_action( 'automator_constant_contact_contact_created', $event, $event_id, $connection_id );
				return;
			case 'contact.updated':
				do_action( 'automator_constant_contact_contact_updated', $event, $event_id, $connection_id );
				return;
			case 'contact.unsubscribed':
				do_action( 'automator_constant_contact_contact_unsubscribed', $event, $event_id, $connection_id );
				return;
			case 'list.created':
				do_action( 'automator_constant_contact_list_created', $event, $event_id, $connection_id );
				return;
			case 'campaign.sent':
				do_action( 'automator_constant_contact_campaign_sent', $event, $event_id, $connection_id );
				return;
		}

		( $this->log )( sprintf( 'Constant Contact event %s skipped: event_type %s is not a Constant Contact trigger event.', $event_id, wp_json_encode( $type ) ) );
	}
}
