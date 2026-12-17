<?php
namespace Uncanny_Automator\Integrations\Mailchimp;

use Exception;
use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;

/**
 * Class Mailchimp_Api_Caller
 *
 * Each call goes where Mailchimp_Route says (core's App_V3_Route_Caller):
 * `/v3/mailchimp/<route>` on the site's platform connection once the take-over
 * landed, or `/v2/mailchimp` with the site's `/v2` sign-in before that, or while
 * the off-switch `automator_mailchimp_v3_actions` sends it back. Every `/v2`
 * action has a `/v3` route that sends Mailchimp the same call and answers the
 * same `data` ({@see self::V3_ROUTES}); on `/v3` the body goes as JSON, so a
 * count stays a number.
 *
 * @package Uncanny_Automator
 *
 * @property Mailchimp_App_Helpers $helpers
 */
class Mailchimp_Api_Caller extends App_V3_Route_Caller {

	/** Where the calls go with the site's `/v2` sign-in. */
	const V2_ENDPOINT = 'v2/mailchimp';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/mailchimp';

	/** Each `/v2` action, and the `/v3` route that sends Mailchimp the same call. */
	const V3_ROUTES = array(
		'get_lists'                       => 'list-audiences',
		'get_list_categories'             => 'list-interest-categories',
		'get_interests'                   => 'list-interests',
		'get_list_fields'                 => 'list-merge-fields',
		'get_segments'                    => 'list-segments',
		'get_list_segments'               => 'list-static-segments',
		'get_email_templates'             => 'list-templates',
		'get_subscriber'                  => 'get-subscriber',
		'add_subscriber'                  => 'add-subscriber',
		'update_subscriber'               => 'update-subscriber',
		'update_subscriber_tags'          => 'update-subscriber-tags',
		'update_subscriber_tags_add_list' => 'add-subscriber-with-tags',
		'add_subscriber_note'             => 'add-subscriber-note',
		'delete_subscriber'               => 'delete-subscriber',
		'add_campaign'                    => 'create-campaign',
		'update_campaign_content'         => 'set-campaign-content',
		'send_campaign'                   => 'send-campaign',
	);

	////////////////////////////////////////////////////////////
	// Abstract methods
	////////////////////////////////////////////////////////////

	/**
	 * Set properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Mailchimp proxy expects credentials under 'client' key.
		$this->set_credential_request_key( 'client' );
	}

	/**
	 * Prepare request credentials for Mailchimp API proxy.
	 *
	 * The proxy expects: { "client": { "access_token": "...", "dc": "us1" } }
	 *
	 * @param array $credentials The stored credentials.
	 * @param array $args Additional arguments.
	 *
	 * @return array The formatted credentials for the proxy.
	 * @throws Exception If credentials are invalid.
	 */
	public function prepare_request_credentials( $credentials, $args ) {
		if ( empty( $credentials['access_token'] ) ) {
			throw new Exception(
				esc_html_x( 'Mailchimp connection is invalid. Please reconnect your account.', 'Mailchimp', 'uncanny-automator' )
			);
		}

		return array(
			'access_token' => $credentials['access_token'],
			'dc'           => $credentials['dc'] ?? '',
		);
	}

	/**
	 * Mailchimp's errors in a `/v2` answer. On `/v3` the shared caller tells every refusal (R11).
	 *
	 * @param array $response The API response.
	 * @param array $args Additional arguments.
	 *
	 * @return void
	 * @throws Exception If the response indicates an error.
	 */
	protected function check_for_v2_errors( $response, $args ) {
		$status_code   = absint( $response['statusCode'] ?? 0 );
		$success_codes = array( 200, 204 );

		if ( in_array( $status_code, $success_codes, true ) ) {
			return;
		}

		// Build error message from response.
		$error_message = '';

		if ( ! empty( $response['data']['title'] ) ) {
			$error_message .= $response['data']['title'];
		}

		if ( ! empty( $response['data']['detail'] ) ) {
			$error_message .= ! empty( $error_message ) ? ': ' : '';
			$error_message .= $response['data']['detail'];
		}

		// Check for field-level errors.
		if ( ! empty( $response['data']['errors'] ) && is_array( $response['data']['errors'] ) ) {
			foreach ( $response['data']['errors'] as $error ) {
				$error_message .= ' ' . ( $error['field'] ?? '' );
				$error_message .= ' ' . ( $error['message'] ?? '' );
			}
		}

		// The platform rejected the request itself: api_request() re-passes the
		// description as a string on its exception path; an envelope carries
		// the readable message.
		if ( empty( $error_message ) && ! empty( $response['error'] ) ) {
			$error_message = $this->platform_error_message( $response['error'] );
		}

		if ( empty( $error_message ) ) {
			$error_message = esc_html_x( 'An unknown error occurred with Mailchimp.', 'Mailchimp', 'uncanny-automator' );
		}

		// Prepend status code if available.
		if ( $status_code > 0 ) {
			$error_message = '(' . $status_code . ') ' . $error_message;
		}

		throw new Exception( esc_html( $error_message ), absint( $status_code ) );
	}

	/**
	 * The platform's own error text: the description string from the exception
	 * path, or the envelope's message (else its description). The envelope's
	 * upstream_detail is Mailchimp's raw text and is never shown.
	 *
	 * @param array|string $error The $response['error'] value.
	 *
	 * @return string
	 */
	private function platform_error_message( $error ) {
		if ( ! is_array( $error ) ) {
			return (string) $error;
		}

		$message = (string) ( $error['message'] ?? '' );

		if ( '' === $message ) {
			$message = (string) ( $error['description'] ?? '' );
		}

		return $message;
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
		return Mailchimp_App_Helpers::class;
	}

	/**
	 * Send a call where the route says; on `/v3` the body goes as JSON, as the routes type it.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $body        The body, or the single action string.
	 * @param mixed $action_data The action data, for the call that writes.
	 * @param array $args        Method arguments.
	 *
	 * @return array
	 * @throws Exception When the call fails.
	 */
	public function api_request( $body, $action_data = null, $args = array() ) {
		if ( $this->on_v3() ) {
			$args              = is_array( $args ) ? $args : array();
			$args['json_body'] = true;
		}

		return parent::api_request( $body, $action_data, $args );
	}

	/**
	 * The `/v2` body as its `/v3` route takes it: `action` names the route; every other field is the same.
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

		if ( isset( self::V3_ROUTES[ $action ] ) ) {
			$body['action'] = self::V3_ROUTES[ $action ];
		}

		return $body;
	}

	////////////////////////////////////////////////////////////
	// Integration specific methods
	////////////////////////////////////////////////////////////

	/**
	 * Extract data array from API response.
	 *
	 * @param mixed  $response The API response.
	 * @param string $key The key to extract from response data.
	 *
	 * @return array The extracted data or empty array if not set.
	 */
	private function extract_response_data( $response, $key ) {
		if ( ! is_array( $response ) || empty( $response['data'] ) || ! is_array( $response['data'] ) ) {
			return array();
		}

		return isset( $response['data'][ $key ] ) && is_array( $response['data'][ $key ] )
			? $response['data'][ $key ]
			: array();
	}

	/**
	 * Get all lists.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_lists() {
		$v3       = $this->on_v3();
		$response = $this->api_request( 'get_lists' );
		$lists    = $this->extract_response_data( $response, 'lists' );

		// The `/v3` answer says which audiences hold this site's hand-pasted webhook; the move and the targets read it.
		$connection = $v3 ? $this->helpers->route()->connection() : null;
		if ( null !== $connection ) {
			Mailchimp_Audiences::record( $connection->connection_id(), $lists );
		}

		return $lists;
	}

	/**
	 * Create and send a campaign.
	 *
	 * On `/v3` each of the three writes carries the action's data, so each is sent with an Idempotency-Key of its
	 * own and a retry never sends the campaign twice; on `/v2` they go out as they always did.
	 *
	 * @param array      $campaign_data The campaign.
	 * @param array|null $action_data   The running action's data.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function create_and_send_campaign( $campaign_data, $action_data = null ) {
		$write = $this->on_v3() ? $action_data : null;

		// First create a campaign.
		$campaign_schema = array(
			'type'       => 'regular',
			'recipients' => array(
				'list_id' => $campaign_data['list_id'],
			),
			'settings'   => array(
				'subject_line' => $campaign_data['subject_line'],
				'preview_text' => $campaign_data['preview_text'],
				'title'        => $campaign_data['title'],
				'from_name'    => $campaign_data['from_name'],
				'reply_to'     => $campaign_data['from_email_address'],
				'to_name'      => $campaign_data['to_name'],
			),
		);

		if ( ! empty( $campaign_data['segment_id'] ) && '-1' !== $campaign_data['segment_id'] ) {
			$campaign_schema['recipients']['segment_opts']['saved_segment_id'] = (int) $campaign_data['segment_id'];
		}

		// The classic editor ("template", Mailchimp's default) in both cases: a campaign made in the new editor
		// ("multichannel") is a block-editor document, and Mailchimp refuses the raw HTML set on it below.
		$campaign_schema['content_type'] = 'template';
		if ( ! empty( $campaign_data['template_id'] ) && '-1' !== $campaign_data['template_id'] ) {
			$campaign_schema['settings']['template_id'] = (int) $campaign_data['template_id'];
		}

		$request_params = array(
			'action'          => 'add_campaign',
			'campaign_schema' => wp_json_encode( $campaign_schema ),
		);

		$add_campaign_response = $this->api_request( $request_params, $write );
		$campaign_id           = $add_campaign_response['data']['id'];

		// Put content if template was not set.
		if ( empty( $campaign_data['template_id'] ) || '-1' === $campaign_data['template_id'] ) {
			$campaign_content = array(
				'html' => $campaign_data['email_content'],
			);

			$request_params = array(
				'action'           => 'update_campaign_content',
				'campaign_content' => wp_json_encode( $campaign_content ),
				'campaign_id'      => $campaign_id,
			);

			$this->api_request( $request_params, $write );
		}

		// Send campaign.
		$request_params = array(
			'action'      => 'send_campaign',
			'campaign_id' => $campaign_id,
		);

		return $this->api_request( $request_params, $write );
	}

	/**
	 * Add subscriber to list.
	 *
	 * @param array $subscriber_data
	 * @param array|null $action_data The running action's data; marks the write for background dispatch.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function add_subscriber_to_list( $subscriber_data, $action_data = null ) {
		$user_email = $subscriber_data['email'];
		$list_id    = $subscriber_data['list_id'];
		$user_hash  = $this->generate_user_email_hash( $user_email );

		// Check if user already exists.
		$existing_user = $this->get_list_user( $list_id, $user_hash );

		// Merge fields should be pre-parsed by the action via trait.
		$merge_fields = ! empty( $subscriber_data['merge_fields'] ) && is_array( $subscriber_data['merge_fields'] )
			? $subscriber_data['merge_fields']
			: array();

		if ( false !== $existing_user && 'no' === $subscriber_data['update_existing'] ) {
			throw new Exception( esc_html_x( 'User already subscribed to the list.', 'Mailchimp', 'uncanny-automator' ) );
		}

		// The selected groups apply to a new contact as much as to an existing one;
		// compile_user_interests() reads the existing interests only for "Replace all".
		$user_interests = $this->compile_user_interests(
			$existing_user,
			$subscriber_data['change_groups'],
			$subscriber_data['groups_list']
		);

		// Determine status based on double opt-in setting
		$status = 'yes' === $subscriber_data['double_optin'] ? 'pending' : 'subscribed';

		// The write is Mailchimp's upsert, which takes the status of a contact it creates from `status_if_new`.
		$user_data = array(
			'email_address' => $user_email,
			'status'        => $status,
			'status_if_new' => $status,
			'merge_fields'  => $merge_fields,
			'interests'     => $user_interests,
		);

		if ( ! empty( $subscriber_data['lang_code'] ) ) {
			$user_data['language'] = $subscriber_data['lang_code'];
		}

		// Both are objects to Mailchimp: an empty PHP array would go as a list.
		if ( empty( $user_data['merge_fields'] ) ) {
			unset( $user_data['merge_fields'] );
		}

		if ( empty( $user_data['interests'] ) ) {
			unset( $user_data['interests'] );
		}

		$body = array(
			'action'    => 'add_subscriber',
			'list_id'   => $list_id,
			'user_hash' => $user_hash,
			'user_data' => wp_json_encode( $user_data ),
		);

		return $this->api_request( $body, $action_data );
	}

	/**
	 * Compile user interests based on existing interests and change groups setting.
	 *
	 * @param array|false $existing_user The member as Mailchimp returned it, or false for a new contact.
	 * @param string      $change_groups
	 * @param mixed       $groups_list
	 *
	 * @return array
	 */
	private function compile_user_interests( $existing_user, $change_groups, $groups_list ) {
		if ( empty( $groups_list ) ) {
			return array();
		}

		$groups_list = is_string( $groups_list )
			? json_decode( $groups_list, true )
			: $groups_list;

		if ( ! is_array( $groups_list ) ) {
			return array();
		}

		// Add only: Add selected groups to existing interests.
		if ( 'add-only' === $change_groups ) {
			$add_interests = array();
			foreach ( $groups_list as $group_id ) {
				$add_interests[ $group_id ] = true;
			}
			return $add_interests;
		}

		// Remove matching: Set selected groups to false.
		if ( 'replace-matching' === $change_groups ) {
			$remove_interests = array();
			foreach ( $groups_list as $group_id ) {
				$remove_interests[ $group_id ] = false;
			}
			return $remove_interests;
		}

		// Replace all: First set all existing interests to false, then add selected.
		if ( 'replace-all' === $change_groups ) {
			$new_interests = array();

			// First remove all existing interests.
			if ( is_array( $existing_user ) && ! empty( $existing_user['interests'] ) ) {
				foreach ( $existing_user['interests'] as $interest_id => $status ) {
					$new_interests[ $interest_id ] = false;
				}
			}

			// Then add the selected ones.
			foreach ( $groups_list as $group_id ) {
				$new_interests[ $group_id ] = true;
			}

			return $new_interests;
		}

		return array();
	}

	/**
	 * Get a specific user from a list.
	 *
	 * On `/v3` a contact the audience doesn't hold is answered, not refused: `statusCode` 404 with Mailchimp's 404
	 * body as `data` and no `error`. Every other failure (a refusal, a rate limit, a server error, a timeout) leaves
	 * the question open and is thrown, so nothing is written over a contact the read couldn't see. On `/v2` a miss is
	 * thrown by the app's check too, so any failure there reads as not there, as it always has.
	 *
	 * @param string $list_id
	 * @param string $user_hash
	 *
	 * @return array|false The member, or false when the audience doesn't hold the contact.
	 * @throws Exception On `/v3`, when the read fails.
	 */
	public function get_list_user( $list_id, $user_hash ) {
		$body = array(
			'action'    => 'get_subscriber',
			'list_id'   => $list_id,
			'user_hash' => $user_hash,
		);
		$v3   = $this->on_v3();

		try {
			$response = $this->request_on( $v3, $body );
		} catch ( Exception $e ) {
			if ( $v3 ) {
				throw $e;
			}

			return false;
		}

		if ( 404 === (int) ( $response['statusCode'] ?? 0 ) && ! isset( $response['error'] ) ) {
			return false;
		}

		return $response['data'] ?? false;
	}

	/**
	 * Delete a subscriber from a list.
	 *
	 * @param string     $list_id     The list.
	 * @param string     $email       The subscriber.
	 * @param array|null $action_data The running action's data; marks the write for background dispatch.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function delete_subscriber( $list_id, $email, $action_data = null ) {
		return $this->api_request(
			array(
				'action'    => 'delete_subscriber',
				'list_id'   => $list_id,
				'user_hash' => $this->generate_user_email_hash( $email ),
			),
			$action_data
		);
	}

	/**
	 * Unsubscribe a contact from a list.
	 *
	 * @param string $list_id
	 * @param string $email
	 * @param array|null $action_data The running action's data; marks the write for background dispatch.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function unsubscribe_contact( $list_id, $email, $action_data = null ) {

		$user_data = array(
			'status' => 'unsubscribed',
		);

		$body = array(
			'action'    => 'update_subscriber',
			'list_id'   => $list_id,
			'user_hash' => $this->generate_user_email_hash( $email ),
			'user_data' => wp_json_encode( $user_data ),
		);

		return $this->api_request( $body, $action_data );
	}

	/**
	 * Get list categories (groups).
	 *
	 * @param string $list_id
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_list_categories( $list_id ) {
		$response = $this->api_request(
			array(
				'action'  => 'get_list_categories',
				'list_id' => $list_id,
			)
		);

		return $this->extract_response_data( $response, 'categories' );
	}

	/**
	 * Get interests for a category.
	 *
	 * @param string $list_id
	 * @param string $category_id
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_interests( $list_id, $category_id ) {
		$response = $this->api_request(
			array(
				'action'      => 'get_interests',
				'list_id'     => $list_id,
				'category_id' => $category_id,
			)
		);

		return $this->extract_response_data( $response, 'interests' );
	}

	/**
	 * Get segments for a list.
	 *
	 * Note: Tags in Mailchimp are static segments. Use get_segments($list_id, 'static') for tags.
	 *
	 * @param string $list_id
	 * @param string $type Optional segment type filter (e.g., 'static' for tags, 'saved' for saved segments).
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_segments( $list_id, $type = '' ) {
		$params = array(
			'action'  => 'get_segments',
			'list_id' => $list_id,
			'fields'  => 'segments.id,segments.name',
			'count'   => 1000,
		);

		if ( ! empty( $type ) ) {
			$params['type'] = $type;
		}

		$response = $this->api_request( $params );

		return $this->extract_response_data( $response, 'segments' );
	}

	/**
	 * Get merge fields for a list.
	 *
	 * @param string $list_id
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_merge_fields( $list_id ) {
		$response = $this->api_request(
			array(
				'action'  => 'get_list_fields',
				'list_id' => $list_id,
			)
		);

		return $this->extract_response_data( $response, 'merge_fields' );
	}

	/**
	 * Get email templates.
	 *
	 * @return array
	 * @throws Exception
	 */
	public function get_templates() {
		$response = $this->api_request( 'get_email_templates' );

		return $this->extract_response_data( $response, 'templates' );
	}

	/**
	 * Add tags to a contact. The platform action also adds the contact to the list when it is not on it yet.
	 *
	 * @param string     $list_id     The list.
	 * @param string     $email       The contact.
	 * @param array      $tags        Tag names.
	 * @param array|null $action_data The running action's data; marks the write for background dispatch.
	 *
	 * @return array The platform response.
	 * @throws Exception
	 */
	public function add_tag_to_contact( $list_id, $email, $tags, $action_data = null ) {
		return $this->api_request(
			array(
				'action'     => 'update_subscriber_tags_add_list',
				'list_id'    => $list_id,
				'user_hash'  => $this->generate_user_email_hash( $email ),
				'user_email' => $email,
				'tags'       => wp_json_encode( $this->format_tags_for_api( $tags, 'active' ) ),
			),
			$action_data
		);
	}

	/**
	 * Remove tags from a contact.
	 *
	 * @param string     $list_id     The list.
	 * @param string     $email       The contact.
	 * @param array      $tags        Tag names.
	 * @param array|null $action_data The running action's data; marks the write for background dispatch.
	 *
	 * @return array The platform response.
	 * @throws Exception
	 */
	public function remove_tag_from_contact( $list_id, $email, $tags, $action_data = null ) {
		return $this->api_request(
			array(
				'action'    => 'update_subscriber_tags',
				'list_id'   => $list_id,
				'user_hash' => $this->generate_user_email_hash( $email ),
				'tags'      => wp_json_encode( $this->format_tags_for_api( $tags, 'inactive' ) ),
			),
			$action_data
		);
	}

	/**
	 * Format tags array for Mailchimp API.
	 *
	 * Converts array of tag names to the format expected by Mailchimp:
	 * {"tags": [{"name": "tag-name", "status": "active|inactive"}]}
	 *
	 * @param array  $tags   Array of tag names.
	 * @param string $status Tag status: 'active' or 'inactive'.
	 *
	 * @return array Formatted tags structure.
	 */
	private function format_tags_for_api( $tags, $status ) {
		$formatted_tags = array();

		foreach ( $tags as $tag_name ) {
			$formatted_tags[] = array(
				'name'   => $tag_name,
				'status' => $status,
			);
		}

		return array( 'tags' => $formatted_tags );
	}

	/**
	 * Add a note to a contact.
	 *
	 * @param string     $list_id     The list.
	 * @param string     $email       The contact.
	 * @param string     $note        The note.
	 * @param array|null $action_data The running action's data; marks the write for background dispatch.
	 *
	 * @return array The platform response.
	 * @throws Exception
	 */
	public function add_note_to_contact( $list_id, $email, $note, $action_data = null ) {
		return $this->api_request(
			array(
				'action'    => 'add_subscriber_note',
				'list_id'   => $list_id,
				'user_hash' => $this->generate_user_email_hash( $email ),
				'note'      => wp_json_encode( array( 'note' => $note ) ),
			),
			$action_data
		);
	}

	/**
	 * Generate user hash from email.
	 *
	 * @param string $email
	 *
	 * @return string
	 */
	private function generate_user_email_hash( $email ) {
		return md5( strtolower( trim( $email ) ) );
	}
}
