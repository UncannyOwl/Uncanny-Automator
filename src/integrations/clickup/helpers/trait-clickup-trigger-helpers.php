<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;

/**
 * What ClickUp's triggers ask of the helpers: Enable triggers, the Workspaces
 * the login reaches, the checks each event must pass, and the trigger fields
 * with their pickers.
 *
 * The platform watches a whole Workspace and delivers every change in it, so
 * the List, status, priority, tag and field a recipe picks are this site's
 * filter (Automator-Platform `app/Integrations/ClickUp/README.md`, "The
 * triggers"). "Any list" under a picked Folder means any List of that Folder:
 * an event names only its List, so the Folder's Lists are read (`list-lists`)
 * and kept for a few minutes.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
trait ClickUp_Trigger_Helpers {

	/**
	 * Whether ClickUp's triggers run: the platform reports configured targets for `clickup`, and the site turned on
	 * Enable triggers on the ClickUp settings page. The switch is stored as 'on'/'off' as well as booleans, as
	 * App_Webhooks stores it.
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return 0 < ( new Capability_Discovery() )->trigger_intent_version( 'clickup' )
			&& filter_var( automator_get_option( self::TRIGGERS_OPTION, false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The Workspaces the platform connection reaches, as it last listed them, or null while the site holds no list
	 * for this connection. Read from what the site kept, never from ClickUp: this runs on cron.
	 *
	 * @return array<string, true>|null
	 */
	public function reachable_workspaces() {
		$connection = $this->route()->connection();
		$ids        = null !== $connection ? ( new ClickUp_Workspaces() )->reachable( $connection->connection_id() ) : null;

		return null === $ids ? null : array_fill_keys( $ids, true );
	}

	/**
	 * Report a Workspace list the platform connection answered; a change in the Workspaces the triggers may watch
	 * sends the watched Workspaces again.
	 *
	 * @param array $teams ClickUp's `teams`.
	 *
	 * @return void
	 */
	public function observe_workspaces( array $teams ) {
		$connection = $this->route()->connection();
		if ( null === $connection ) {
			return;
		}

		if ( ( new ClickUp_Workspaces() )->observe_list( $connection->connection_id(), $teams ) ) {
			( new ClickUp_Trigger_Intent() )->on_recipe_changed();
		}
	}

	/**
	 * Whether a delivered event is the trigger's: its type, delivered on the connection the site uses, and of the
	 * Workspace the trigger watches.
	 *
	 * @param array  $trigger   The trigger, with its meta.
	 * @param mixed  $hook_args ( $event, $event_id, $connection_id ).
	 * @param string $type      The event type the trigger reads.
	 *
	 * @return bool
	 */
	public function event_is_for( $trigger, $hook_args, $type ) {
		$event = is_array( $hook_args ) ? ( $hook_args[0] ?? null ) : null;
		$named = is_array( $event ) ? ( $event['event_type'] ?? null ) : null;

		return is_string( $named ) && $named === $type
			&& $this->delivered_on_the_connection_in_use( $hook_args )
			&& $this->event_in_workspace( $trigger, $event );
	}

	/**
	 * Whether an event was delivered on the connection the site uses: an event of another connection (a login this
	 * site replaced, one it no longer holds) never runs a recipe.
	 *
	 * @param mixed $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function delivered_on_the_connection_in_use( $hook_args ) {
		$delivered = is_array( $hook_args ) && is_string( $hook_args[2] ?? null ) ? $hook_args[2] : '';
		if ( '' === $delivered ) {
			return false;
		}

		$in_use = $this->route()->connection();

		return null !== $in_use && $delivered === $in_use->connection_id();
	}

	/**
	 * Whether an event is of the Workspace the trigger watches.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function event_in_workspace( $trigger, $event ) {
		$team = self::meta( $trigger, 'TEAM' );

		return '' !== $team && is_scalar( $event['team_id'] ?? null ) && (string) $event['team_id'] === $team;
	}

	/**
	 * Whether an event's List is the one the trigger picked; "Any list" (-1) takes any List of the picked Folder.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function event_in_list( $trigger, $event ) {
		$wanted = self::meta( $trigger, 'LIST' );
		$list   = is_scalar( $event['list_id'] ?? null ) ? (string) $event['list_id'] : '';

		if ( '' === $list || '' === $wanted ) {
			return false;
		}
		if ( '-1' !== $wanted ) {
			return $wanted === $list;
		}

		return $this->list_in_folder( self::meta( $trigger, 'FOLDER' ), $list );
	}

	/**
	 * Whether an event's Space is the one the trigger picked; "Any space" (-1) takes every Space.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function event_in_space( $trigger, $event ) {
		$wanted = self::meta( $trigger, 'SPACE' );
		$space  = is_scalar( $event['space_id'] ?? null ) ? (string) $event['space_id'] : '';

		return '-1' === $wanted || ( '' !== $wanted && $wanted === $space );
	}

	/**
	 * Whether the status an event set is the one the trigger names, picked or typed in, ignoring case; "Any status"
	 * (-1) takes every status.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function status_matches( $trigger, $event ) {
		$wanted = self::chosen( $trigger, 'CLICKUP_STATUS' );
		$status = is_string( $event['status'] ?? null ) ? trim( $event['status'] ) : '';

		return '-1' === $wanted || ( '' !== $wanted && 0 === strcasecmp( $wanted, $status ) );
	}

	/**
	 * Whether an event set a closed status.
	 *
	 * @param array $event The event.
	 *
	 * @return bool
	 */
	public function status_is_closed( $event ) {
		return 'closed' === ( $event['status_type'] ?? null );
	}

	/**
	 * Whether the priority an event set is the one the trigger picked (1 urgent to 4 low), by its id, else its name;
	 * "Any priority" (-1) takes every change, a cleared one included.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function priority_matches( $trigger, $event ) {
		$wanted = self::meta( $trigger, 'CLICKUP_PRIORITY' );
		if ( '-1' === $wanted ) {
			return true;
		}

		$names = array(
			'1' => 'urgent',
			'2' => 'high',
			'3' => 'normal',
			'4' => 'low',
		);
		if ( ! isset( $names[ $wanted ] ) ) {
			return false;
		}

		$id   = is_scalar( $event['priority_id'] ?? null ) ? (string) $event['priority_id'] : '';
		$name = is_string( $event['priority'] ?? null ) ? strtolower( trim( $event['priority'] ) ) : '';

		return '' !== $id ? $wanted === $id : $names[ $wanted ] === $name;
	}

	/**
	 * Whether an assignee change is the direction the trigger picked; "Any" (-1) takes both.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function assignee_change_matches( $trigger, $event ) {
		$wanted = self::meta( $trigger, 'CLICKUP_CHANGE' );
		$change = $event['change'] ?? null;

		return in_array( $change, array( 'added', 'removed' ), true ) && ( '-1' === $wanted || $wanted === $change );
	}

	/**
	 * The tags a tag change added or removed that the trigger's tag and direction take, ignoring case: "Any tag"
	 * (-1) takes every tag, "Any" direction (-1) both.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return array{0: string, 1: string} The tag and the direction matched; empty when none.
	 */
	public function tag_change( $trigger, $event ) {
		$tag    = self::chosen( $trigger, 'CLICKUP_TAG' );
		$wanted = self::meta( $trigger, 'CLICKUP_CHANGE' );

		$members = array(
			'added'   => 'added_tags',
			'removed' => 'removed_tags',
		);
		foreach ( $members as $change => $member ) {
			if ( '-1' !== $wanted && $wanted !== $change ) {
				continue;
			}
			foreach ( is_array( $event[ $member ] ?? null ) ? $event[ $member ] : array() as $name ) {
				if ( is_string( $name ) && '' !== trim( $name ) && ( '-1' === $tag || 0 === strcasecmp( $tag, trim( $name ) ) ) ) {
					return array( trim( $name ), $change );
				}
			}
		}

		return array( '', '' );
	}

	/**
	 * Whether the custom field an event changed is the one the trigger picked; "Any custom field" (-1) takes every
	 * field.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function custom_field_matches( $trigger, $event ) {
		$wanted = self::meta( $trigger, 'CLICKUP_CUSTOM_FIELD' );
		$field  = is_scalar( $event['custom_field_id'] ?? null ) ? (string) $event['custom_field_id'] : '';

		return '' !== $field && ( '-1' === $wanted || $wanted === $field );
	}

	/**
	 * A time ClickUp's event gives (RFC 3339, UTC), in the site's date and time format and time zone; '' when there
	 * is none, and the value as it is when it can't be read as a time.
	 *
	 * @param mixed $value The time.
	 *
	 * @return string
	 */
	public function date_time_text( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );
		if ( false === $timestamp ) {
			return $value;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * The List field's token for the List an event carried: the List's name as the event gives it; else, with "Any
	 * list" saved, its name as the picked Folder's Lists hold it (the copy read to match the event), or its id when
	 * that can't be read. '' leaves the saved choice, which names the one List a picked List takes.
	 *
	 * @param array $trigger The trigger.
	 * @param mixed $event   The event.
	 *
	 * @return string
	 */
	public function event_list_token( $trigger, $event ) {
		$event = is_array( $event ) ? $event : array();
		$list  = is_scalar( $event['list_id'] ?? null ) ? trim( (string) $event['list_id'] ) : '';
		$name  = is_string( $event['list_name'] ?? null ) ? trim( $event['list_name'] ) : '';

		if ( '' === $list || '' !== $name ) {
			return '' === $list ? '' : $name;
		}
		if ( '-1' !== self::meta( $trigger, 'LIST' ) ) {
			return '';
		}

		$lists = $this->folder_lists( self::meta( $trigger, 'FOLDER' ), $list );

		return null !== $lists && isset( $lists[ $list ] ) ? (string) $lists[ $list ] : $list;
	}

	/**
	 * The Space field's token for the Space an event carried, with "Any space" saved: its name as the Workspace's
	 * Spaces hold it (read once and kept), or its id when that can't be read. '' leaves the saved choice, which names
	 * the one Space a picked Space takes.
	 *
	 * @param array $trigger The trigger.
	 * @param mixed $event   The event.
	 *
	 * @return string
	 */
	public function event_space_token( $trigger, $event ) {
		$event = is_array( $event ) ? $event : array();
		$space = is_scalar( $event['space_id'] ?? null ) ? trim( (string) $event['space_id'] ) : '';

		if ( '' === $space || '-1' !== self::meta( $trigger, 'SPACE' ) ) {
			return '';
		}

		$team       = self::meta( $trigger, 'TEAM' );
		$connection = $this->route()->connection();
		if ( '' === $team || null === $connection ) {
			return $space;
		}

		$spaces = $this->kept_names(
			'automator_clickup_team_spaces_' . md5( $connection->connection_id() . '|' . $team ),
			$space,
			function () use ( $team ) {
				return $this->api->read_team_spaces( $team );
			},
			sprintf( 'the Spaces of Workspace %s', $team )
		);

		return null !== $spaces && isset( $spaces[ $space ] ) ? (string) $spaces[ $space ] : $space;
	}

	/**
	 * Whether a List is one of a Folder's Lists, as the platform last listed them.
	 *
	 * @param string $folder  The Folder, as the Folder field saves it.
	 * @param string $list_id The List.
	 *
	 * @return bool
	 */
	private function list_in_folder( $folder, $list_id ) {
		$lists = $this->folder_lists( $folder, $list_id );

		return null !== $lists && isset( $lists[ $list_id ] );
	}

	/**
	 * A Folder's Lists, each name by its id, as the platform last listed them ({@see kept_names()}); null when there
	 * is no Folder or connection, or the read failed.
	 *
	 * @param string $folder  The Folder, as the Folder field saves it.
	 * @param string $list_id The List looked for.
	 *
	 * @return array<string, string>|null
	 */
	private function folder_lists( $folder, $list_id ) {
		$connection = $this->route()->connection();
		if ( '' === $folder || '-1' === $folder || null === $connection ) {
			return null;
		}

		return $this->kept_names(
			'automator_clickup_folder_lists_' . md5( $connection->connection_id() . '|' . $folder ),
			$list_id,
			function () use ( $folder ) {
				return $this->api->read_folder_lists( $folder );
			},
			sprintf( 'the Lists of Folder %s', $folder )
		);
	}

	/**
	 * Names by id the platform listed, kept five minutes. An id the kept copy doesn't hold is asked again once the copy
	 * is a minute old (a record created since); a failed read is never kept and gives null.
	 *
	 * @param string   $key  The transient.
	 * @param string   $id   The id looked for.
	 * @param callable $read Reads the names by id; throws when the read fails.
	 * @param string   $what What is read, for the log.
	 *
	 * @return array<string, string>|null
	 */
	private function kept_names( $key, $id, callable $read, $what ) {
		$kept  = get_transient( $key );
		$age   = is_array( $kept ) && is_int( $kept['read_at'] ?? null ) ? time() - $kept['read_at'] : PHP_INT_MAX;
		$names = is_array( $kept ) && is_array( $kept['names'] ?? null ) ? $kept['names'] : null;

		if ( null !== $names && ( isset( $names[ $id ] ) || MINUTE_IN_SECONDS > $age ) ) {
			return $names;
		}

		try {
			$names = $read();
		} catch ( Exception $error ) {
			automator_log( sprintf( 'ClickUp could not read %s: %s', $what, $error->getMessage() ), 'ClickUp_Trigger_Helpers', true );
			return null;
		}

		set_transient(
			$key,
			array(
				'read_at' => time(),
				'names'   => $names,
			),
			5 * MINUTE_IN_SECONDS
		);

		return $names;
	}

	/**
	 * A saved field's value, trimmed; '' when it isn't there.
	 *
	 * @param mixed  $trigger The trigger.
	 * @param string $code    The field.
	 *
	 * @return string
	 */
	private static function meta( $trigger, $code ) {
		$meta = is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();

		return is_scalar( $meta[ $code ] ?? null ) ? trim( (string) $meta[ $code ] ) : '';
	}

	/**
	 * A field that takes a typed value: the value typed in when the field holds the custom-value marker.
	 *
	 * @param mixed  $trigger The trigger.
	 * @param string $code    The field.
	 *
	 * @return string
	 */
	private static function chosen( $trigger, $code ) {
		$value = self::meta( $trigger, $code );

		return 'automator_custom_value' === $value ? self::meta( $trigger, $code . '_custom' ) : $value;
	}

	////////////////////////////////////////////////////////////
	// Trigger fields
	////////////////////////////////////////////////////////////

	/**
	 * The Workspace a trigger watches: required, since the platform watches one named Workspace a target.
	 *
	 * @return array
	 */
	public function get_workspace_trigger_config() {
		return array(
			'option_code'           => 'TEAM',
			'label'                 => esc_html_x( 'Workspace', 'ClickUp', 'uncanny-automator' ),
			'description'           => esc_html_x( "Changes made before the Workspace is watched don't run this recipe.", 'ClickUp', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_load_config( 'teams' ),
		);
	}

	/**
	 * The Space a List is picked from, or, with "Any space", the Space an event names.
	 *
	 * @param bool $any Whether "Any space" is first.
	 *
	 * @return array
	 */
	public function get_space_trigger_config( $any = false ) {
		return array(
			'option_code'           => 'SPACE',
			'label'                 => esc_html_x( 'Space', 'ClickUp', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_parent_config( $any ? 'spaces_any' : 'spaces', array( 'TEAM' ) ),
		);
	}

	/**
	 * The Folder a List is picked from ("Folderless lists" first).
	 *
	 * @return array
	 */
	public function get_folder_trigger_config() {
		return array(
			'option_code'           => 'FOLDER',
			'label'                 => esc_html_x( 'Folder', 'ClickUp', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_parent_config( 'folders', array( 'SPACE' ) ),
		);
	}

	/**
	 * The List a trigger filters by, "Any list" first: any List of the picked Folder.
	 *
	 * @return array
	 */
	public function get_list_trigger_config() {
		return array(
			'option_code'           => 'LIST',
			'label'                 => esc_html_x( 'List', 'ClickUp', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_parent_config( 'lists_any', array( 'FOLDER' ) ),
		);
	}

	/**
	 * The Workspace, Space, Folder and List fields of a trigger that filters by a List.
	 *
	 * @return array[]
	 */
	public function get_list_trigger_fields() {
		return array(
			$this->get_workspace_trigger_config(),
			$this->get_space_trigger_config(),
			$this->get_folder_trigger_config(),
			$this->get_list_trigger_config(),
		);
	}

	/**
	 * The status a trigger waits for: the picked List's statuses, "Any status" first, or a status typed in.
	 *
	 * @return array
	 */
	public function get_status_trigger_config() {
		return array(
			'option_code'              => 'CLICKUP_STATUS',
			'label'                    => esc_html_x( 'Status', 'ClickUp', 'uncanny-automator' ),
			'input_type'               => 'select',
			'required'                 => true,
			'options'                  => array(),
			'supports_custom_value'    => true,
			'custom_value_description' => esc_html_x( 'Status name', 'ClickUp', 'uncanny-automator' ),
			'supports_tokens'          => false,
			'options_show_id'          => false,
			'relevant_tokens'          => array(),
			'remote_data'              => $this->remote_data_parent_config( 'list_statuses', array( 'LIST' ) ),
		);
	}

	/**
	 * The priority a trigger waits for, "Any priority" first.
	 *
	 * @return array
	 */
	public function get_priority_trigger_config() {
		return array(
			'option_code'           => 'CLICKUP_PRIORITY',
			'label'                 => esc_html_x( 'Priority', 'ClickUp', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(
				array(
					'value' => '-1',
					'text'  => esc_html_x( 'Any priority', 'ClickUp', 'uncanny-automator' ),
				),
				array(
					'value' => '1',
					'text'  => esc_html_x( 'Urgent', 'ClickUp', 'uncanny-automator' ),
				),
				array(
					'value' => '2',
					'text'  => esc_html_x( 'High', 'ClickUp', 'uncanny-automator' ),
				),
				array(
					'value' => '3',
					'text'  => esc_html_x( 'Normal', 'ClickUp', 'uncanny-automator' ),
				),
				array(
					'value' => '4',
					'text'  => esc_html_x( 'Low', 'ClickUp', 'uncanny-automator' ),
				),
			),
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'relevant_tokens'       => array(),
		);
	}

	/**
	 * Added to, removed from, or either.
	 *
	 * @return array
	 */
	public function get_change_trigger_config() {
		return array(
			'option_code'           => 'CLICKUP_CHANGE',
			'label'                 => esc_html_x( 'Change', 'ClickUp', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(
				array(
					'value' => '-1',
					'text'  => esc_html_x( 'Added to or removed from', 'ClickUp', 'uncanny-automator' ),
				),
				array(
					'value' => 'added',
					'text'  => esc_html_x( 'Added to', 'ClickUp', 'uncanny-automator' ),
				),
				array(
					'value' => 'removed',
					'text'  => esc_html_x( 'Removed from', 'ClickUp', 'uncanny-automator' ),
				),
			),
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'relevant_tokens'       => array(),
		);
	}

	/**
	 * The tag a trigger waits for: the picked Space's tags, "Any tag" first, or a tag typed in.
	 *
	 * @return array
	 */
	public function get_tag_trigger_config() {
		return array(
			'option_code'              => 'CLICKUP_TAG',
			'label'                    => esc_html_x( 'Tag', 'ClickUp', 'uncanny-automator' ),
			'input_type'               => 'select',
			'required'                 => true,
			'options'                  => array(),
			'supports_custom_value'    => true,
			'custom_value_description' => esc_html_x( 'Tag name', 'ClickUp', 'uncanny-automator' ),
			'supports_tokens'          => false,
			'options_show_id'          => false,
			'relevant_tokens'          => array(),
			'remote_data'              => $this->remote_data_parent_config( 'space_tags', array( 'SPACE' ) ),
		);
	}

	/**
	 * The custom field a trigger waits for: the picked List's fields, "Any custom field" first.
	 *
	 * @return array
	 */
	public function get_custom_field_trigger_config() {
		return array(
			'option_code'           => 'CLICKUP_CUSTOM_FIELD',
			'label'                 => esc_html_x( 'Custom field', 'ClickUp', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_parent_config( 'list_custom_fields', array( 'LIST' ) ),
		);
	}

	////////////////////////////////////////////////////////////
	// Trigger pickers
	////////////////////////////////////////////////////////////

	/**
	 * The picked Workspace's Spaces with "Any space" first.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The request.
	 *
	 * @return array
	 */
	protected function remote_data_get_spaces_any( $request ): array {
		$team = $request->get_field_value( 'TEAM' );

		return $this->remote_data_success( array_merge( array( self::any_option( esc_html_x( 'Any space', 'ClickUp', 'uncanny-automator' ) ) ), '' !== $team ? $this->api->get_spaces( $team ) : array() ) );
	}

	/**
	 * The picked Folder's Lists with "Any list" first.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The request.
	 *
	 * @return array
	 */
	protected function remote_data_get_lists_any( $request ): array {
		$folder = $request->get_field_value( 'FOLDER' );
		$lists  = '' !== $folder ? $this->api->get_lists( $folder ) : array();

		return $this->remote_data_success( array_merge( array( self::any_option( esc_html_x( 'Any list', 'ClickUp', 'uncanny-automator' ) ) ), $lists ) );
	}

	/**
	 * The picked List's statuses with "Any status" first; "Any list" offers only "Any status" (or a status typed in).
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The request.
	 *
	 * @return array
	 */
	protected function remote_data_get_list_statuses( $request ): array {
		$options = array( self::any_option( esc_html_x( 'Any status', 'ClickUp', 'uncanny-automator' ) ) );
		$list    = $request->get_field_value( 'LIST' );

		if ( '' === $list || '-1' === $list ) {
			return $this->remote_data_success( $options );
		}

		try {
			foreach ( $this->api->read_list_statuses( $list ) as $status ) {
				$options[] = array(
					'value' => $status['status'],
					'text'  => $status['status'],
				);
			}
		} catch ( Exception $error ) {
			return $this->remote_data_error( $error->getMessage() );
		}

		return $this->remote_data_success( $options );
	}

	/**
	 * The picked Space's tags with "Any tag" first.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The request.
	 *
	 * @return array
	 */
	protected function remote_data_get_space_tags( $request ): array {
		$options = array( self::any_option( esc_html_x( 'Any tag', 'ClickUp', 'uncanny-automator' ) ) );
		$space   = $request->get_field_value( 'SPACE' );

		if ( '' === $space ) {
			return $this->remote_data_success( $options );
		}

		try {
			foreach ( $this->api->read_space_tags( $space ) as $tag ) {
				$options[] = array(
					'value' => $tag,
					'text'  => $tag,
				);
			}
		} catch ( Exception $error ) {
			return $this->remote_data_error( $error->getMessage() );
		}

		return $this->remote_data_success( $options );
	}

	/**
	 * The picked List's custom fields with "Any custom field" first; "Any list" offers only "Any custom field".
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The request.
	 *
	 * @return array
	 */
	protected function remote_data_get_list_custom_fields( $request ): array {
		$options = array( self::any_option( esc_html_x( 'Any custom field', 'ClickUp', 'uncanny-automator' ) ) );
		$list    = $request->get_field_value( 'LIST' );

		if ( '' === $list || '-1' === $list ) {
			return $this->remote_data_success( $options );
		}

		try {
			foreach ( $this->api->read_list_custom_fields( $list ) as $field ) {
				$options[] = array(
					'value' => $field['field_id'],
					'text'  => $field['name'],
				);
			}
		} catch ( Exception $error ) {
			return $this->remote_data_error( $error->getMessage() );
		}

		return $this->remote_data_success( $options );
	}

	/**
	 * An "Any …" option.
	 *
	 * @param string $text Its label.
	 *
	 * @return array{value: string, text: string}
	 */
	private static function any_option( $text ) {
		return array(
			'value' => '-1',
			'text'  => $text,
		);
	}
}
