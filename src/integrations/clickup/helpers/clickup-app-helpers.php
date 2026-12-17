<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Exception;
use Uncanny_Automator\App_Integrations\App_Local_Token;
use Uncanny_Automator\App_Integrations\App_V3_Route;
use Uncanny_Automator\App_Integrations\App_V3_Route_Helpers;

/**
 * Class ClickUp_App_Helpers
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_Api_Caller $api
 */
class ClickUp_App_Helpers extends \Uncanny_Automator\App_Integrations\App_Helpers {

	use App_V3_Route_Helpers;
	use ClickUp_Trigger_Helpers;

	/**
	 * Enable triggers' option, read by the triggers' helpers and written by the settings page.
	 *
	 * @since 8.3.0
	 */
	const TRIGGERS_OPTION = 'automator_clickup_triggers_enabled';

	/**
	 * Field meta key constants.
	 */
	const META_TEAM     = 'TEAM';
	const META_SPACE    = 'SPACE';
	const META_FOLDER   = 'FOLDER';
	const META_LIST     = 'LIST';
	const META_TASK     = 'TASK';
	const META_ASSIGNEE = 'ASSIGNEE';
	const META_STATUS   = 'STATUS';
	const META_PRIORITY = 'PRIORITY';

	/**
	 * Set custom properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Preserve the existing option name from the legacy integration.
		$this->set_credentials_option_name( 'automator_clickup_client' );
	}

	////////////////////////////////////////////////////////////
	// Route
	////////////////////////////////////////////////////////////

	/**
	 * Where ClickUp's calls go: `/v3` on the take-over's connection, else `/v2` with the site's token.
	 *
	 * @since 8.3.0
	 *
	 * @return App_V3_Route
	 */
	protected function new_route(): App_V3_Route {
		return new ClickUp_Route();
	}

	/**
	 * The `/v2` sign-in, as the gate that deletes it once ClickUp is proven on `/v3` sees it.
	 *
	 * @since 8.3.0
	 *
	 * @return App_Local_Token
	 */
	protected function new_local_token(): App_Local_Token {
		return new ClickUp_Local_Token( $this, $this->api );
	}

	////////////////////////////////////////////////////////////
	// Account
	////////////////////////////////////////////////////////////

	/**
	 * The ClickUp user the site is connected as, for the settings page: the user the `/v2` sign-in stored with its
	 * token while the site holds it; else the user stored for display; else, on a site whose token the gate deleted,
	 * the user the platform connection reads as, read once and kept.
	 *
	 * @since 8.3.0
	 *
	 * @return array{user_id?: string, username?: string, email?: string, initials?: string, color?: string}
	 */
	public function get_account_info() {
		$profile = self::profile( automator_get_option( ClickUp_Route::LOCAL_TOKEN_OPTION, array() ) );
		if ( '' !== $profile['username'] ) {
			return $profile;
		}

		$stored = parent::get_account_info();
		if ( is_array( $stored ) && array() !== $stored ) {
			return $stored;
		}

		if ( null === $this->route()->connection() || ! $this->api instanceof ClickUp_Api_Caller ) {
			return array();
		}

		try {
			$user = $this->api->read_user();
		} catch ( Exception $e ) {
			return array();
		}

		$this->store_account_info( $user );

		return $user;
	}

	/**
	 * What the settings page shows of a ClickUp user, from the user ClickUp's `GET /user` answers (as the `/v2`
	 * sign-in stores it with the token).
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $user The user.
	 *
	 * @return array{user_id: string, username: string, email: string, initials: string, color: string}
	 */
	public static function profile( $user ) {
		$user = is_array( $user ) ? $user : array();

		return array(
			'user_id'  => is_scalar( $user['id'] ?? null ) ? (string) $user['id'] : '',
			'username' => is_string( $user['username'] ?? null ) ? $user['username'] : '',
			'email'    => is_string( $user['email'] ?? null ) ? $user['email'] : '',
			'initials' => is_string( $user['initials'] ?? null ) ? $user['initials'] : '',
			'color'    => is_string( $user['color'] ?? null ) ? $user['color'] : '',
		);
	}

	////////////////////////////////////////////////////////////
	// Recipe UI option config methods
	////////////////////////////////////////////////////////////

	/**
	 * Get list option config.
	 *
	 * @param string $option_code
	 *
	 * @return array
	 */
	public function get_list_option_config( $option_code = self::META_LIST ) {
		return array(
			'input_type'            => 'select',
			'option_code'           => $option_code,
			'label'                 => esc_html_x( 'List', 'ClickUp', 'uncanny-automator' ),
			'placeholder'           => esc_html_x( 'Select a list', 'ClickUp', 'uncanny-automator' ),
			'required'              => true,
			'supports_custom_value' => false,
			'options'               => array(),
			'options_show_id'       => false,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_parent_config( 'lists', array( self::META_FOLDER ) ),
		);
	}

	/**
	 * Get task option config.
	 *
	 * @param string $option_code  The option meta key (default TASK).
	 * @param string $listen_field The field to listen to (default LIST).
	 *
	 * @return array
	 */
	public function get_task_option_config( $option_code = self::META_TASK, $listen_field = self::META_LIST ) {
		return array(
			'input_type'               => 'select',
			'option_code'              => $option_code,
			'label'                    => esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' ),
			'placeholder'              => esc_html_x( 'Select a task', 'ClickUp', 'uncanny-automator' ),
			'required'                 => true,
			'options'                  => array(),
			'options_show_id'          => false,
			'relevant_tokens'          => array(),
			'supports_custom_value'    => true,
			'custom_value_description' => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
			'remote_data'              => $this->remote_data_parent_config( 'tasks', array( $listen_field ) ),
		);
	}

	/**
	 * Get assignee option config.
	 *
	 * @param string $option_code  The option meta key.
	 * @param string $listen_field The field to listen to.
	 *
	 * @return array
	 */
	public function get_assignee_option_config( $option_code = self::META_ASSIGNEE, $listen_field = self::META_LIST ) {
		return array(
			'input_type'               => 'select',
			'option_code'              => $option_code,
			'label'                    => esc_html_x( 'Assignee', 'ClickUp', 'uncanny-automator' ),
			'placeholder'              => esc_html_x( 'No assignee', 'ClickUp', 'uncanny-automator' ),
			'required'                 => false,
			'options'                  => array(),
			'options_show_id'          => false,
			'supports_custom_value'    => true,
			'custom_value_description' => esc_html_x( 'ClickUp User ID', 'ClickUp', 'uncanny-automator' ),
			'remote_data'              => $this->remote_data_parent_config( 'assignees_list', array( $listen_field ) ),
		);
	}

	/**
	 * Get status option config.
	 *
	 * @param string $option_code The option meta key.
	 *
	 * @return array
	 */
	public function get_status_option_config( $option_code = self::META_STATUS ) {
		return array(
			'input_type'            => 'select',
			'option_code'           => $option_code,
			'label'                 => esc_html_x( 'Status', 'ClickUp', 'uncanny-automator' ),
			'placeholder'           => esc_html_x( 'Select a status', 'ClickUp', 'uncanny-automator' ),
			'required'              => false,
			'supports_custom_value' => false,
			'options'               => array(),
			'options_show_id'       => false,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_parent_config( 'statuses', array( self::META_SPACE ) ),
		);
	}

	/**
	 * Get name option config.
	 *
	 * @param string $option_code The option meta key.
	 *
	 * @return array
	 */
	public function get_name_option_config( $option_code = 'NAME' ) {
		return array(
			'option_code' => $option_code,
			'label'       => esc_html_x( 'Name', 'ClickUp', 'uncanny-automator' ),
			'input_type'  => 'text',
			'required'    => true,
		);
	}

	/**
	 * Get tag option config.
	 *
	 * @param string $option_code The option meta key.
	 *
	 * @return array
	 */
	public function get_tag_option_config( $option_code ) {
		return array(
			'option_code'              => $option_code,
			'label'                    => esc_html_x( 'Tag', 'ClickUp', 'uncanny-automator' ),
			'input_type'               => 'text',
			'required'                 => true,
			'custom_value_description' => esc_html_x( 'Tag ID', 'ClickUp', 'uncanny-automator' ),
		);
	}

	/**
	 * Get priority option config.
	 *
	 * @param bool $include_update_options Whether to include __NO_UPDATE__ and __REMOVE__ options.
	 *
	 * @return array
	 */
	public function get_priority_option_config( $include_update_options = false ) {
		return array(
			'input_type'            => 'select',
			'option_code'           => self::META_PRIORITY,
			'label'                 => esc_html_x( 'Priority', 'ClickUp', 'uncanny-automator' ),
			'required'              => false,
			'options'               => $this->get_priority_options( $include_update_options ),
			'options_show_id'       => false,
			'supports_custom_value' => true,
		);
	}

	/**
	 * Get priority options (static list).
	 *
	 * @param bool $include_update_options Whether to include __NO_UPDATE__ and __REMOVE__ options.
	 *
	 * @return array
	 */
	public function get_priority_options( $include_update_options = false ) {
		$options = array();

		if ( $include_update_options ) {
			$options[] = array(
				'value' => '__NO_UPDATE__',
				'text'  => esc_html_x( 'Leave unchanged in ClickUp', 'ClickUp', 'uncanny-automator' ),
			);
			$options[] = array(
				'value' => '__REMOVE__',
				'text'  => esc_html_x( 'Remove priority', 'ClickUp', 'uncanny-automator' ),
			);
		}

		$options[] = array(
			'value' => '0',
			'text'  => esc_html_x( 'No priority', 'ClickUp', 'uncanny-automator' ),
		);
		$options[] = array(
			'value' => '4',
			'text'  => esc_html_x( 'Low', 'ClickUp', 'uncanny-automator' ),
		);
		$options[] = array(
			'value' => '3',
			'text'  => esc_html_x( 'Normal', 'ClickUp', 'uncanny-automator' ),
		);
		$options[] = array(
			'value' => '2',
			'text'  => esc_html_x( 'High', 'ClickUp', 'uncanny-automator' ),
		);
		$options[] = array(
			'value' => '1',
			'text'  => esc_html_x( 'Urgent', 'ClickUp', 'uncanny-automator' ),
		);

		return $options;
	}

	////////////////////////////////////////////////////////////
	// Caching
	////////////////////////////////////////////////////////////

	/**
	 * Get cached option data if still valid.
	 *
	 * Returns the cached data array when valid and not expired,
	 * or null when a fresh API fetch is needed.
	 *
	 * @param string $suffix  The option key suffix (e.g. 'spaces_123').
	 * @param bool   $refresh Caller-supplied refresh flag (typically `$request->is_refresh()`).
	 *                        When true, bypasses the cache and forces a fetch.
	 *
	 * @return array|null Cached data or null if a fetch is needed.
	 */
	private function get_cached_option_data( $suffix, $refresh = false ) {
		if ( $refresh ) {
			return null;
		}

		$cached = $this->get_app_option( $this->get_option_key( $suffix ) );
		if ( ! empty( $cached['data'] ) && ! $cached['refresh'] ) {
			return $cached['data'];
		}

		return null;
	}

	/**
	 * Save option data from an API response to the cache.
	 *
	 * Only persists non-empty data to avoid caching failed or empty responses.
	 *
	 * @param string $suffix The option key suffix (e.g. 'spaces_123').
	 * @param array  $data   The formatted option data to cache.
	 *
	 * @return void
	 */
	private function save_option_data_to_cache( $suffix, $data ) {
		if ( ! empty( $data ) ) {
			$this->save_app_option( $this->get_option_key( $suffix ), $data );
		}
	}

	////////////////////////////////////////////////////////////
	// Remote-data REST handlers
	//
	// Reachable via POST /wp-json/uap/v2/remote-data/clickup/{data},
	// where {data} matches the suffix on the method name. Dispatched
	// through Abstract_Helpers::process_remote_data_request().
	////////////////////////////////////////////////////////////

	/**
	 * Fetch teams (workspaces).
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_teams( $request ): array {
		// Not `workspaces`: that option is the Workspace record the triggers read (ClickUp_Workspaces::OPTION).
		$cached = $this->get_cached_option_data( 'picker_workspaces', $request->is_refresh() );

		if ( null !== $cached ) {
			return $this->remote_data_success( $cached );
		}

		$teams = $this->api->get_team_workspaces();
		$this->save_option_data_to_cache( 'picker_workspaces', $teams );

		return $this->remote_data_success( $teams );
	}

	/**
	 * Fetch spaces for the selected team.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_spaces( $request ): array {
		$team_id   = $request->get_field_value( self::META_TEAM );
		$cache_key = 'spaces_' . $team_id;
		$cached    = $this->get_cached_option_data( $cache_key, $request->is_refresh() );

		if ( null !== $cached ) {
			return $this->remote_data_success( $cached );
		}

		$spaces = $this->api->get_spaces( $team_id );
		$this->save_option_data_to_cache( $cache_key, $spaces );

		return $this->remote_data_success( $spaces );
	}

	/**
	 * Fetch folders for the selected space, with the
	 * "Folderless lists" pseudo-option prepended.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_folders( $request ): array {
		$space_id  = $request->get_field_value( self::META_SPACE );
		$cache_key = 'folders_' . $space_id;
		$cached    = $this->get_cached_option_data( $cache_key, $request->is_refresh() );

		if ( null !== $cached ) {
			return $this->remote_data_success( $cached );
		}

		$folders = $this->api->get_folders( $space_id );

		// Format folders with folderless lists option prepended.
		$options = array(
			array(
				'text'  => esc_html_x( 'Folderless lists', 'ClickUp', 'uncanny-automator' ),
				'value' => $space_id . '|SPACE_ID',
			),
		);

		foreach ( $folders as $folder ) {
			if ( empty( $folder['name'] ) ) {
				continue;
			}
			$options[] = array(
				'text'  => $folder['name'],
				'value' => (string) $folder['id'],
			);
		}

		$this->save_option_data_to_cache( $cache_key, $options );

		return $this->remote_data_success( $options );
	}

	/**
	 * Fetch lists for the selected folder.
	 *
	 * Not cached — lists are the terminal node before task selection
	 * and are more volatile than structural data (spaces, folders, statuses).
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_lists( $request ): array {
		$folder_id = $request->get_field_value( self::META_FOLDER );
		$lists     = $this->api->get_lists( $folder_id );

		return $this->remote_data_success( $lists );
	}

	/**
	 * Fetch assignees for the selected list.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_assignees_list( $request ): array {
		$list_id = $request->get_field_value( self::META_LIST );

		// Also check for create-task action meta.
		if ( empty( $list_id ) ) {
			$list_id = $request->get_field_value( 'CLICKUP_SPACE_LIST_TASK_CREATE_META' );
		}

		$options = $this->api->get_list_members( $list_id );

		return $this->remote_data_success( $options );
	}

	/**
	 * Fetch statuses for the selected space.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_statuses( $request ): array {
		$space_id  = $request->get_field_value( self::META_SPACE );
		$cache_key = 'statuses_' . $space_id;
		$cached    = $this->get_cached_option_data( $cache_key, $request->is_refresh() );

		if ( null !== $cached ) {
			return $this->remote_data_success( $cached );
		}

		$statuses = $this->api->get_space_statuses( $space_id );
		$this->save_option_data_to_cache( $cache_key, $statuses );

		return $this->remote_data_success( $statuses );
	}

	/**
	 * Fetch tasks for the selected list.
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_tasks( $request ): array {
		$list_id = $request->get_field_value( self::META_LIST );
		$tasks   = $this->api->get_list_tasks( $list_id );

		return $this->remote_data_success( $tasks );
	}

	////////////////////////////////////////////////////////////
	// Pickers on routes only /v3 has
	////////////////////////////////////////////////////////////

	/**
	 * A destination Space, Folder and List, picked under the same Workspace as the task (Move, Add to and Remove from
	 * a List).
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_destination_list_option_configs() {
		return array(
			array(
				'input_type'            => 'select',
				'option_code'           => 'TO_SPACE',
				'label'                 => esc_html_x( 'Space of the list', 'ClickUp', 'uncanny-automator' ),
				'required'              => true,
				'supports_custom_value' => false,
				'options'               => array(),
				'options_show_id'       => false,
				'relevant_tokens'       => array(),
				'remote_data'           => $this->remote_data_parent_config( 'spaces', array( self::META_TEAM ) ),
			),
			array(
				'input_type'            => 'select',
				'option_code'           => 'TO_FOLDER',
				'label'                 => esc_html_x( 'Folder of the list', 'ClickUp', 'uncanny-automator' ),
				'required'              => true,
				'supports_custom_value' => false,
				'options'               => array(),
				'options_show_id'       => false,
				'relevant_tokens'       => array(),
				'remote_data'           => $this->remote_data_parent_config( 'destination_folders_strict', array( 'TO_SPACE' ) ),
			),
			array(
				'input_type'               => 'select',
				'option_code'              => 'TO_LIST',
				'label'                    => esc_html_x( 'List', 'ClickUp', 'uncanny-automator' ),
				'required'                 => true,
				'supports_custom_value'    => true,
				'custom_value_description' => esc_html_x( 'List ID', 'ClickUp', 'uncanny-automator' ),
				'options'                  => array(),
				'options_show_id'          => false,
				'relevant_tokens'          => array(),
				'remote_data'              => $this->remote_data_parent_config( 'destination_lists_strict', array( 'TO_FOLDER' ) ),
			),
		);
	}

	/**
	 * A picker of the List's statuses (`list-statuses`).
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_list_status_option_config( $option_code = self::META_STATUS ) {
		return array(
			'input_type'               => 'select',
			'option_code'              => $option_code,
			'label'                    => esc_html_x( 'Status', 'ClickUp', 'uncanny-automator' ),
			'required'                 => true,
			'supports_custom_value'    => true,
			'custom_value_description' => esc_html_x( 'Status name', 'ClickUp', 'uncanny-automator' ),
			'options'                  => array(),
			'options_show_id'          => false,
			'relevant_tokens'          => array(),
			'remote_data'              => $this->remote_data_parent_config( 'list_statuses_strict', array( self::META_LIST ) ),
		);
	}

	/**
	 * A picker of the custom fields the List's tasks may hold (`list-custom-fields`).
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_code The option code.
	 * @param bool   $required    Whether the field is required.
	 *
	 * @return array
	 */
	public function get_custom_field_option_config( $option_code = 'CUSTOM_FIELD', $required = true ) {
		return array(
			'input_type'               => 'select',
			'option_code'              => $option_code,
			'label'                    => esc_html_x( 'Custom field', 'ClickUp', 'uncanny-automator' ),
			'required'                 => $required,
			'supports_custom_value'    => true,
			'custom_value_description' => esc_html_x( 'Custom field ID', 'ClickUp', 'uncanny-automator' ),
			'options'                  => array(),
			'options_show_id'          => false,
			'relevant_tokens'          => array(),
			'remote_data'              => $this->remote_data_parent_config( 'custom_fields_strict', array( self::META_LIST ) ),
		);
	}

	/**
	 * A picker of the task's comments (`list-comments`).
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_comment_option_config( $option_code = 'COMMENT' ) {
		return array(
			'input_type'               => 'select',
			'option_code'              => $option_code,
			'label'                    => esc_html_x( 'Comment', 'ClickUp', 'uncanny-automator' ),
			'required'                 => true,
			'supports_custom_value'    => true,
			'custom_value_description' => esc_html_x( 'Comment ID', 'ClickUp', 'uncanny-automator' ),
			'options'                  => array(),
			'options_show_id'          => false,
			'relevant_tokens'          => array(),
			'remote_data'              => $this->remote_data_parent_config( 'comments_strict', array( self::META_TASK ) ),
		);
	}

	/**
	 * A picker of the Workspace's task templates (`list-task-templates`).
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_template_option_config( $option_code = 'TEMPLATE' ) {
		return array(
			'input_type'               => 'select',
			'option_code'              => $option_code,
			'label'                    => esc_html_x( 'Template', 'ClickUp', 'uncanny-automator' ),
			'required'                 => true,
			'supports_custom_value'    => true,
			'custom_value_description' => esc_html_x( 'Template ID', 'ClickUp', 'uncanny-automator' ),
			'options'                  => array(),
			'options_show_id'          => false,
			'relevant_tokens'          => array(),
			'remote_data'              => $this->remote_data_parent_config( 'task_templates_strict', array( self::META_TEAM ) ),
		);
	}

	/**
	 * The Folders of the destination Space, with its Lists outside any Folder first.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_destination_folders_strict( $request ): array {
		$space_id = (string) $request->get_field_value( 'TO_SPACE' );
		$options  = array(
			array(
				'text'  => esc_html_x( 'Folderless lists', 'ClickUp', 'uncanny-automator' ),
				'value' => $space_id . '|SPACE_ID',
			),
		);

		foreach ( $this->api->get_folders( $space_id ) as $folder ) {
			if ( is_array( $folder ) && ! empty( $folder['name'] ) ) {
				$options[] = array(
					'text'  => (string) $folder['name'],
					'value' => (string) ( $folder['id'] ?? '' ),
				);
			}
		}

		return $this->remote_data_success( '' === $space_id ? array() : $options );
	}

	/**
	 * The Lists of the destination Folder.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_destination_lists_strict( $request ): array {
		return $this->remote_data_success( $this->api->get_lists( (string) $request->get_field_value( 'TO_FOLDER' ) ) );
	}

	/**
	 * The List's statuses, by name.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_list_statuses_strict( $request ): array {
		$list_id = (string) $request->get_field_value( self::META_LIST );

		return $this->v3_only_options(
			$list_id,
			function () use ( $list_id ) {
				return self::options_of( $this->api->get_list_statuses( $list_id ), 'status', 'status' );
			}
		);
	}

	/**
	 * The custom fields the List's tasks may hold.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_custom_fields_strict( $request ): array {
		$list_id = (string) $request->get_field_value( self::META_LIST );

		return $this->v3_only_options(
			$list_id,
			function () use ( $list_id ) {
				$options = array();
				foreach ( $this->api->get_list_custom_fields( $list_id ) as $field ) {
					$options[] = array(
						'value' => (string) ( $field['field_id'] ?? '' ),
						'text'  => sprintf( '%s (%s)', (string) ( $field['name'] ?? '' ), (string) ( $field['type'] ?? '' ) ),
					);
				}

				return $options;
			}
		);
	}

	/**
	 * The task's comments, newest first.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_comments_strict( $request ): array {
		$task_id = (string) $request->get_field_value( self::META_TASK );

		return $this->v3_only_options(
			$task_id,
			function () use ( $task_id ) {
				$options = array();
				foreach ( $this->api->get_task_comments( $task_id ) as $comment ) {
					$options[] = array(
						'value' => (string) ( $comment['comment_id'] ?? '' ),
						'text'  => sprintf( '%s: %s', (string) ( $comment['username'] ?? '' ), wp_trim_words( (string) ( $comment['comment_text'] ?? '' ), 12 ) ),
					);
				}

				return $options;
			}
		);
	}

	/**
	 * The Workspace's task templates, up to ten pages of them.
	 *
	 * @since 8.3.0
	 *
	 * @param Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_task_templates_strict( $request ): array {
		$team_id = (string) $request->get_field_value( self::META_TEAM );

		return $this->v3_only_options(
			$team_id,
			function () use ( $team_id ) {
				$options = array();
				for ( $page = 0; $page < 10; $page++ ) {
					$answer  = $this->api->get_task_templates( $team_id, $page );
					$options = array_merge( $options, self::options_of( $answer['templates'], 'template_id', 'name' ) );
					if ( ! $answer['has_more'] ) {
						break;
					}
				}

				return $options;
			}
		);
	}

	/**
	 * A picker's options from a route only `/v3` has: none until its parent is picked, and the platform's refusal
	 * shown on the picker.
	 *
	 * @since 8.3.0
	 *
	 * @param string   $parent_id The parent field's value.
	 * @param callable $read      Reads the options.
	 *
	 * @return array
	 */
	private function v3_only_options( string $parent_id, callable $read ): array {
		if ( '' === $parent_id ) {
			return $this->remote_data_success( array() );
		}

		try {
			return $this->remote_data_success( $read() );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * Options from a list of the platform's records.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $records   The records.
	 * @param string $value_key The member that is the option's value.
	 * @param string $text_key  The member that is its text.
	 *
	 * @return array
	 */
	private static function options_of( array $records, string $value_key, string $text_key ): array {
		$options = array();

		foreach ( $records as $record ) {
			$value = is_scalar( $record[ $value_key ] ?? null ) ? (string) $record[ $value_key ] : '';
			if ( '' !== $value ) {
				$options[] = array(
					'value' => $value,
					'text'  => is_scalar( $record[ $text_key ] ?? null ) ? (string) $record[ $text_key ] : $value,
				);
			}
		}

		return $options;
	}
}
