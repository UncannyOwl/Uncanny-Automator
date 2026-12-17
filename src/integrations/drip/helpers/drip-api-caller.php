<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;
use Exception;

/**
 * Class Drip_Api_Caller
 *
 * Each call goes where Drip_Route says (core's App_V3_Route_Caller):
 * `/v3/drip/<route>` on the site's platform connection, or `/v2/drip` with the
 * site's `/v2` sign-in while its take-over has not landed or the off-switch
 * sends it back. The route is decided once per call, and the body follows it.
 *
 * The Drip account a call acts on is the body's `account_id`, empty for the
 * connection's default. On `/v3` it goes as it is (left out when empty). On
 * `/v2` it leaves the body and replaces the account of the sign-in the call
 * posts (`client.account.id`, which the platform's `/v2` reads), so a saved
 * recipe that names no account runs on the stored account, as before.
 *
 * Record an event, record an order and the workflows are `/v3` only: they
 * are pinned there, and a site with no connection is told so by the shared
 * caller.
 *
 * @package Uncanny_Automator
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Api_Caller extends App_V3_Route_Caller {

	/** Where the calls go with the site's `/v2` sign-in. */
	const V2_ENDPOINT = 'v2/drip';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/drip';

	/** Each `/v2` action's `/v3` route, in the snake case the request builder turns into the path. */
	const V3_ACTIONS = array(
		'account_info'  => 'list_accounts',
		'get_tags'      => 'list_tags',
		'get_campaigns' => 'list_campaigns',
		'custom_fields' => 'list_custom_fields',
	);

	/** The `/v2` sign-in's account a call names instead of the stored one. */
	const ACCOUNT_ARG = 'drip_account_id';

	/**
	 * Whether the call being sent named its route, so its body's `action` is a field of its own.
	 *
	 * @var bool
	 */
	private $names_route = false;

	////////////////////////////////////////////////////////////
	// Abstract method implementations
	////////////////////////////////////////////////////////////

	/**
	 * Set properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Backward compatibility - Drip uses the 'client' key for the credentials param.
		$this->set_credential_request_key( 'client' );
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
		return Drip_App_Helpers::class;
	}

	/**
	 * Prepare request credentials: the stored sign-in, JSON-encoded, with the
	 * account the call names in place of the stored one.
	 *
	 * @param array $credentials The stored credentials.
	 * @param array $args        Additional arguments.
	 *
	 * @return string JSON-encoded credentials.
	 */
	public function prepare_request_credentials( $credentials, $args ) {

		$account = is_array( $args ) && is_string( $args[ self::ACCOUNT_ARG ] ?? null ) ? $args[ self::ACCOUNT_ARG ] : '';

		if ( '' !== $account && is_array( $credentials ) ) {
			$stored                       = is_array( $credentials['account'] ?? null ) ? $credentials['account'] : array();
			$credentials['account']       = $stored;
			$credentials['account']['id'] = $account;
		}

		return wp_json_encode( $credentials );
	}

	/**
	 * A resend from the logs keeps the Drip account the call was sent to: the logged `/v2` sign-in (`client`) names it as
	 * `account.id`, and the fresh sign-in the resend takes would otherwise name the default account.
	 *
	 * @since 8.3.0
	 *
	 * @param array $body The logged request body.
	 *
	 * @return array
	 */
	protected function resend_credential_args( $body ) {
		$logged  = is_array( $body ) ? ( $body[ $this->get_credential_request_key() ] ?? null ) : null;
		$logged  = is_string( $logged ) ? json_decode( $logged, true ) : $logged;
		$account = is_array( $logged ) && is_array( $logged['account'] ?? null ) ? ( $logged['account']['id'] ?? null ) : null;

		if ( ! is_scalar( $account ) || '' === trim( (string) $account ) ) {
			return array();
		}

		return array( self::ACCOUNT_ARG => trim( (string) $account ) );
	}

	/**
	 * Send a call, with its Drip account where its route takes it.
	 *
	 * @param mixed      $body        The body, or the single action string.
	 * @param array|null $action_data The action data.
	 * @param array      $args        The arguments.
	 *
	 * @return array
	 * @throws Exception When the call fails.
	 */
	public function api_request( $body, $action_data = null, $args = array() ) {

		$names_route       = is_array( $args ) && is_string( $args['route'] ?? null ) && '' !== $args['route'];
		$previous          = $this->names_route;
		$this->names_route = $names_route;

		if ( is_array( $body ) ) {
			$args = $this->with_account_args( $body, $args );
		}

		try {
			return parent::api_request( $body, $action_data, $args );
		} finally {
			$this->names_route = $previous;
		}
	}

	/**
	 * The body's Drip account, where its route takes it: on `/v3` in the body
	 * (left out when empty), on `/v2` in the arguments the sign-in is posted
	 * with.
	 *
	 * "Default account" (empty) on `/v3` while the `/v2` sign-in is kept is
	 * that sign-in's account, as it was on `/v2`: the connection's own default
	 * may be none or another account until retirement proves them the same and
	 * deletes the sign-in ({@see Drip_Local_Token::read_resource()}).
	 *
	 * @param array $body The body; its `account_id` is taken out on `/v2` and when empty.
	 * @param mixed $args The arguments.
	 *
	 * @return array The arguments.
	 */
	private function with_account_args( array &$body, $args ) {

		$args = is_array( $args ) ? $args : array();

		if ( ! array_key_exists( 'account_id', $body ) ) {
			return $args;
		}

		$account = is_scalar( $body['account_id'] ) ? trim( (string) $body['account_id'] ) : '';

		if ( '' === $account && $this->on_v3() ) {
			$account = Drip_Adoption_Context::account_id( automator_get_option( Drip_Route::LOCAL_TOKEN_OPTION, array() ) );
		}

		if ( '' === $account || ! $this->on_v3() ) {
			unset( $body['account_id'] );
		} else {
			$body['account_id'] = $account;
		}

		if ( '' !== $account && ! $this->on_v3() ) {
			$args[ self::ACCOUNT_ARG ] = $account;
		}

		return $args;
	}

	/**
	 * Check a `/v2` answer for errors: the shared 400 handling, then Drip's
	 * own `errors` list.
	 *
	 * @param array $response The API response.
	 * @param array $args     The request arguments.
	 *
	 * @return void
	 * @throws Exception If errors are found.
	 */
	protected function check_for_v2_errors( $response, $args ) {

		if ( isset( $response['statusCode'] ) && 400 === $response['statusCode'] ) {
			$this->handle_400_error( $response, $args );
		}

		if ( empty( $response['data']['errors'] ) || ! is_array( $response['data']['errors'] ) ) {
			return;
		}

		$error_message = '';

		foreach ( $response['data']['errors'] as $error ) {
			$error_message .= ( $error['code'] ?? '' ) . ': ' . ( $error['message'] ?? '' ) . "\r\n";
		}

		throw Action_Error_Exception::from_http_status( esc_html( trim( $error_message ) ), absint( $response['statusCode'] ?? 0 ) );
	}

	/**
	 * The body as the `/v3` route takes it: the action as its route.
	 *
	 * @param mixed $body The body, or the single action string.
	 *
	 * @return array
	 */
	protected function v3_body( $body ) {
		$body = is_array( $body ) ? $body : array( 'action' => (string) $body );

		if ( $this->names_route ) {
			return $body;
		}

		$action = (string) ( $body['action'] ?? '' );

		$body['action'] = self::V3_ACTIONS[ $action ] ?? $action;

		return $body;
	}

	////////////////////////////////////////////////////////////
	// Data fetching — account, tags, campaigns, fields, workflows
	////////////////////////////////////////////////////////////

	/**
	 * Get account info using a raw OAuth token, on `/v2`: the sign-in that
	 * just came back is not stored yet.
	 *
	 * @param array $token The OAuth token.
	 *
	 * @return array|false Account info or false on failure.
	 */
	public function get_account_info( $token ) {

		$body = array(
			'action' => 'account_info',
			'client' => wp_json_encode( array( 'token' => $token ) ),
		);

		$response = $this->request_on( false, $body, null, array( 'exclude_credentials' => true ) );

		if ( empty( $response['data']['accounts'] ) ) {
			return false;
		}

		return array_shift( $response['data']['accounts'] );
	}

	/**
	 * The Drip accounts the login reaches, each with its id and name.
	 *
	 * @return array<int, array{id: string, name: string, url: string}>
	 * @throws Exception When Drip can't be read.
	 */
	public function get_accounts() {
		return $this->read_accounts()['accounts'];
	}

	/**
	 * The Drip accounts the login reaches and the connection's default account as the platform names it: `default` is
	 * the id `default_account_id` carries, null when it is null, empty, or the answer carries none (a `/v2` answer
	 * has none: its default is the sign-in's account, {@see self::default_account_id()}).
	 *
	 * @since 8.3.0
	 *
	 * @return array{accounts: array<int, array{id: string, name: string, url: string}>, default: string|null}
	 * @throws Exception When Drip can't be read.
	 */
	public function read_accounts() {

		$response = $this->api_request( 'account_info' );
		$accounts = array();

		foreach ( (array) ( $response['data']['accounts'] ?? array() ) as $account ) {
			if ( ! is_array( $account ) || ! is_scalar( $account['id'] ?? null ) || '' === (string) $account['id'] ) {
				continue;
			}
			$accounts[] = array(
				'id'   => (string) $account['id'],
				'name' => is_string( $account['name'] ?? null ) && '' !== $account['name'] ? $account['name'] : (string) $account['id'],
				'url'  => is_string( $account['url'] ?? null ) ? $account['url'] : '',
			);
		}

		$named = $response['data']['default_account_id'] ?? null;

		return array(
			'accounts' => $accounts,
			'default'  => is_scalar( $named ) && '' !== (string) $named ? (string) $named : null,
		);
	}

	/**
	 * The default account an action left on "Default account" acts on through this caller's route: on `/v2` the
	 * account the sign-in names; on `/v3` the default `$read`, the list just read there, names ('' for none). The
	 * retirement compares the two before the `/v2` sign-in is deleted.
	 *
	 * @since 8.3.0
	 *
	 * @param array $read What {@see self::read_accounts()} gave on this route.
	 *
	 * @return string
	 */
	public function default_account_id( array $read ) {
		if ( ! $this->on_v3() ) {
			return Drip_Adoption_Context::account_id( $this->helpers->get_credentials() );
		}

		return $this->helpers->observe_platform_accounts( $read );
	}

	/**
	 * Get tags from a Drip account.
	 *
	 * @param string $account The Drip account; '' for the connection's default.
	 *
	 * @return string[]
	 * @throws Exception When Drip can't be read.
	 */
	public function read_tags( $account = '' ) {

		$response = $this->api_request( $this->with_account( array( 'action' => 'get_tags' ), $account ) );

		return array_values( array_filter( (array) ( $response['data']['tags'] ?? array() ), 'is_string' ) );
	}

	/**
	 * Get campaigns from a Drip account.
	 *
	 * @param string $account The Drip account; '' for the connection's default.
	 *
	 * @return array[]
	 * @throws Exception When Drip can't be read.
	 */
	public function read_campaigns( $account = '' ) {

		$response = $this->api_request( $this->with_account( array( 'action' => 'get_campaigns' ), $account ) );

		return array_values( array_filter( (array) ( $response['data']['campaigns'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Get custom fields from a Drip account, as "name (custom field)" => name.
	 *
	 * @param string $account The Drip account; '' for the connection's default.
	 *
	 * @return array<string, string>
	 * @throws Exception When Drip can't be read.
	 */
	public function read_custom_fields( $account = '' ) {
		return $this->format_custom_fields( $this->read_custom_field_identifiers( $account ) );
	}

	/**
	 * Every custom field identifier of a Drip account, as Drip lists them (`first_name` and `last_name` included).
	 *
	 * @since 8.3.0
	 *
	 * @param string $account The Drip account; '' for the connection's default.
	 *
	 * @return string[]
	 * @throws Exception When Drip can't be read.
	 */
	public function read_custom_field_identifiers( $account = '' ) {

		$response = $this->api_request( $this->with_account( array( 'action' => 'custom_fields' ), $account ) );

		if ( empty( $response['data']['custom_field_identifiers'] ) || ! is_array( $response['data']['custom_field_identifiers'] ) ) {
			return array();
		}

		return array_values( array_filter( $response['data']['custom_field_identifiers'], 'is_string' ) );
	}

	/**
	 * The account's workflows, on `/v3` only.
	 *
	 * @param string $account The Drip account; '' for the connection's default.
	 * @param string $status  active, paused, draft or all.
	 *
	 * @return array[]
	 * @throws Exception When Drip can't be read, or the site has no connection.
	 */
	public function read_workflows( $account = '', $status = 'active' ) {

		$body = $this->with_account(
			array(
				'action' => 'list_workflows',
				'status' => $status,
			),
			$account
		);

		$response = $this->request_on( true, $body );

		return array_values( array_filter( (array) ( $response['data']['workflows'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Tags as select options.
	 *
	 * @param string[] $tags The tags.
	 *
	 * @return array
	 */
	public static function tag_options( array $tags ) {
		$options = array();
		foreach ( $tags as $tag ) {
			$options[] = array(
				'text'  => $tag,
				'value' => $tag,
			);
		}

		return $options;
	}

	/**
	 * Campaigns as select options.
	 *
	 * @param array[] $campaigns The campaigns.
	 *
	 * @return array
	 */
	public static function campaign_options( array $campaigns ) {
		$options = array();
		foreach ( $campaigns as $campaign ) {
			$options[] = array(
				'text'  => $campaign['name'] ?? '',
				'value' => $campaign['id'] ?? '',
			);
		}

		return $options;
	}

	/**
	 * The default subscriber fields and the custom ones as select options.
	 *
	 * @param array<string, string> $custom_fields The custom fields, as "name (custom field)" => name.
	 *
	 * @return array
	 */
	public static function field_options( array $custom_fields ) {
		$options = array();
		foreach ( array_merge( DRIP_CREATE_SUBSCRIBER::default_fields(), $custom_fields ) as $field_name => $field_value ) {
			$options[] = array(
				'value' => $field_value,
				'text'  => $field_name,
			);
		}

		return $options;
	}

	/**
	 * Format custom fields from API response.
	 *
	 * @param array $fields The raw custom field identifiers.
	 *
	 * @return array
	 */
	public function format_custom_fields( $fields ) {

		$custom_fields = array();

		$fields_to_exclude = array(
			'first_name',
			'last_name',
		);

		foreach ( $fields as $field ) {

			if ( in_array( $field, $fields_to_exclude, true ) ) {
				continue;
			}

			$custom_fields[ $field . ' (custom field)' ] = $field;
		}

		return $custom_fields;
	}

	////////////////////////////////////////////////////////////
	// Action requests — subscriber operations
	////////////////////////////////////////////////////////////

	/**
	 * Create a subscriber.
	 *
	 * @param string $subscriber_json JSON-encoded subscriber data.
	 * @param array  $action_data     The action data.
	 * @param string $account         The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function create_subscriber( $subscriber_json, $action_data, $account = '' ) {

		$body = array(
			'action'     => 'create_subscriber',
			'subscriber' => $subscriber_json,
		);

		return $this->api_request( $this->with_account( $body, $account ), $action_data );
	}

	/**
	 * Add a tag to a subscriber.
	 *
	 * @param string $email       The subscriber email.
	 * @param string $tag         The tag to add.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function add_tag( $email, $tag, $action_data, $account = '' ) {

		$body = array(
			'action' => 'add_tag',
			'email'  => $email,
			'tag'    => $tag,
		);

		return $this->api_request( $this->with_account( $body, $account ), $action_data );
	}

	/**
	 * Remove a tag from a subscriber.
	 *
	 * @param string $email       The subscriber email.
	 * @param string $tag         The tag to remove.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function remove_tag( $email, $tag, $action_data, $account = '' ) {

		$body = array(
			'action' => 'remove_tag',
			'email'  => $email,
			'tag'    => $tag,
		);

		return $this->api_request( $this->with_account( $body, $account ), $action_data );
	}

	/**
	 * Unsubscribe from all mailings.
	 *
	 * @param string $email       The subscriber email.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function unsubscribe_all( $email, $action_data, $account = '' ) {

		$body = array(
			'action' => 'unsubscribe_all',
			'email'  => $email,
		);

		return $this->api_request( $this->with_account( $body, $account ), $action_data );
	}

	/**
	 * Delete a subscriber.
	 *
	 * @param string $email       The subscriber email.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function delete_subscriber( $email, $action_data, $account = '' ) {

		$body = array(
			'action' => 'delete_subscriber',
			'email'  => $email,
		);

		return $this->api_request( $this->with_account( $body, $account ), $action_data );
	}

	/**
	 * Subscribe to a campaign.
	 *
	 * @param string $email       The subscriber email.
	 * @param string $campaign_id The campaign ID.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function subscribe_to_campaign( $email, $campaign_id, $action_data, $account = '' ) {

		$body = array(
			'action'      => 'subscribe_to_campaign',
			'email'       => $email,
			'campaign_id' => $campaign_id,
		);

		return $this->api_request( $this->with_account( $body, $account ), $action_data );
	}

	/**
	 * Remove from a campaign.
	 *
	 * @param string $email       The subscriber email.
	 * @param string $campaign_id The campaign ID.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function remove_from_campaign( $email, $campaign_id, $action_data, $account = '' ) {

		$body = array(
			'action'      => 'remove_from_campaign',
			'email'       => $email,
			'campaign_id' => $campaign_id,
		);

		return $this->api_request( $this->with_account( $body, $account ), $action_data );
	}

	/**
	 * Record a custom event on a subscriber, on `/v3`. The event's name is the
	 * body's own `action` field, so the call names its route.
	 *
	 * @param array  $event       The event: `email`, `action`, and optionally `properties`, `occurred_at`, `prospect`.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function record_event( array $event, $action_data, $account = '' ) {

		return $this->request_on( true, $this->with_account( $event, $account ), $action_data, $this->route_args( 'record_event' ) );
	}

	/**
	 * Record an order's activity, on `/v3`. The order's action is the body's
	 * own `action` field, so the call names its route.
	 *
	 * @param array  $order       The order, as the route takes it.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function record_order( array $order, $action_data, $account = '' ) {

		return $this->request_on( true, $this->with_account( $order, $account ), $action_data, $this->route_args( 'record_order' ) );
	}

	/**
	 * Start a subscriber on a workflow, on `/v3`.
	 *
	 * @param string $email       The subscriber email.
	 * @param string $workflow_id The workflow.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function start_workflow( $email, $workflow_id, $action_data, $account = '' ) {

		$body = array(
			'action'      => 'start_workflow',
			'email'       => $email,
			'workflow_id' => $workflow_id,
		);

		return $this->request_on( true, $this->with_account( $body, $account ), $action_data );
	}

	/**
	 * Remove a subscriber from a workflow, on `/v3`.
	 *
	 * @param string $email       The subscriber email.
	 * @param string $workflow_id The workflow.
	 * @param array  $action_data The action data.
	 * @param string $account     The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	public function remove_from_workflow( $email, $workflow_id, $action_data, $account = '' ) {

		$body = array(
			'action'      => 'remove_from_workflow',
			'email'       => $email,
			'workflow_id' => $workflow_id,
		);

		return $this->request_on( true, $this->with_account( $body, $account ), $action_data );
	}

	/**
	 * Find a subscriber in a Drip account, on `/v3` only (`find-subscriber`). A read, sent with no action data, so it
	 * carries no Idempotency-Key and never goes to the background. The answer is a success found or not: its
	 * `data.found` says which.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $lookup  `subscriber_id`, or `email`, as typed.
	 * @param string $account The Drip account; '' for the connection's default.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the call, or the site has no connection.
	 */
	public function find_subscriber( array $lookup, $account = '' ) {

		$body = array_merge( array( 'action' => 'find_subscriber' ), $lookup );

		return $this->request_on( true, $this->with_account( $body, $account ) );
	}

	/**
	 * The body with the Drip account it acts on.
	 *
	 * @param array  $body    The body.
	 * @param string $account The Drip account; '' for the connection's default.
	 *
	 * @return array
	 */
	private function with_account( array $body, $account ) {
		$body['account_id'] = is_scalar( $account ) ? (string) $account : '';

		return $body;
	}

	/**
	 * The arguments of a call whose body has an `action` field of its own:
	 * the route is named, and the body goes as JSON so its numbers and flags
	 * keep their types.
	 *
	 * @param string $route The route.
	 *
	 * @return array
	 */
	private function route_args( $route ) {
		return array(
			'route'     => $route,
			'json_body' => true,
		);
	}
}
