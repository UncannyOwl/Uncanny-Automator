<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Turns each Drip event the platform delivers into its trigger's hook
 * (Drip_Trigger_Events; Automator-Platform `c0ee85f6a`,
 * `app/Integrations/Drip/WebhookEvents.php`), each with the event, the
 * platform's event id and the connection.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Drip_Event_Fanout extends App_Event_Fanout {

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
			automator_log( $message, 'Drip_Event_Fanout', true );
		};
	}

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'drip';
	}

	/**
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'DRIP';
	}

	/**
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return Drip_Trigger_Events::is_trigger_event( $type ) ? $type : '';
	}

	/**
	 * @param string $kind  The event type.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		$counts = array(
			/* translators: %d: How many Drip subscribers were unsubscribed from all mailings. */
			'subscriber.unsubscribed_all'              => _nx( '%d subscriber unsubscribed from all mailings', '%d subscribers unsubscribed from all mailings', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many tags were added to Drip subscribers. */
			'subscriber.applied_tag'                   => _nx( '%d tag added', '%d tags added', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many links in Drip emails were clicked. */
			'subscriber.clicked_email'                 => _nx( '%d email link clicked', '%d email links clicked', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers were created. */
			'subscriber.created'                       => _nx( '%d subscriber created', '%d subscribers created', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers were deleted. */
			'subscriber.deleted'                       => _nx( '%d subscriber deleted', '%d subscribers deleted', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers were marked as deliverable. */
			'subscriber.marked_as_deliverable'         => _nx( '%d subscriber marked as deliverable', '%d subscribers marked as deliverable', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers were marked as undeliverable. */
			'subscriber.marked_as_undeliverable'       => _nx( '%d subscriber marked as undeliverable', '%d subscribers marked as undeliverable', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers subscribed to email marketing. */
			'subscriber.subscribed_to_email_marketing' => _nx( '%d subscriber subscribed to email marketing', '%d subscribers subscribed to email marketing', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers were subscribed to a campaign. */
			'subscriber.subscribed_to_campaign'        => _nx( '%d campaign subscription', '%d campaign subscriptions', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers were removed from a campaign. */
			'subscriber.removed_from_campaign'         => _nx( '%d subscriber removed from a campaign', '%d subscribers removed from a campaign', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers unsubscribed from a campaign. */
			'subscriber.unsubscribed_from_campaign'    => _nx( '%d subscriber unsubscribed from a campaign', '%d subscribers unsubscribed from a campaign', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers were reactivated. */
			'subscriber.reactivated'                   => _nx( '%d subscriber reactivated', '%d subscribers reactivated', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip campaigns subscribers completed. */
			'subscriber.completed_campaign'            => _nx( '%d campaign completed', '%d campaigns completed', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many tags were removed from Drip subscribers. */
			'subscriber.removed_tag'                   => _nx( '%d tag removed', '%d tags removed', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscriber custom fields were updated. */
			'subscriber.updated_custom_field'          => _nx( '%d custom field updated', '%d custom fields updated', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscriber email addresses were updated. */
			'subscriber.updated_email_address'         => _nx( '%d email address updated', '%d email addresses updated', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscriber lifetime values were updated. */
			'subscriber.updated_lifetime_value'        => _nx( '%d lifetime value updated', '%d lifetime values updated', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscriber time zones were updated. */
			'subscriber.updated_time_zone'             => _nx( '%d time zone updated', '%d time zones updated', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip emails bounced. */
			'subscriber.bounced'                       => _nx( '%d email bounced', '%d emails bounced', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip emails were marked as spam. */
			'subscriber.complained'                    => _nx( '%d email marked as spam', '%d emails marked as spam', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip trigger links were clicked. */
			'subscriber.clicked_trigger_link'          => _nx( '%d trigger link clicked', '%d trigger links clicked', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many pages Drip subscribers visited. */
			'subscriber.visited_page'                  => _nx( '%d page visited', '%d pages visited', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers became leads. */
			'subscriber.became_lead'                   => _nx( '%d subscriber became a lead', '%d subscribers became leads', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscribers became non-prospects. */
			'subscriber.became_non_prospect'           => _nx( '%d subscriber became a non-prospect', '%d subscribers became non-prospects', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscriber lead scores were updated. */
			'subscriber.updated_lead_score'            => _nx( '%d lead score updated', '%d lead scores updated', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip custom events subscribers performed. */
			'subscriber.performed_custom_event'        => _nx( '%d custom event performed', '%d custom events performed', $count, 'Drip', 'uncanny-automator' ),
			/* translators: %d: How many Drip subscriber aliases were updated. */
			'subscriber.updated_alias'                 => _nx( '%d alias updated', '%d aliases updated', $count, 'Drip', 'uncanny-automator' ),
		);

		return isset( $counts[ $kind ] ) ? sprintf( esc_html( $counts[ $kind ] ), $count ) : '';
	}

	/**
	 * The event in a word: the tag, the campaign, the field, the custom event, the email's subject, or the
	 * subscriber's email.
	 *
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		foreach ( array( 'tag', 'campaign_name', 'identifier', 'action', 'email_subject', 'subscriber_email' ) as $field ) {
			if ( is_string( $event[ $field ] ?? null ) && '' !== trim( $event[ $field ] ) ) {
				return trim( $event[ $field ] );
			}
		}

		return '';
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
			( $this->log )( sprintf( 'Drip event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$type = $event['event_type'] ?? null;
		switch ( $type ) {
			case 'subscriber.unsubscribed_all':
				do_action( 'automator_drip_subscriber_unsubscribed_all', $event, $event_id, $connection_id );
				return;
			case 'subscriber.applied_tag':
				do_action( 'automator_drip_subscriber_applied_tag', $event, $event_id, $connection_id );
				return;
			case 'subscriber.clicked_email':
				do_action( 'automator_drip_subscriber_clicked_email', $event, $event_id, $connection_id );
				return;
			case 'subscriber.created':
				do_action( 'automator_drip_subscriber_created', $event, $event_id, $connection_id );
				return;
			case 'subscriber.deleted':
				do_action( 'automator_drip_subscriber_deleted', $event, $event_id, $connection_id );
				return;
			case 'subscriber.marked_as_deliverable':
				do_action( 'automator_drip_subscriber_marked_as_deliverable', $event, $event_id, $connection_id );
				return;
			case 'subscriber.marked_as_undeliverable':
				do_action( 'automator_drip_subscriber_marked_as_undeliverable', $event, $event_id, $connection_id );
				return;
			case 'subscriber.subscribed_to_email_marketing':
				do_action( 'automator_drip_subscriber_subscribed_to_email_marketing', $event, $event_id, $connection_id );
				return;
			case 'subscriber.subscribed_to_campaign':
				do_action( 'automator_drip_subscriber_subscribed_to_campaign', $event, $event_id, $connection_id );
				return;
			case 'subscriber.removed_from_campaign':
				do_action( 'automator_drip_subscriber_removed_from_campaign', $event, $event_id, $connection_id );
				return;
			case 'subscriber.unsubscribed_from_campaign':
				do_action( 'automator_drip_subscriber_unsubscribed_from_campaign', $event, $event_id, $connection_id );
				return;
			case 'subscriber.reactivated':
				do_action( 'automator_drip_subscriber_reactivated', $event, $event_id, $connection_id );
				return;
			case 'subscriber.completed_campaign':
				do_action( 'automator_drip_subscriber_completed_campaign', $event, $event_id, $connection_id );
				return;
			case 'subscriber.removed_tag':
				do_action( 'automator_drip_subscriber_removed_tag', $event, $event_id, $connection_id );
				return;
			case 'subscriber.updated_custom_field':
				do_action( 'automator_drip_subscriber_updated_custom_field', $event, $event_id, $connection_id );
				return;
			case 'subscriber.updated_email_address':
				do_action( 'automator_drip_subscriber_updated_email_address', $event, $event_id, $connection_id );
				return;
			case 'subscriber.updated_lifetime_value':
				do_action( 'automator_drip_subscriber_updated_lifetime_value', $event, $event_id, $connection_id );
				return;
			case 'subscriber.updated_time_zone':
				do_action( 'automator_drip_subscriber_updated_time_zone', $event, $event_id, $connection_id );
				return;
			case 'subscriber.bounced':
				do_action( 'automator_drip_subscriber_bounced', $event, $event_id, $connection_id );
				return;
			case 'subscriber.complained':
				do_action( 'automator_drip_subscriber_complained', $event, $event_id, $connection_id );
				return;
			case 'subscriber.clicked_trigger_link':
				do_action( 'automator_drip_subscriber_clicked_trigger_link', $event, $event_id, $connection_id );
				return;
			case 'subscriber.visited_page':
				do_action( 'automator_drip_subscriber_visited_page', $event, $event_id, $connection_id );
				return;
			case 'subscriber.became_lead':
				do_action( 'automator_drip_subscriber_became_lead', $event, $event_id, $connection_id );
				return;
			case 'subscriber.became_non_prospect':
				do_action( 'automator_drip_subscriber_became_non_prospect', $event, $event_id, $connection_id );
				return;
			case 'subscriber.updated_lead_score':
				do_action( 'automator_drip_subscriber_updated_lead_score', $event, $event_id, $connection_id );
				return;
			case 'subscriber.performed_custom_event':
				do_action( 'automator_drip_subscriber_performed_custom_event', $event, $event_id, $connection_id );
				return;
			case 'subscriber.updated_alias':
				do_action( 'automator_drip_subscriber_updated_alias', $event, $event_id, $connection_id );
				return;
		}

		( $this->log )( sprintf( 'Drip event %s skipped: event_type %s is not a Drip trigger event.', $event_id, wp_json_encode( $type ) ) );
	}
}
