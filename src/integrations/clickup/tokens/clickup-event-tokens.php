<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * The tokens of ClickUp's triggers, from the event the platform delivers
 * (`{schema_version: 1, events: [event]}`; Automator-Platform
 * `app/Integrations/ClickUp/Triggers/ClickUpEventBody.php`, `openapi.yaml`
 * `ClickUpTriggerEvents`). Every event carries the head; each trigger adds the
 * members of its row. One token per member, lists joined with ", ", yes/no
 * values as Yes or No, times in the site's date and time format (R23).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
class ClickUp_Event_Tokens {

	/**
	 * The members every event carries: id => [event member, label, token type, format].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private static function head() {
		return array(
			'EVENT_TYPE'                => array( 'event_type', esc_html_x( 'Event type', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'OCCURRED_AT'               => array( 'occurred_at', esc_html_x( 'Date', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
			'TEAM_ID'                   => array( 'team_id', esc_html_x( 'Workspace ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'TEAM_NAME'                 => array( 'team_name', esc_html_x( 'Workspace name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'TASK_ID'                   => array( 'task_id', esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'LIST_ID'                   => array( 'list_id', esc_html_x( 'List ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'CLICKUP_EVENT'             => array( 'clickup_event', esc_html_x( 'ClickUp event', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'HISTORY_FIELD'             => array( 'history_field', esc_html_x( 'Changed field', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'CHANGE_ID'                 => array( 'change_id', esc_html_x( 'Change ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'ACTED_BY_USER_ID'          => array( 'acted_by_user_id', esc_html_x( 'Changed by user ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'ACTED_BY_USERNAME'         => array( 'acted_by_username', esc_html_x( 'Changed by username', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'MADE_BY_CONNECTED_ACCOUNT' => array( 'made_by_connected_account', esc_html_x( 'Made by the connected account', 'ClickUp', 'uncanny-automator' ), 'text', 'yes_no' ),
			'CHANGE_SOURCE'             => array( 'change_source', esc_html_x( 'Change source', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
		);
	}

	/**
	 * The members of each event type beyond the head.
	 *
	 * @param string $type The event type.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private static function own( $type ) {
		switch ( $type ) {
			case 'task.created':
				return self::task();
			case 'task.renamed':
				return array(
					'PREVIOUS_NAME' => array( 'previous_name', esc_html_x( 'Previous task name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'NAME'          => array( 'name', esc_html_x( 'Task name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
				);
			case 'task.status_changed':
				return array(
					'PREVIOUS_STATUS'      => array( 'previous_status', esc_html_x( 'Previous status', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'PREVIOUS_STATUS_TYPE' => array( 'previous_status_type', esc_html_x( 'Previous status type', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'STATUS'               => array( 'status', esc_html_x( 'Status', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'STATUS_TYPE'          => array( 'status_type', esc_html_x( 'Status type', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
				);
			case 'task.assignees_changed':
				return array(
					'CHANGE'            => array( 'change', esc_html_x( 'Change', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'ASSIGNEE_USER_ID'  => array( 'assignee_user_id', esc_html_x( 'Assignee user ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'ASSIGNEE_USERNAME' => array( 'assignee_username', esc_html_x( 'Assignee username', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'ASSIGNEE_EMAIL'    => array( 'assignee_email', esc_html_x( 'Assignee email', 'ClickUp', 'uncanny-automator' ), 'email', 'text' ),
				);
			case 'task.due_date_changed':
				return array(
					'PREVIOUS_DUE_DATE' => array( 'previous_due_date', esc_html_x( 'Previous due date', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
					'DUE_DATE'          => array( 'due_date', esc_html_x( 'Due date', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
					'DUE_DATE_HAS_TIME' => array( 'due_date_has_time', esc_html_x( 'Due date has a time', 'ClickUp', 'uncanny-automator' ), 'text', 'yes_no' ),
				);
			case 'task.priority_changed':
				return array(
					'PREVIOUS_PRIORITY'    => array( 'previous_priority', esc_html_x( 'Previous priority', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'PREVIOUS_PRIORITY_ID' => array( 'previous_priority_id', esc_html_x( 'Previous priority ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'PRIORITY'             => array( 'priority', esc_html_x( 'Priority', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'PRIORITY_ID'          => array( 'priority_id', esc_html_x( 'Priority ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
				);
			case 'task.tags_changed':
				return array(
					'TAGS'          => array( 'tags', esc_html_x( 'Tags', 'ClickUp', 'uncanny-automator' ), 'text', 'list' ),
					'PREVIOUS_TAGS' => array( 'previous_tags', esc_html_x( 'Previous tags', 'ClickUp', 'uncanny-automator' ), 'text', 'list' ),
					'ADDED_TAGS'    => array( 'added_tags', esc_html_x( 'Added tags', 'ClickUp', 'uncanny-automator' ), 'text', 'list' ),
					'REMOVED_TAGS'  => array( 'removed_tags', esc_html_x( 'Removed tags', 'ClickUp', 'uncanny-automator' ), 'text', 'list' ),
				);
			case 'task.description_changed':
				return array(
					'DESCRIPTION' => array( 'description', esc_html_x( 'Description', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
				);
			case 'task.custom_field_changed':
				return array(
					'CUSTOM_FIELD_ID'   => array( 'custom_field_id', esc_html_x( 'Custom field ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'CUSTOM_FIELD_NAME' => array( 'custom_field_name', esc_html_x( 'Custom field name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'CUSTOM_FIELD_TYPE' => array( 'custom_field_type', esc_html_x( 'Custom field type', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'PREVIOUS_VALUE'    => array( 'previous_value', esc_html_x( 'Previous value', 'ClickUp', 'uncanny-automator' ), 'text', 'value' ),
					'VALUE'             => array( 'value', esc_html_x( 'Value', 'ClickUp', 'uncanny-automator' ), 'text', 'value' ),
				);
			case 'task.moved':
				return array(
					'PREVIOUS_LIST_ID'   => array( 'previous_list_id', esc_html_x( 'Previous list ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'PREVIOUS_LIST_NAME' => array( 'previous_list_name', esc_html_x( 'Previous list name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'LIST_NAME'          => array( 'list_name', esc_html_x( 'List name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
				);
			case 'task.comment_posted':
			case 'task.comment_updated':
				return array(
					'COMMENT_ID'   => array( 'comment_id', esc_html_x( 'Comment ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'COMMENT_TEXT' => array( 'comment_text', esc_html_x( 'Comment text', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
				);
			case 'task.time_tracked':
				return array(
					'INTERVAL_ID'    => array( 'interval_id', esc_html_x( 'Time entry ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'INTERVAL_START' => array( 'interval_start', esc_html_x( 'Time entry start', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
					'INTERVAL_END'   => array( 'interval_end', esc_html_x( 'Time entry end', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
					'DURATION_MS'    => array( 'duration_ms', esc_html_x( 'Duration (milliseconds)', 'ClickUp', 'uncanny-automator' ), 'int', 'int' ),
				);
			case 'task.time_estimate_changed':
				return array(
					'PREVIOUS_TIME_ESTIMATE_MS' => array( 'previous_time_estimate_ms', esc_html_x( 'Previous time estimate (milliseconds)', 'ClickUp', 'uncanny-automator' ), 'int', 'int' ),
					'TIME_ESTIMATE_MS'          => array( 'time_estimate_ms', esc_html_x( 'Time estimate (milliseconds)', 'ClickUp', 'uncanny-automator' ), 'int', 'int' ),
				);
			case 'list.created':
				return array(
					'LIST_NAME' => array( 'list_name', esc_html_x( 'List name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'FOLDER_ID' => array( 'folder_id', esc_html_x( 'Folder ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'SPACE_ID'  => array( 'space_id', esc_html_x( 'Space ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
				);
			case 'folder.created':
				return array(
					'FOLDER_ID'   => array( 'folder_id', esc_html_x( 'Folder ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'FOLDER_NAME' => array( 'folder_name', esc_html_x( 'Folder name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'SPACE_ID'    => array( 'space_id', esc_html_x( 'Space ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
				);
			case 'space.created':
				return array(
					'SPACE_ID'   => array( 'space_id', esc_html_x( 'Space ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
					'SPACE_NAME' => array( 'space_name', esc_html_x( 'Space name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
				);
		}

		return array();
	}

	/**
	 * A task read back (`ClickUpTask`), as a task created carries it. The assignees, custom fields and checklists are
	 * each a few tokens, one per member.
	 *
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private static function task() {
		return array(
			'TASK_ID'          => array( 'task_id', esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'CUSTOM_ID'        => array( 'custom_id', esc_html_x( 'Custom task ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'NAME'             => array( 'name', esc_html_x( 'Task name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'DESCRIPTION'      => array( 'description', esc_html_x( 'Description', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'STATUS'           => array( 'status', esc_html_x( 'Status', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'STATUS_TYPE'      => array( 'status_type', esc_html_x( 'Status type', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'PRIORITY'         => array( 'priority', esc_html_x( 'Priority', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'PRIORITY_ID'      => array( 'priority_id', esc_html_x( 'Priority ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'ASSIGNEE_IDS'     => array( 'assignees', esc_html_x( 'Assignee user IDs', 'ClickUp', 'uncanny-automator' ), 'text', 'list:user_id' ),
			'ASSIGNEES'        => array( 'assignees', esc_html_x( 'Assignee usernames', 'ClickUp', 'uncanny-automator' ), 'text', 'list:username' ),
			'ASSIGNEE_EMAILS'  => array( 'assignees', esc_html_x( 'Assignee emails', 'ClickUp', 'uncanny-automator' ), 'text', 'list:email' ),
			'TAGS'             => array( 'tags', esc_html_x( 'Tags', 'ClickUp', 'uncanny-automator' ), 'text', 'list' ),
			'DUE_DATE'         => array( 'due_date', esc_html_x( 'Due date', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
			'START_DATE'       => array( 'start_date', esc_html_x( 'Start date', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
			'DATE_CREATED'     => array( 'date_created', esc_html_x( 'Date created', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
			'DATE_UPDATED'     => array( 'date_updated', esc_html_x( 'Date updated', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
			'DATE_CLOSED'      => array( 'date_closed', esc_html_x( 'Date closed', 'ClickUp', 'uncanny-automator' ), 'text', 'date' ),
			'TIME_ESTIMATE_MS' => array( 'time_estimate_ms', esc_html_x( 'Time estimate (milliseconds)', 'ClickUp', 'uncanny-automator' ), 'int', 'int' ),
			'URL'              => array( 'url', esc_html_x( 'Task URL', 'ClickUp', 'uncanny-automator' ), 'url', 'text' ),
			'PARENT_TASK_ID'   => array( 'parent_task_id', esc_html_x( 'Parent task ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'LIST_ID'          => array( 'list_id', esc_html_x( 'List ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'LIST_NAME'        => array( 'list_name', esc_html_x( 'List name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'FOLDER_ID'        => array( 'folder_id', esc_html_x( 'Folder ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'FOLDER_NAME'      => array( 'folder_name', esc_html_x( 'Folder name', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'SPACE_ID'         => array( 'space_id', esc_html_x( 'Space ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'TEAM_ID'          => array( 'team_id', esc_html_x( 'Workspace ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'CREATOR_USER_ID'  => array( 'creator_user_id', esc_html_x( 'Creator user ID', 'ClickUp', 'uncanny-automator' ), 'text', 'text' ),
			'CUSTOM_FIELDS'    => array( 'custom_fields', esc_html_x( 'Custom fields', 'ClickUp', 'uncanny-automator' ), 'text', 'custom_fields' ),
			'CHECKLIST_IDS'    => array( 'checklists', esc_html_x( 'Checklist IDs', 'ClickUp', 'uncanny-automator' ), 'text', 'list:checklist_id' ),
			'CHECKLISTS'       => array( 'checklists', esc_html_x( 'Checklists', 'ClickUp', 'uncanny-automator' ), 'text', 'list:name' ),
			'CHECKLIST_ITEMS'  => array( 'checklists', esc_html_x( 'Checklist items', 'ClickUp', 'uncanny-automator' ), 'text', 'checklist_items' ),
			'SUBTASK_IDS'      => array( 'subtasks', esc_html_x( 'Subtask IDs', 'ClickUp', 'uncanny-automator' ), 'text', 'list:task_id' ),
			'SUBTASKS'         => array( 'subtasks', esc_html_x( 'Subtasks', 'ClickUp', 'uncanny-automator' ), 'text', 'list:name' ),
		);
	}

	/**
	 * The tokens of an event type's trigger: the head, then its own members.
	 *
	 * @param string $type The event type.
	 *
	 * @return array[]
	 */
	public static function define( $type ) {
		$defined = array();
		foreach ( array_merge( self::head(), self::own( $type ) ) as $id => $token ) {
			$defined[] = array(
				'tokenId'   => $id,
				'tokenName' => $token[1],
				'tokenType' => $token[2],
			);
		}

		return $defined;
	}

	/**
	 * The values of an event type's tokens, every one present: '' or 0 when the event carries nothing.
	 *
	 * @param string   $type  The event type.
	 * @param mixed    $event The event the fanout passed.
	 * @param callable $date  Formats an RFC 3339 time for the site.
	 *
	 * @return array<string, string|int>
	 */
	public static function hydrate( $type, $event, callable $date ) {
		$event  = is_array( $event ) ? $event : array();
		$values = array();

		foreach ( array_merge( self::head(), self::own( $type ) ) as $id => $token ) {
			$values[ $id ] = self::value( $event[ $token[0] ] ?? null, $token[3], $date );
		}

		return $values;
	}

	/**
	 * One member as its token holds it.
	 *
	 * @param mixed    $value  The member.
	 * @param string   $format How the token holds it.
	 * @param callable $date   Formats an RFC 3339 time for the site.
	 *
	 * @return string|int
	 */
	private static function value( $value, $format, callable $date ) {
		if ( 0 === strpos( $format, 'list:' ) ) {
			return self::column( $value, substr( $format, 5 ) );
		}

		switch ( $format ) {
			case 'int':
				return is_numeric( $value ) ? (int) $value : 0;
			case 'date':
				return (string) $date( is_string( $value ) ? $value : '' );
			case 'yes_no':
				return true === $value ? esc_html_x( 'Yes', 'ClickUp', 'uncanny-automator' ) : esc_html_x( 'No', 'ClickUp', 'uncanny-automator' );
			case 'list':
				return self::join( is_array( $value ) ? $value : array() );
			case 'value':
				return self::flatten( $value );
			case 'custom_fields':
				return self::custom_fields( $value );
			case 'checklist_items':
				return self::checklist_items( $value );
		}

		return is_scalar( $value ) && ! is_bool( $value ) ? (string) $value : '';
	}

	/**
	 * One member of each object in a list, joined.
	 *
	 * @param mixed  $entries The list.
	 * @param string $member  The member.
	 *
	 * @return string
	 */
	private static function column( $entries, $member ) {
		$values = array();
		foreach ( is_array( $entries ) ? $entries : array() as $entry ) {
			$values[] = is_array( $entry ) ? ( $entry[ $member ] ?? '' ) : '';
		}

		return self::join( $values );
	}

	/**
	 * Scalars joined with ", ", empty ones left out.
	 *
	 * @param array $values The values.
	 *
	 * @return string
	 */
	private static function join( array $values ) {
		$texts = array();
		foreach ( $values as $value ) {
			if ( is_scalar( $value ) && ! is_bool( $value ) && '' !== trim( (string) $value ) ) {
				$texts[] = trim( (string) $value );
			}
		}

		return implode( ', ', $texts );
	}

	/**
	 * A custom field's value as ClickUp gives it (not normalised), as one line: a scalar as text, yes/no as Yes or
	 * No, a list joined, each object in it by its name, username, email, label or id.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public static function flatten( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? esc_html_x( 'Yes', 'ClickUp', 'uncanny-automator' ) : esc_html_x( 'No', 'ClickUp', 'uncanny-automator' );
		}
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		if ( ! is_array( $value ) ) {
			return '';
		}

		$entries = array_values( $value ) === $value ? $value : array( $value );
		$texts   = array();
		foreach ( $entries as $entry ) {
			if ( is_array( $entry ) ) {
				foreach ( array( 'name', 'username', 'email', 'label', 'value', 'id' ) as $member ) {
					if ( is_scalar( $entry[ $member ] ?? null ) && '' !== (string) $entry[ $member ] ) {
						$entry = $entry[ $member ];
						break;
					}
				}
			}
			$texts[] = is_scalar( $entry ) ? $entry : '';
		}

		return self::join( $texts );
	}

	/**
	 * Each custom field as "name: value", joined.
	 *
	 * @param mixed $fields The task's `custom_fields`.
	 *
	 * @return string
	 */
	private static function custom_fields( $fields ) {
		$pairs = array();
		foreach ( is_array( $fields ) ? $fields : array() as $field ) {
			$name  = is_array( $field ) && is_string( $field['name'] ?? null ) ? trim( $field['name'] ) : '';
			$value = is_array( $field ) ? self::flatten( $field['value'] ?? null ) : '';
			if ( '' !== $name && '' !== $value ) {
				$pairs[] = $name . ': ' . $value;
			}
		}

		return implode( ', ', $pairs );
	}

	/**
	 * Each checklist item as "checklist: item", joined.
	 *
	 * @param mixed $checklists The task's `checklists`.
	 *
	 * @return string
	 */
	private static function checklist_items( $checklists ) {
		$pairs = array();
		foreach ( is_array( $checklists ) ? $checklists : array() as $checklist ) {
			$name  = is_array( $checklist ) && is_string( $checklist['name'] ?? null ) ? trim( $checklist['name'] ) : '';
			$items = is_array( $checklist ) && is_array( $checklist['items'] ?? null ) ? $checklist['items'] : array();
			foreach ( $items as $item ) {
				$item_name = is_array( $item ) && is_string( $item['name'] ?? null ) ? trim( $item['name'] ) : '';
				if ( '' !== $item_name ) {
					$pairs[] = ( '' !== $name ? $name . ': ' : '' ) . $item_name;
				}
			}
		}

		return implode( ', ', $pairs );
	}
}
