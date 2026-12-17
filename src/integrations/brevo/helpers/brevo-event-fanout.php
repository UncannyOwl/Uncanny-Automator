<?php

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Turns the Brevo event the platform delivers into its trigger's hook, one hook
 * per event type of the platform's manifest (Automator-Platform
 * `app/Integrations/Brevo/WebhookEvents.php`), with the event, the platform's
 * event id and the connection it came on.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Brevo_Event_Fanout extends App_Event_Fanout {

	/** The events the triggers read. */
	const EVENTS = array( 'list_addition', 'unsubscribe', 'contact_updated', 'contact_deleted', 'hard_bounce', 'soft_bounce', 'spam' );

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
			automator_log( $message, 'Brevo_Event_Fanout', true );
		};
	}

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'brevo';
	}

	/**
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'BREVO';
	}

	/**
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return in_array( $type, self::EVENTS, true ) ? $type : '';
	}

	/**
	 * @param string $kind  The event type.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		switch ( $kind ) {
			case 'list_addition':
				/* translators: %d: How many contacts were added to a Brevo list. */
				return sprintf( esc_html( _nx( '%d contact added to a list', '%d contacts added to a list', $count, 'Brevo', 'uncanny-automator' ) ), $count );
			case 'unsubscribe':
				/* translators: %d: How many contacts were unsubscribed from a Brevo list. */
				return sprintf( esc_html( _nx( '%d contact unsubscribed from a list', '%d contacts unsubscribed from a list', $count, 'Brevo', 'uncanny-automator' ) ), $count );
			case 'contact_updated':
				/* translators: %d: How many Brevo contacts were updated. */
				return sprintf( esc_html( _nx( '%d contact updated', '%d contacts updated', $count, 'Brevo', 'uncanny-automator' ) ), $count );
			case 'contact_deleted':
				/* translators: %d: How many Brevo contacts were deleted. */
				return sprintf( esc_html( _nx( '%d contact deleted', '%d contacts deleted', $count, 'Brevo', 'uncanny-automator' ) ), $count );
			case 'hard_bounce':
				/* translators: %d: How many Brevo campaign emails hard-bounced. */
				return sprintf( esc_html( _nx( '%d campaign email hard-bounced', '%d campaign emails hard-bounced', $count, 'Brevo', 'uncanny-automator' ) ), $count );
			case 'soft_bounce':
				/* translators: %d: How many Brevo campaign emails soft-bounced. */
				return sprintf( esc_html( _nx( '%d campaign email soft-bounced', '%d campaign emails soft-bounced', $count, 'Brevo', 'uncanny-automator' ) ), $count );
			case 'spam':
				/* translators: %d: How many Brevo campaign emails were marked as spam. */
				return sprintf( esc_html( _nx( '%d campaign email marked as spam', '%d campaign emails marked as spam', $count, 'Brevo', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * The event in a word: the contact's email.
	 *
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		return is_string( $event['contact_email'] ?? null ) ? trim( $event['contact_email'] ) : '';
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
			( $this->log )( sprintf( 'Brevo event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$type = $event['event_type'] ?? null;
		switch ( $type ) {
			case 'list_addition':
				do_action( 'automator_brevo_list_addition', $event, $event_id, $connection_id );
				return;
			case 'unsubscribe':
				do_action( 'automator_brevo_unsubscribe', $event, $event_id, $connection_id );
				return;
			case 'contact_updated':
				do_action( 'automator_brevo_contact_updated', $event, $event_id, $connection_id );
				return;
			case 'contact_deleted':
				do_action( 'automator_brevo_contact_deleted', $event, $event_id, $connection_id );
				return;
			case 'hard_bounce':
				do_action( 'automator_brevo_hard_bounce', $event, $event_id, $connection_id );
				return;
			case 'soft_bounce':
				do_action( 'automator_brevo_soft_bounce', $event, $event_id, $connection_id );
				return;
			case 'spam':
				do_action( 'automator_brevo_spam', $event, $event_id, $connection_id );
				return;
		}

		( $this->log )( sprintf( 'Brevo event %s skipped: event_type %s is not a Brevo trigger event.', $event_id, wp_json_encode( $type ) ) );
	}
}
