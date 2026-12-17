<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Exception;
use RuntimeException;
use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;

/**
 * Class ClickUp_Api_Caller
 *
 * Each call goes where ClickUp_Route says (core's App_V3_Route_Caller):
 * `/v3/clickup/<route>` on the site's platform connection, or `/v2/clickup`
 * with the site's `/v2` token while its take-over has not landed or the
 * off-switch sends it back. The route is decided once per call. Every `/v2`
 * action has a `/v3` route that takes the same fields (Automator-Platform
 * `app/Integrations/ClickUp/README.md`, "The actions on `/v3`"), so the `/v3`
 * body is the `/v2` body with `action` renamed to the route
 * ({@see self::V3_ROUTES}) and two fields written as the route's rules take
 * them ({@see self::v3_body()}).
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 */
class ClickUp_Api_Caller extends App_V3_Route_Caller {

	use ClickUp_Trigger_Reads;

	/** Where the calls go with the site's `/v2` token. */
	const V2_ENDPOINT = 'v2/clickup';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/clickup';

	/** Each `/v2` action, and the `/v3` route that does the same ClickUp call. */
	const V3_ROUTES = array(
		'create_task'          => 'create-task',
		'task_update'          => 'update-task',
		'task_add_comment'     => 'add-comment',
		'task_add_tag'         => 'add-tag',
		'task_remove_tag'      => 'remove-tag',
		'task_delete'          => 'delete-task',
		'create_list'          => 'create-list',
		'get_authorized_user'  => 'get-user',
		'get_authorized_teams' => 'list-workspaces',
		'get_spaces'           => 'list-spaces',
		'get_folders'          => 'list-folders',
		'get_lists'            => 'list-lists',
		'get_space_members'    => 'list-space-members',
		'get_list_members'     => 'list-list-members',
		'task_list'            => 'list-tasks',
	);

	////////////////////////////////////////////////////////////
	// Abstract methods
	////////////////////////////////////////////////////////////

	/**
	 * Set custom properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// ClickUp uses access_token directly, not the standard 'credentials' key.
		$this->set_credential_request_key( 'access_token' );

		// ClickUp can be slow — set a generous default timeout.
		$this->set_request_timeout( 45 );

		// Register ClickUp-specific error messages.
		$this->register_error_messages(
			array(
				'OAUTH_025'      => esc_html_x( 'OAuth token has expired. Please reconnect your ClickUp account.', 'ClickUp', 'uncanny-automator' ),
				'OAUTH_027'      => esc_html_x( 'OAuth token is invalid. Please reconnect your ClickUp account.', 'ClickUp', 'uncanny-automator' ),
				'Team not found' => esc_html_x( 'The ClickUp team/workspace was not found.', 'ClickUp', 'uncanny-automator' ),
			)
		);
	}

	/**
	 * Prepare credentials for use in API requests.
	 *
	 * ClickUp uses a direct access_token, not vault_signature.
	 *
	 * @param array $credentials The raw credentials from storage.
	 * @param array $args Additional arguments.
	 *
	 * @return string The access token.
	 */
	public function prepare_request_credentials( $credentials, $args ) {
		return $credentials['access_token'] ?? '';
	}

	/**
	 * ClickUp's errors in a `/v2` answer. On `/v3` the shared caller tells every refusal (R11).
	 *
	 * @param array $response The API response.
	 * @param array $args     Additional arguments.
	 *
	 * @return void
	 * @throws Exception If an error is detected.
	 */
	protected function check_for_v2_errors( $response, $args ) {
		// Check for HTTP error responses (4xx and 5xx).
		if ( isset( $response['statusCode'] ) && $response['statusCode'] >= 400 ) {
			// Check for ClickUp's ECODE/err format.
			$error_code    = $response['data']['ECODE'] ?? '';
			$error_message = $response['data']['err'] ?? '';

			if ( ! empty( $error_code ) || ! empty( $error_message ) ) {
				throw new Exception(
					sprintf(
						/* translators: %1$s: Status code, %2$s: Error code, %3$s: Error message */
						esc_html_x( 'ClickUp API has responded with a status code: %1$s and with an error %2$s: %3$s', 'ClickUp', 'uncanny-automator' ),
						absint( $response['statusCode'] ),
						esc_html( ! empty( $error_code ) ? $error_code : 'UNKNOWN_ERR_CODE' ),
						esc_html( ! empty( $error_message ) ? $error_message : 'No error message specified.' )
					),
					absint( $response['statusCode'] )
				);
			}

			// Fall back to parent error handling for standard error format.
			$this->handle_400_error( $response, $args );
		}

		// Check for API server error format.
		if ( ! empty( $response['error'] ) ) {
			throw new Exception(
				sprintf(
					/* translators: %1$s: Error type, %2$s: Error description */
					esc_html_x( 'The Automator App Platform responded with error %1$s: %2$s', 'ClickUp', 'uncanny-automator' ),
					esc_html( $response['error']['type'] ?? 'Unknown' ),
					esc_html( $response['error']['description'] ?? 'Unknown error' )
				),
				absint( $response['statusCode'] ?? 500 )
			);
		}
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function v2_endpoint(): string {
		return self::V2_ENDPOINT;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function v3_endpoint(): string {
		return self::V3_ENDPOINT;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function helpers_class(): string {
		return ClickUp_App_Helpers::class;
	}

	/**
	 * The `/v2` body as its `/v3` route takes it: `action` names the route, and two fields are written as the route's
	 * rules take them, which `/v2` read more loosely. ClickUp is sent the same thing either way.
	 *
	 * - `assignees` (create-task) is a list of ClickUp user ids as integers on `/v3`; `/v2` took the one id as text
	 *   and made it a list of one. An id that isn't all digits is sent as it is, for the platform to refuse.
	 * - `notify_all` (create-task, add-comment) is the text `true` or `false` on `/v3`, as `/v2` took it; `/v2` read
	 *   anything but `true` as `false`.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $body The body, or the single action string.
	 *
	 * @return mixed
	 */
	protected function v3_body( $body ) {
		$body   = is_string( $body ) ? array( 'action' => $body ) : $body;
		$action = is_array( $body ) ? (string) ( $body['action'] ?? '' ) : '';

		if ( ! isset( self::V3_ROUTES[ $action ] ) ) {
			return $body;
		}

		$body['action'] = self::V3_ROUTES[ $action ];

		if ( isset( $body['assignees'] ) && is_scalar( $body['assignees'] ) ) {
			$assignee          = trim( (string) $body['assignees'] );
			$body['assignees'] = '' === $assignee ? array() : array( ctype_digit( $assignee ) ? (int) $assignee : $assignee );
		}

		if ( array_key_exists( 'notify_all', $body ) ) {
			$body['notify_all'] = 'true' === $body['notify_all'] ? 'true' : 'false';
		}

		return $body;
	}

	/**
	 * The ClickUp user the call's route is signed in as. The gate that deletes the `/v2` token compares it on both
	 * paths ({@see ClickUp_Local_Token}), and the settings page names it once the token is gone.
	 *
	 * @since 8.3.0
	 *
	 * @return array{user_id: string, username: string, email: string}
	 * @throws RuntimeException When ClickUp's answer names no user: never proof, never a name to show.
	 * @throws Exception        When ClickUp, or the platform, refuses the read.
	 */
	public function read_user() {
		$response = $this->api_request( 'get_authorized_user' );
		$user     = is_array( $response['data']['user'] ?? null ) ? $response['data']['user'] : array();
		$id       = is_scalar( $user['id'] ?? null ) ? trim( (string) $user['id'] ) : '';

		if ( '' === $id ) {
			throw new RuntimeException( 'ClickUp named no user.' );
		}

		return array(
			'user_id'  => $id,
			'username' => is_string( $user['username'] ?? null ) ? $user['username'] : '',
			'email'    => is_string( $user['email'] ?? null ) ? $user['email'] : '',
		);
	}

	////////////////////////////////////////////////////////////
	// Data fetching methods
	////////////////////////////////////////////////////////////

	/**
	 * Get team workspaces.
	 *
	 * @return array
	 */
	public function get_team_workspaces() {
		try {
			$response = $this->api_request( 'get_authorized_teams' );
			$teams    = array();

			// A list the platform connection answered: the Workspaces the triggers may watch.
			if ( $this->endpoint_is_v3() && $this->helpers instanceof ClickUp_App_Helpers && is_array( $response['data']['teams'] ?? null ) ) {
				$this->helpers->observe_workspaces( $response['data']['teams'] );
			}

			foreach ( $response['data']['teams'] ?? array() as $team ) {
				$teams[] = array(
					'value' => (string) $team['id'],
					'text'  => $team['name'],
				);
			}

			return $teams;
		} catch ( Exception $e ) {
			return array();
		}
	}

	/**
	 * Get spaces for a team.
	 *
	 * @param string $team_id The team ID.
	 *
	 * @return array
	 */
	public function get_spaces( $team_id ) {
		if ( empty( $team_id ) ) {
			return array();
		}

		try {
			$response = $this->api_request(
				array(
					'action'  => 'get_spaces',
					'team_id' => $team_id,
				)
			);

			$spaces = array();

			foreach ( $response['data']['spaces'] ?? array() as $space ) {
				$spaces[] = array(
					'value' => (string) $space['id'],
					'text'  => $space['name'],
				);
			}

			return $spaces;
		} catch ( Exception $e ) {
			return array();
		}
	}

	/**
	 * Get folders for a space.
	 *
	 * @param string $space_id The space ID.
	 *
	 * @return array Raw folder objects from the ClickUp API.
	 */
	public function get_folders( $space_id ) {
		if ( empty( $space_id ) ) {
			return array();
		}

		try {
			$response = $this->api_request(
				array(
					'action'   => 'get_folders',
					'space_id' => $space_id,
				)
			);

			return $response['data']['folders'] ?? array();
		} catch ( Exception $e ) {
			return array();
		}
	}

	/**
	 * Get lists for a folder.
	 *
	 * @param string $folder_id The folder ID (may contain SPACE_ID flag).
	 *
	 * @return array
	 */
	public function get_lists( $folder_id ) {
		if ( empty( $folder_id ) ) {
			return array();
		}

		try {
			$response = $this->api_request(
				array(
					'action'    => 'get_lists',
					'folder_id' => $folder_id,
				)
			);

			$lists = array();

			foreach ( $response['data']['lists'] ?? array() as $list ) {
				$lists[] = array(
					'value' => (string) $list['id'],
					'text'  => $list['name'],
				);
			}

			return $lists;
		} catch ( Exception $e ) {
			return array();
		}
	}

	/**
	 * Get space statuses.
	 *
	 * @param string $space_id The space ID.
	 *
	 * @return array Formatted for dropdown.
	 */
	public function get_space_statuses( $space_id ) {
		if ( empty( $space_id ) ) {
			return array();
		}

		try {
			$response = $this->api_request(
				array(
					'action'   => 'get_space_members',
					'space_id' => $space_id,
				)
			);

			$statuses = array();

			foreach ( $response['data']['statuses'] ?? array() as $status ) {
				$status_name = strtoupper( $status['status'] );
				$statuses[]  = array(
					'value' => $status_name,
					'text'  => $status_name,
				);
			}

			return $statuses;
		} catch ( Exception $e ) {
			return array();
		}
	}

	/**
	 * Get list members formatted for dropdown.
	 *
	 * @param string $list_id The list ID.
	 *
	 * @return array
	 */
	public function get_list_members( $list_id ) {
		if ( empty( $list_id ) ) {
			return array();
		}

		try {
			$response = $this->api_request(
				array(
					'action'  => 'get_list_members',
					'list_id' => $list_id,
				)
			);

			$members = array();

			foreach ( $response['data']['members'] ?? array() as $member ) {
				if ( ! empty( $member['id'] ) ) {
					$members[] = array(
						'value' => (string) $member['id'],
						'text'  => sprintf( '%s (%s)', $member['username'], $member['email'] ),
					);
				}
			}

			return $members;
		} catch ( Exception $e ) {
			return array();
		}
	}

	/**
	 * Get tasks in a list.
	 *
	 * @param string $list_id The list ID.
	 *
	 * @return array
	 */
	public function get_list_tasks( $list_id ) {
		if ( empty( $list_id ) ) {
			return array();
		}

		try {
			$response = $this->api_request(
				array(
					'action'  => 'task_list',
					'list_id' => $list_id,
				)
			);

			$tasks = array();

			foreach ( $response['data']['tasks'] ?? array() as $task ) {
				$tasks[] = array(
					'value' => (string) $task['id'],
					'text'  => $task['name'],
				);
			}

			return $tasks;
		} catch ( Exception $e ) {
			return array();
		}
	}

	////////////////////////////////////////////////////////////
	// Routes only /v3 has
	////////////////////////////////////////////////////////////

	/**
	 * A call to a route only `/v3` has: pinned to `/v3`, so a site still on `/v2` never sends it to `/v2`, and sent
	 * as JSON, so the route's booleans and integers arrive typed (its rules: Automator-Platform
	 * `app/Integrations/ClickUp/Http/*Controller.php`).
	 *
	 * @since 8.3.0
	 *
	 * @param string     $route       The route.
	 * @param array      $body        Its fields.
	 * @param array|null $action_data The action data, for an action's write.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the call, or the site holds no platform connection.
	 */
	public function send_v3_only( string $route, array $body, $action_data = null ) {
		return $this->request_on( true, array_merge( array( 'action' => $route ), $body ), $action_data, array( 'json_body' => true ) );
	}

	/**
	 * Attach a file to a task from a signed URL to this site (`upload-from-url`), pinned to `/v3`. Sends the
	 * `{body, headers}` bundle from prepare_upload_request(); its own Idempotency-Key, derived from the upload, rides
	 * in the headers and wins over the shared one.
	 *
	 * @since 8.3.0
	 *
	 * @param array      $body        The upload's fields.
	 * @param array      $headers     Idempotency-Key and X-Automator-Source-Token.
	 * @param array|null $action_data The action data of the write.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the upload.
	 */
	public function upload_from_url( array $body, array $headers, $action_data ) {
		return $this->request_on( true, array_merge( array( 'action' => 'upload-from-url' ), $body ), $action_data, array( 'headers' => $headers ) );
	}

	/**
	 * One list a picker route on `/v3` answers.
	 *
	 * @since 8.3.0
	 *
	 * @param string $route The route.
	 * @param array  $body  Its fields.
	 * @param string $key   The list's member under `data`.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the read, or the site holds no platform connection.
	 */
	public function v3_only_list( string $route, array $body, string $key ): array {
		$response = $this->send_v3_only( $route, $body );
		$list     = $response['data'][ $key ] ?? null;

		return is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
	}

	/**
	 * A List's statuses (`list-statuses`).
	 *
	 * @since 8.3.0
	 *
	 * @param string $list_id The List.
	 *
	 * @return array Each `status`, `type`, `color`, `orderindex`.
	 * @throws Exception When the read fails.
	 */
	public function get_list_statuses( string $list_id ): array {
		return $this->v3_only_list( 'list-statuses', array( 'list_id' => $list_id ), 'statuses' );
	}

	/**
	 * The custom fields a List's tasks may hold (`list-custom-fields`).
	 *
	 * @since 8.3.0
	 *
	 * @param string $list_id The List.
	 *
	 * @return array Each `field_id`, `name`, `type`, `type_config`.
	 * @throws Exception When the read fails.
	 */
	public function get_list_custom_fields( string $list_id ): array {
		return $this->v3_only_list( 'list-custom-fields', array( 'list_id' => $list_id ), 'custom_fields' );
	}

	/**
	 * A Space's tags (`list-space-tags`).
	 *
	 * @since 8.3.0
	 *
	 * @param string $space_id The Space.
	 *
	 * @return array Each `name`, `tag_fg`, `tag_bg`.
	 * @throws Exception When the read fails.
	 */
	public function get_space_tags( string $space_id ): array {
		return $this->v3_only_list( 'list-space-tags', array( 'space_id' => $space_id ), 'tags' );
	}

	/**
	 * One page of a Workspace's task templates (`list-task-templates`).
	 *
	 * @since 8.3.0
	 *
	 * @param string $team_id The Workspace.
	 * @param int    $page    The page, from 0.
	 *
	 * @return array{templates: array, has_more: bool}
	 * @throws Exception When the read fails.
	 */
	public function get_task_templates( string $team_id, int $page = 0 ): array {
		$response = $this->send_v3_only(
			'list-task-templates',
			array(
				'team_id' => $team_id,
				'page'    => $page,
			)
		);
		$data     = is_array( $response['data'] ?? null ) ? $response['data'] : array();

		return array(
			'templates' => is_array( $data['templates'] ?? null ) ? array_values( array_filter( $data['templates'], 'is_array' ) ) : array(),
			'has_more'  => true === ( $data['has_more'] ?? false ),
		);
	}

	/**
	 * A task's comments, newest first (`list-comments`).
	 *
	 * @since 8.3.0
	 *
	 * @param string $task_id The task.
	 *
	 * @return array Each `comment_id`, `comment_text`, `user_id`, `username`, `date`, `resolved`.
	 * @throws Exception When the read fails.
	 */
	public function get_task_comments( string $task_id ): array {
		return $this->v3_only_list( 'list-comments', array( 'task_id' => $task_id ), 'comments' );
	}
}
