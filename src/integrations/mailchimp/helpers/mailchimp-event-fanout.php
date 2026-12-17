<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Turns each Mailchimp event the platform delivers (the contract's section 4)
 * into its trigger's hook, with Mailchimp's body as the hand-pasted webhook
 * carries it (`{type, fired_at, data}`), the platform's event id and the
 * connection it came on.
 *
 * The released events fire the released triggers' hook only while the move
 * says the platform runs them on that audience ({@see Mailchimp_Trigger_Move}).
 * The new events fire their own hooks. An event another connection delivered
 * runs nothing.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Mailchimp_Event_Fanout extends App_Event_Fanout {

	/** The hook of each event only the platform delivers. */
	const PLATFORM_HOOKS = array(
		'profile'  => 'automator_mailchimp_contact_profile_updated',
		'cleaned'  => 'automator_mailchimp_contact_cleaned',
		'campaign' => 'automator_mailchimp_campaign_sent_or_cancelled',
	);

	/**
	 * @var callable( string ): void
	 */
	private $log;

	/**
	 * @var Mailchimp_Trigger_Move
	 */
	private $move;

	/**
	 * Returns the connection the site's Mailchimp uses, or null.
	 *
	 * @var callable(): ?Connection
	 */
	private $connection;

	/**
	 * @param callable|null               $log        Logs a line; automator_log() by default.
	 * @param Mailchimp_Trigger_Move|null $move       Which route runs the released triggers.
	 * @param callable|null               $connection Returns the connection the site's Mailchimp uses.
	 */
	public function __construct( ?callable $log = null, ?Mailchimp_Trigger_Move $move = null, ?callable $connection = null ) {
		$this->log        = $log ?? static function ( $message ) {
			automator_log( $message, 'Mailchimp_Event_Fanout', true );
		};
		$this->connection = $connection ?? static function () {
			return ( new Mailchimp_App_Helpers( Mailchimp_Integration::get_config() ) )->route()->connection();
		};
		$this->move       = $move ?? new Mailchimp_Trigger_Move( $this->connection );
	}

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'mailchimp';
	}

	/**
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'MAILCHIMP';
	}

	/**
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return is_string( $type ) && isset( Mailchimp_Trigger_Events::triggers()[ $type ] ) ? $type : '';
	}

	/**
	 * @param string $kind  The event type.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		$counts = array(
			/* translators: %d: How many Mailchimp contacts were added to an audience. */
			'subscribe'   => _nx( '%d contact added', '%d contacts added', $count, 'Mailchimp', 'uncanny-automator' ),
			/* translators: %d: How many Mailchimp contacts unsubscribed. */
			'unsubscribe' => _nx( '%d contact unsubscribed', '%d contacts unsubscribed', $count, 'Mailchimp', 'uncanny-automator' ),
			/* translators: %d: How many Mailchimp contacts' email addresses changed. */
			'upemail'     => _nx( '%d email changed', '%d emails changed', $count, 'Mailchimp', 'uncanny-automator' ),
			/* translators: %d: How many Mailchimp contact profiles were updated. */
			'profile'     => _nx( '%d profile updated', '%d profiles updated', $count, 'Mailchimp', 'uncanny-automator' ),
			/* translators: %d: How many Mailchimp email addresses were cleaned. */
			'cleaned'     => _nx( '%d address cleaned', '%d addresses cleaned', $count, 'Mailchimp', 'uncanny-automator' ),
			/* translators: %d: How many Mailchimp campaigns were sent or cancelled. */
			'campaign'    => _nx( '%d campaign sent or cancelled', '%d campaigns sent or cancelled', $count, 'Mailchimp', 'uncanny-automator' ),
		);

		return isset( $counts[ $kind ] ) ? sprintf( esc_html( $counts[ $kind ] ), $count ) : '';
	}

	/**
	 * The event in a word: the contact's email, or the campaign's subject.
	 *
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		$data = is_array( $event['data'] ?? null ) ? $event['data'] : array();
		foreach ( array( 'new_email', 'email', 'subject' ) as $member ) {
			if ( is_string( $data[ $member ] ?? null ) && '' !== trim( $data[ $member ] ) ) {
				return trim( $data[ $member ] );
			}
		}

		return '';
	}

	/**
	 * Fire the event's hook with Mailchimp's body, the event's id and the connection.
	 *
	 * @param array $event    The event.
	 * @param array $envelope The callback.
	 *
	 * @return void
	 */
	protected function dispatch_event( array $event, array $envelope ): void {
		$event_id      = is_string( $envelope['event_id'] ?? null ) ? $envelope['event_id'] : '';
		$connection_id = is_string( $envelope['connection_id'] ?? null ) ? $envelope['connection_id'] : '';
		$schema        = $envelope['data']['schema_version'] ?? null;

		if ( 1 !== $schema ) {
			( $this->log )( sprintf( 'Mailchimp event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		if ( ! $this->on_connection( $connection_id ) ) {
			( $this->log )( sprintf( 'Mailchimp event %s skipped: it came on a connection this site does not use.', $event_id ) );
			return;
		}

		$type     = $event['event_type'] ?? null;
		$list_id  = $event['list_id'] ?? null;
		$fired_at = $event['fired_at'] ?? null;
		$data     = $event['data'] ?? null;
		if ( ! is_string( $type ) || ! isset( Mailchimp_Trigger_Events::triggers()[ $type ] ) || ! is_string( $list_id ) || ! is_string( $fired_at ) || ! is_array( $data ) ) {
			( $this->log )( sprintf( 'Mailchimp event %s skipped: event_type %s is not a Mailchimp trigger event, or it misses its audience or body.', $event_id, wp_json_encode( $type ) ) );
			return;
		}

		$body = array(
			'type'     => $type,
			'fired_at' => $fired_at,
			'data'     => $data + array( 'list_id' => $list_id ),
		);

		switch ( $type ) {
			case 'profile':
				do_action( 'automator_mailchimp_contact_profile_updated', $body, $event_id, $connection_id );
				return;
			case 'cleaned':
				do_action( 'automator_mailchimp_contact_cleaned', $body, $event_id, $connection_id );
				return;
			case 'campaign':
				do_action( 'automator_mailchimp_campaign_sent_or_cancelled', $body, $event_id, $connection_id );
				return;
		}

		if ( Mailchimp_Trigger_Move::ROUTE_SITE === $this->move->source( $list_id, $type ) ) {
			$this->move->refresh_for_delivery();
		}
		if ( ! $this->move->arrive( Mailchimp_Trigger_Move::ROUTE_PLATFORM, $type, $list_id, $fired_at, $body['data'] ) ) {
			return;
		}

		switch ( $type ) {
			case 'subscribe':
				do_action( 'automator_mailchimp_webhook_received_subscribe', $body, $event_id, $connection_id );
				return;
			case 'unsubscribe':
				do_action( 'automator_mailchimp_webhook_received_unsubscribe', $body, $event_id, $connection_id );
				return;
			case 'upemail':
				do_action( 'automator_mailchimp_webhook_received_upemail', $body, $event_id, $connection_id );
				return;
		}
	}

	/**
	 * Whether a delivery came on the connection the site's Mailchimp uses.
	 *
	 * @param string $connection_id The delivery's connection.
	 *
	 * @return bool
	 */
	private function on_connection( $connection_id ) {
		if ( '' === $connection_id ) {
			return false;
		}

		$connection = ( $this->connection )();

		return $connection instanceof Connection && $connection_id === $connection->connection_id();
	}
}
