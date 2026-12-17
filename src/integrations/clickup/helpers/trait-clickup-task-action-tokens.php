<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * A task's tokens, from the one task the platform answers (`ClickUpTask`: Automator-Platform
 * `app/Integrations/ClickUp/openapi.yaml`, d21ac374b), for every action that answers a task. Ids are text and times
 * RFC 3339 UTC to the millisecond, as the platform gives them; lists read as one line joined with ", " (R23).
 * For an action that uses {@see ClickUp_V3_Action}.
 *
 * @since 8.3.0
 */
trait ClickUp_Task_Action_Tokens {

	/**
	 * The task's tokens.
	 *
	 * @return array
	 */
	protected function task_tokens(): array {
		$tokens = array(
			'TASK_ID'              => array( esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_CUSTOM_ID'       => array( esc_html_x( 'Task custom ID', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_NAME'            => array( esc_html_x( 'Task name', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_DESCRIPTION'     => array( esc_html_x( 'Task description', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_STATUS'          => array( esc_html_x( 'Task status', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_STATUS_TYPE'     => array( esc_html_x( 'Task status type', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_PRIORITY'        => array( esc_html_x( 'Task priority', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_PRIORITY_ID'     => array( esc_html_x( 'Task priority ID', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_ASSIGNEES'       => array( esc_html_x( 'Task assignees', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_ASSIGNEE_IDS'    => array( esc_html_x( 'Task assignee IDs', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_ASSIGNEE_EMAILS' => array( esc_html_x( 'Task assignee emails', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_TAGS'            => array( esc_html_x( 'Task tags', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_DUE_DATE'        => array( esc_html_x( 'Task due date', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_START_DATE'      => array( esc_html_x( 'Task start date', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_DATE_CREATED'    => array( esc_html_x( 'Task date created', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_DATE_UPDATED'    => array( esc_html_x( 'Task date updated', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_DATE_CLOSED'     => array( esc_html_x( 'Task date closed', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_TIME_ESTIMATE'   => array( esc_html_x( 'Task time estimate (milliseconds)', 'ClickUp', 'uncanny-automator' ), 'int' ),
			'TASK_URL'             => array( esc_html_x( 'Task URL', 'ClickUp', 'uncanny-automator' ), 'url' ),
			'TASK_PARENT_ID'       => array( esc_html_x( 'Parent task ID', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_LIST_ID'         => array( esc_html_x( 'List ID', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_LIST_NAME'       => array( esc_html_x( 'List name', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_FOLDER_ID'       => array( esc_html_x( 'Folder ID', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_FOLDER_NAME'     => array( esc_html_x( 'Folder name', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_SPACE_ID'        => array( esc_html_x( 'Space ID', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_TEAM_ID'         => array( esc_html_x( 'Team ID', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_CREATOR_ID'      => array( esc_html_x( 'Task creator ID', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_CUSTOM_FIELDS'   => array( esc_html_x( 'Task custom fields', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_CHECKLISTS'      => array( esc_html_x( 'Task checklists', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_CHECKLIST_IDS'   => array( esc_html_x( 'Task checklist IDs', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_SUBTASKS'        => array( esc_html_x( 'Task subtasks', 'ClickUp', 'uncanny-automator' ), 'text' ),
			'TASK_SUBTASK_IDS'     => array( esc_html_x( 'Task subtask IDs', 'ClickUp', 'uncanny-automator' ), 'text' ),
		);

		return array_map(
			static function ( array $token ): array {
				return array(
					'name' => $token[0],
					'type' => $token[1],
				);
			},
			$tokens
		);
	}

	/**
	 * The task's token values, every key present: '' or 0 for what the task does not hold.
	 *
	 * @param array $task The task, as the platform answers it.
	 *
	 * @return array
	 */
	protected function task_token_values( array $task ): array {
		$assignees  = self::list_of( $task['assignees'] ?? null );
		$checklists = self::list_of( $task['checklists'] ?? null );
		$subtasks   = self::list_of( $task['subtasks'] ?? null );

		return array(
			'TASK_ID'              => self::text( $task['task_id'] ?? '' ),
			'TASK_CUSTOM_ID'       => self::text( $task['custom_id'] ?? '' ),
			'TASK_NAME'            => self::text( $task['name'] ?? '' ),
			'TASK_DESCRIPTION'     => self::text( $task['description'] ?? '' ),
			'TASK_STATUS'          => self::text( $task['status'] ?? '' ),
			'TASK_STATUS_TYPE'     => self::text( $task['status_type'] ?? '' ),
			'TASK_PRIORITY'        => self::text( $task['priority'] ?? '' ),
			'TASK_PRIORITY_ID'     => self::text( $task['priority_id'] ?? '' ),
			'TASK_ASSIGNEES'       => self::joined( array_column( $assignees, 'username' ) ),
			'TASK_ASSIGNEE_IDS'    => self::joined( array_column( $assignees, 'user_id' ) ),
			'TASK_ASSIGNEE_EMAILS' => self::joined( array_column( $assignees, 'email' ) ),
			'TASK_TAGS'            => self::joined( self::list_of( $task['tags'] ?? null ) ),
			'TASK_DUE_DATE'        => self::text( $task['due_date'] ?? '' ),
			'TASK_START_DATE'      => self::text( $task['start_date'] ?? '' ),
			'TASK_DATE_CREATED'    => self::text( $task['date_created'] ?? '' ),
			'TASK_DATE_UPDATED'    => self::text( $task['date_updated'] ?? '' ),
			'TASK_DATE_CLOSED'     => self::text( $task['date_closed'] ?? '' ),
			'TASK_TIME_ESTIMATE'   => is_numeric( $task['time_estimate_ms'] ?? null ) ? (int) $task['time_estimate_ms'] : 0,
			'TASK_URL'             => self::text( $task['url'] ?? '' ),
			'TASK_PARENT_ID'       => self::text( $task['parent_task_id'] ?? '' ),
			'TASK_LIST_ID'         => self::text( $task['list_id'] ?? '' ),
			'TASK_LIST_NAME'       => self::text( $task['list_name'] ?? '' ),
			'TASK_FOLDER_ID'       => self::text( $task['folder_id'] ?? '' ),
			'TASK_FOLDER_NAME'     => self::text( $task['folder_name'] ?? '' ),
			'TASK_SPACE_ID'        => self::text( $task['space_id'] ?? '' ),
			'TASK_TEAM_ID'         => self::text( $task['team_id'] ?? '' ),
			'TASK_CREATOR_ID'      => self::text( $task['creator_user_id'] ?? '' ),
			'TASK_CUSTOM_FIELDS'   => self::custom_fields_text( self::list_of( $task['custom_fields'] ?? null ) ),
			'TASK_CHECKLISTS'      => self::joined( array_column( $checklists, 'name' ) ),
			'TASK_CHECKLIST_IDS'   => self::joined( array_column( $checklists, 'checklist_id' ) ),
			'TASK_SUBTASKS'        => self::joined( array_column( $subtasks, 'name' ) ),
			'TASK_SUBTASK_IDS'     => self::joined( array_column( $subtasks, 'task_id' ) ),
		);
	}

	/**
	 * Each custom field as "Name: value", joined with ", "; a value that is a list reads its items joined with " / ".
	 *
	 * @param array $fields The task's custom fields.
	 *
	 * @return string
	 */
	private static function custom_fields_text( array $fields ): string {
		$parts = array();

		foreach ( $fields as $field ) {
			$name = is_array( $field ) ? self::text( $field['name'] ?? '' ) : '';
			if ( '' === $name ) {
				continue;
			}
			$parts[] = $name . ': ' . self::value_text( $field['value'] ?? null );
		}

		return implode( ', ', $parts );
	}

	/**
	 * A list member, or an empty list.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array
	 */
	private static function list_of( $value ): array {
		return is_array( $value ) ? array_values(
			array_filter(
				$value,
				static function ( $item ) {
					return is_array( $item ) || is_scalar( $item );
				}
			)
		) : array();
	}

	/**
	 * Scalars joined with ", ", empty ones left out.
	 *
	 * @param array $values The values.
	 *
	 * @return string
	 */
	private static function joined( array $values ): string {
		return implode( ', ', array_filter( array_map( array( self::class, 'text' ), $values ), 'strlen' ) );
	}
}
