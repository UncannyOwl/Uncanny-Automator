<?php

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Turns each AWeber event the platform delivers into its trigger's hook, with
 * the event, the platform's event id and the connection (Automator-Platform
 * `app/Integrations/AWeber/WebhookEvents.php`): `subscriber.added` and
 * `subscriber.subscribed` on `automator_aweber_subscriber_added_to_list`, where
 * the trigger tells the two apart, and `subscriber.unsubscribed` on
 * `automator_aweber_subscriber_unsubscribed_from_list`. An event delivered for a connection that is
 * not the one in use is not dispatched; a connection that can't be read throws,
 * so the inbox retries the delivery instead of marking it done.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Aweber_Event_Fanout extends App_Event_Fanout {

	/** The events the triggers read. */
	const EVENTS = array( 'subscriber.added', 'subscriber.subscribed', 'subscriber.unsubscribed' );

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
	 * @param callable|null $in_use Returns the platform connection in use now, by id; '' for none. It throws when the
	 *                              connection can't be read, and the delivery is retried.
	 */
	public function __construct( ?callable $log = null, ?callable $in_use = null ) {
		$this->log    = $log ?? static function ( $message ) {
			automator_log( $message, 'Aweber_Event_Fanout', true );
		};
		$this->in_use = $in_use ?? static function () {
			// Read strictly: a registry that can't be read throws, so the drain retries the delivery; only a read
			// that answered says the connection is gone or another.
			$connection = ( new Aweber_Route() )->strict_connection();

			return null !== $connection ? $connection->connection_id() : '';
		};
	}

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'aweber';
	}

	/**
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'AWEBER';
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
		if ( 'subscriber.subscribed' === $kind ) {
			/* translators: %d: How many AWeber subscribers were confirmed or added to a single opt-in list. */
			return sprintf( esc_html( _nx( '%d subscriber subscribed', '%d subscribers subscribed', $count, 'AWeber', 'uncanny-automator' ) ), $count );
		}

		if ( 'subscriber.added' === $kind ) {
			/* translators: %d: How many AWeber subscribers were added to a list. */
			return sprintf( esc_html( _nx( '%d subscriber added', '%d subscribers added', $count, 'AWeber', 'uncanny-automator' ) ), $count );
		}

		if ( 'subscriber.unsubscribed' === $kind ) {
			/* translators: %d: How many AWeber subscribers unsubscribed from a list. */
			return sprintf( esc_html( _nx( '%d subscriber unsubscribed', '%d subscribers unsubscribed', $count, 'AWeber', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * The event in a word: the subscriber's email.
	 *
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		return is_string( $event['email'] ?? null ) ? trim( $event['email'] ) : '';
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
			( $this->log )( sprintf( 'AWeber event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$in_use = (string) ( $this->in_use )();
		if ( '' === $connection_id || $connection_id !== $in_use ) {
			( $this->log )( sprintf( 'AWeber event %s skipped: it was delivered for a connection that is not the connection in use.', $event_id ) );
			return;
		}

		$type = $event['event_type'] ?? null;
		if ( 'subscriber.unsubscribed' === $type ) {
			do_action( 'automator_aweber_subscriber_unsubscribed_from_list', $event, $event_id, $connection_id );
			return;
		}

		if ( in_array( $type, self::EVENTS, true ) ) {
			do_action( 'automator_aweber_subscriber_added_to_list', $event, $event_id, $connection_id );
			return;
		}

		( $this->log )( sprintf( 'AWeber event %s skipped: event_type %s is not an AWeber trigger event.', $event_id, wp_json_encode( $type ) ) );
	}
}
