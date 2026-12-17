<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App_Integrations\App_Event_Fanout;

/**
 * Turns each ClickUp event the platform delivers into its trigger's hook, one
 * hook per event type (Automator-Platform `app/Integrations/ClickUp/WebhookEvents.php`),
 * each with the event, the platform's event id and the connection. "A task is
 * closed" reads the status hook: it is the status event with `status_type`
 * `closed`.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class ClickUp_Event_Fanout extends App_Event_Fanout {

	/** The events the triggers read, in the platform's table order. */
	const EVENTS = array(
		'task.created',
		'task.renamed',
		'task.status_changed',
		'task.assignees_changed',
		'task.due_date_changed',
		'task.priority_changed',
		'task.tags_changed',
		'task.description_changed',
		'task.custom_field_changed',
		'task.moved',
		'task.comment_posted',
		'task.comment_updated',
		'task.deleted',
		'task.time_tracked',
		'task.time_estimate_changed',
		'list.created',
		'folder.created',
		'space.created',
	);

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
			automator_log( $message, 'ClickUp_Event_Fanout', true );
		};
	}

	/**
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'clickup';
	}

	/**
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'CLICKUP';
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
		if ( 0 === strpos( $kind, 'list.' ) ) {
			/* translators: %d: How many ClickUp lists were created. */
			return sprintf( esc_html( _nx( '%d list created', '%d lists created', $count, 'ClickUp', 'uncanny-automator' ) ), $count );
		}
		if ( 0 === strpos( $kind, 'folder.' ) ) {
			/* translators: %d: How many ClickUp folders were created. */
			return sprintf( esc_html( _nx( '%d folder created', '%d folders created', $count, 'ClickUp', 'uncanny-automator' ) ), $count );
		}
		if ( 0 === strpos( $kind, 'space.' ) ) {
			/* translators: %d: How many ClickUp spaces were created. */
			return sprintf( esc_html( _nx( '%d space created', '%d spaces created', $count, 'ClickUp', 'uncanny-automator' ) ), $count );
		}
		if ( '' !== $kind ) {
			/* translators: %d: How many changes to ClickUp tasks arrived. */
			return sprintf( esc_html( _nx( '%d task change', '%d task changes', $count, 'ClickUp', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * The event in a word: the task's or record's name, else its id.
	 *
	 * @param array $event The event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		foreach ( array( 'name', 'list_name', 'folder_name', 'space_name', 'task_id' ) as $field ) {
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
			( $this->log )( sprintf( 'ClickUp event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$type = $event['event_type'] ?? null;
		switch ( $type ) {
			case 'task.created':
				do_action( 'automator_clickup_task_created', $event, $event_id, $connection_id );
				return;
			case 'task.renamed':
				do_action( 'automator_clickup_task_renamed', $event, $event_id, $connection_id );
				return;
			case 'task.status_changed':
				do_action( 'automator_clickup_task_status_changed', $event, $event_id, $connection_id );
				return;
			case 'task.assignees_changed':
				do_action( 'automator_clickup_task_assignees_changed', $event, $event_id, $connection_id );
				return;
			case 'task.due_date_changed':
				do_action( 'automator_clickup_task_due_date_changed', $event, $event_id, $connection_id );
				return;
			case 'task.priority_changed':
				do_action( 'automator_clickup_task_priority_changed', $event, $event_id, $connection_id );
				return;
			case 'task.tags_changed':
				do_action( 'automator_clickup_task_tags_changed', $event, $event_id, $connection_id );
				return;
			case 'task.description_changed':
				do_action( 'automator_clickup_task_description_changed', $event, $event_id, $connection_id );
				return;
			case 'task.custom_field_changed':
				do_action( 'automator_clickup_task_custom_field_changed', $event, $event_id, $connection_id );
				return;
			case 'task.moved':
				do_action( 'automator_clickup_task_moved', $event, $event_id, $connection_id );
				return;
			case 'task.comment_posted':
				do_action( 'automator_clickup_task_comment_posted', $event, $event_id, $connection_id );
				return;
			case 'task.comment_updated':
				do_action( 'automator_clickup_task_comment_updated', $event, $event_id, $connection_id );
				return;
			case 'task.deleted':
				do_action( 'automator_clickup_task_deleted', $event, $event_id, $connection_id );
				return;
			case 'task.time_tracked':
				do_action( 'automator_clickup_task_time_tracked', $event, $event_id, $connection_id );
				return;
			case 'task.time_estimate_changed':
				do_action( 'automator_clickup_task_time_estimate_changed', $event, $event_id, $connection_id );
				return;
			case 'list.created':
				do_action( 'automator_clickup_list_created', $event, $event_id, $connection_id );
				return;
			case 'folder.created':
				do_action( 'automator_clickup_folder_created', $event, $event_id, $connection_id );
				return;
			case 'space.created':
				do_action( 'automator_clickup_space_created', $event, $event_id, $connection_id );
				return;
		}

		( $this->log )( sprintf( 'ClickUp event %s skipped: event_type %s is not a ClickUp trigger event.', $event_id, wp_json_encode( $type ) ) );
	}
}
