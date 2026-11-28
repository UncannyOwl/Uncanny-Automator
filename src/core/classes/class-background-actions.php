<?php

namespace Uncanny_Automator;

use Uncanny_Automator\Integrations\Common\Tokens\User_Ip_Address;
use WP_Error;

use function Uncanny_Automator\App\Infrastructure\automator_license_manager;

/**
 * Class Background_Actions
 *
 * @package Uncanny_Automator
 */
class Background_Actions {

	/**
	 * @var
	 */
	public $action;
	/**
	 * @var
	 */
	public $action_code;

	/**
	 * @var
	 */
	public $last_response;

	/**
	 *
	 */
	const IS_USED_FOR_ACTION_TOKEN = 'is_used_for_action_token';
	/**
	 *
	 */
	const ENDPOINT = '/async_action/';
	/**
	 * The legacy setting. Frozen since 8.0.0: read, never saved from the UI.
	 */
	const OPTION_NAME = 'uncanny_automator_background_actions';

	/**
	 * The action_data key that carries the dispatching visitor's IP to the loopback request.
	 *
	 * @since 8.1.1
	 */
	const DISPATCHING_IP_KEY = 'dispatching_user_ip';

	/**
	 * __construct
	 *
	 * @return void
	 */
	public function __construct() {

		add_action( 'rest_api_init', array( $this, 'register_rest_endpoint' ) );

		// The priority is important here. We need to make sure we run this filter after scheduling the actions.
		add_filter( 'automator_before_action_executed', array( $this, 'maybe_send_to_background' ), 200, 1 );

		add_action( 'automator_settings_advanced_tab_view', array( $this, 'settings_output' ), 0 );

		add_action( 'automator_activation_before', array( $this, 'add_option' ) );
		//add_action( 'automator_daily_healthcheck', array( $this, 'add_option' ) );
		add_action( 'automator_daily_healthcheck', array( self::class, 'renew_license_check' ) );

		add_filter( 'perfmatters_rest_api_exceptions', array( $this, 'add_rest_api_exception' ) );
	}

	/**
	 * add_rest_api_exception for perfmatters.
	 *
	 * @param mixed $exceptions
	 *
	 * @return void
	 */
	public function add_rest_api_exception( $exceptions ) {
		$exceptions[] = 'uap';

		return $exceptions;
	}

	/**
	 * Renews the license check automatically by deleting the stored transient
	 * that tells Automator that the connected license is invalid.
	 *
	 * Made static so that its portable anywhere in case its needed to renew the license check.
	 *
	 * @since 5.2
	 *
	 * @return void
	 */
	public static function renew_license_check() {
		// Force-refresh wipes the success + failure transients and re-fetches.
		try {
			return automator_license_manager()->get_license_data( true );
		} catch ( \Exception $e ) {
			automator_log( $e->getMessage(), 'renew_license_check failed', AUTOMATOR_DEBUG_MODE );
		}
	}

	/**
	 * add_option
	 *
	 * @return void
	 */
	public function add_option() {

		$current_option  = automator_get_option( self::OPTION_NAME, 'option_does_not_exist' );
		$bg_actions_work = $this->test_endpoint();

		if ( 'option_does_not_exist' === $current_option ) {
			automator_add_option( self::OPTION_NAME, $bg_actions_work );

			return;
		}

		if ( '1' === $current_option && '0' === $bg_actions_work ) {
			automator_update_option( self::OPTION_NAME, '0' );
		}
	}

	/**
	 * register_rest_endpoint
	 *
	 * @return void
	 */
	public function register_rest_endpoint() {

		register_rest_route(
			AUTOMATOR_REST_API_END_POINT,
			self::ENDPOINT,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'background_action_rest' ),
				'permission_callback' => array( $this, 'validate_rest_call' ),
			)
		);
	}

	/**
	 * maybe_send_to_background
	 *
	 * This function will check if the action should sent to background.
	 *
	 * @param array $action
	 *
	 * @return array
	 */
	public function maybe_send_to_background( $action ) {

		$this->action      = $action;
		$this->action_code = $this->get_action_code( $action );

		try {

			$this
				->is_not_doing_cron()
				->not_scheduled()
				->can_process_further()
				->should_process_in_background()
				->is_not_already_processed()
				->action_tokens_not_used_in_other_actions()
				->send_to_background();

		} catch ( \Exception $e ) {
			automator_log( $e->getMessage() );
		}

		return $this->action;
	}

	/**
	 * not_scheduled
	 *
	 * Will throw an exception if the action is scheduled or delayed.
	 *
	 * @return $this
	 * @throws \Exception
	 */
	public function not_scheduled() {

		if ( ! empty( $this->action['action_data']['meta']['async_mode'] ) ) {
			throw new \Exception( esc_html__( 'This action is scheduled or delayed', 'uncanny-automator' ) );
		}

		return $this;
	}

	/**
	 * can_process_further
	 *
	 * Will throw an exception if the action was prevented from processing further earlier.
	 *
	 * @return $this
	 */
	public function can_process_further() {

		if ( isset( $this->action['process_further'] ) && false === $this->action['process_further'] ) {
			throw new \Exception( esc_html__( 'This action was prevented from processing earlier', 'uncanny-automator' ) );
		}

		return $this;
	}

	/**
	 * should_process_in_background
	 *
	 * @return $this
	 */
	public function should_process_in_background() {

		$process_in_bg = $this->bg_actions_enabled() && $this->is_bg_action();

		$process_in_bg = apply_filters( 'automator_action_should_process_in_background', $process_in_bg, $this->action );

		if ( ! $process_in_bg ) {
			throw new \Exception( esc_html__( 'This action is not set to run in background', 'uncanny-automator' ) );
		}

		return $this;
	}

	/**
	 * Because of ticket #42462. When a user submits a post with a term and tax,
	 * it creates a cron schedule to run the trigger, because of it, the cron fires
	 * the action, the action then runs twice
	 *
	 * @return $this
	 * @throws \Exception
	 */
	public function is_not_doing_cron() {
		if ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) {
			throw new \Exception( esc_html__( 'WP cron is running', 'uncanny-automator' ) );
		}

		return $this;
	}

	/**
	 * is_not_already_processed
	 *
	 * Will throw an exception if the action was already processed.
	 *
	 * @return $this
	 */
	public function is_not_already_processed() {
		if ( isset( $this->action['action_data']['background_action_processed'] ) ) {
			throw new \Exception( esc_html__( 'Background action already processed', 'uncanny-automator' ) );
		}

		return $this;
	}

	/**
	 * @return $this
	 * @throws \Exception
	 */
	public function action_tokens_not_used_in_other_actions() {
		$action_id             = $this->action['action_data']['ID'];
		$action_tokens_used_in = get_post_meta( $action_id, self::IS_USED_FOR_ACTION_TOKEN, true );
		if ( ! empty( $action_tokens_used_in ) && is_numeric( $action_tokens_used_in ) && 0 !== absint( $action_tokens_used_in ) ) {
			/* translators: Action ID */
			throw new \Exception(
				sprintf(
				/* translators: %d refers to the action ID where the token is used. */
					esc_html__( "Action's token used in ID: %d action", 'uncanny-automator' ),
					intval( $action_tokens_used_in )
				)
			);
		}

		return $this;
	}

	/**
	 * bg_actions_enabled
	 *
	 * @return bool
	 */
	public function bg_actions_enabled() {
		$value = automator_get_option( self::OPTION_NAME, '1' );

		return '1' === $value;
	}

	/**
	 * @return mixed|null
	 */
	public function is_bg_action() {

		$bg_action = Automator()->get->value_from_action_meta( $this->action_code, 'background_processing' );

		$bg_action = apply_filters( 'automator_is_background_action', $bg_action, $this->action );

		return $bg_action;
	}

	/**
	 * send_to_background
	 *
	 * @return $this
	 */
	public function send_to_background( $blocking = false ) {

		$url = get_rest_url() . AUTOMATOR_REST_API_END_POINT . self::ENDPOINT;

		// The loopback's client is the server, so the visitor's IP travels in the signed payload.
		$payload = $this->action;
		$payload['action_data'][ self::DISPATCHING_IP_KEY ] = User_Ip_Address::from_request();

		$auth        = new Auth();
		$secret_key  = $auth->get_secret_key();
		$timestamp   = time();
		$action_json = wp_json_encode( $payload );
		$data        = $action_json . $timestamp;
		$signature   = $auth->generate_token( $data, $secret_key );

		$request = array(
			'body'    => wp_json_encode(
				array(
					'action'    => $payload,
					'timestamp' => $timestamp,
					'signature' => $signature,
				)
			),
			'headers' => array(
				'Content-Type' => 'application/json',
				'User-Agent'   => 'UncannyAutomator/' . AUTOMATOR_PLUGIN_VERSION,
			),
		);

		if ( false === $blocking ) {
			$request['timeout']  = 0.01;
			$request['blocking'] = false;
		}

		// Call the endpoint to make sure that the process runs at the background.
		// Store the response for unit tests simplification.
		$this->last_response = $this->remote_post( $url, $request );

		$this->action['process_further'] = false;

		// Signal to Action_Run_Stage::is_action_skipped() that this is a
		// deferred async dispatch, not a true skip. Consumer writes
		// IN_PROGRESS to uap_action_log (resolver treats as "has_scheduled")
		// so Stage 4 defers finalize_recipe() until the REST worker lands.
		// Without this the row is marked SKIPPED and Stage 4 incorrectly
		// finalizes the recipe as COMPLETED while async is in-flight.
		$this->action['process_further_reason'] = 'background_dispatch';

		return $this;
	}

	/**
	 * remote_post
	 *
	 * @param string $url
	 * @param mixed $request
	 *
	 * @return mixed
	 */
	public function remote_post( $url, $request ) {
		return wp_safe_remote_post( $url, $request );
	}

	/**
	 * test_endpoint
	 *
	 * Test if the endpoint for background action is reachable.
	 *
	 * @return string
	 */
	public function test_endpoint() {

		$this->action = array(
			'process_further' => false,
			'action_data'     => array(
				'ID'   => 999,
				'meta' => array(
					'integration' => 'WP',
					'code'        => 'REST_API_TEST',
				),
			),
		);

		$this->send_to_background( true );

		$error = $this->rest_api_error();

		if ( null === $error || empty( $error ) ) {
			return '1';
		}

		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION_NAME, self::OPTION_NAME, $error, 'error' );
		}

		return '0';
	}

	/**
	 * rest_api_error
	 *
	 * @return string
	 */
	public function rest_api_error() {

		if ( empty( $this->last_response ) ) {
			return esc_html__( 'No response from the server', 'uncanny-automator' );
		}

		if ( is_wp_error( $this->last_response ) ) {
			return $this->last_response->get_error_message();
		}

		if ( 200 === wp_remote_retrieve_response_code( $this->last_response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $this->last_response ), true );

		if ( ! empty( $body['message'] ) ) {
			return $body['message'];
		}

		return esc_html__( 'Unknown REST API error', 'uncanny-automator' );
	}

	/**
	 * validate_rest_call
	 *
	 * @param mixed $request
	 *
	 * @return bool
	 */
	public function validate_rest_call( $request ) {

		$body_params = $request->get_json_params();

		// Ensure request contains necessary data.
		if ( empty( $body_params['action'] ) || empty( $body_params['action']['action_data'] ) || empty( $body_params['signature'] ) || empty( $body_params['timestamp'] ) ) {
			return new WP_Error( 'unauthorized_request', esc_html__( 'Unauthorized request', 'uncanny-automator' ), array( 'status' => 403 ) );
		}

		if ( isset( $body_params['action']['action_data']['background_action_processed'] ) ) {
			return false;
		}

		// Verify request timstamp (Prevents replay attacks).
		if ( abs( time() - (int) $body_params['timestamp'] ) > 60 ) { // 1 minutes max difference.
			return new WP_Error( 'expired_request', esc_html__( 'Request timestamp expired', 'uncanny-automator' ), array( 'status' => 403 ) );
		}

		// Verify request signature (Prevents tampering).
		$auth               = new Auth();
		$secret_key         = $auth->get_secret_key();
		$data               = wp_json_encode( $body_params['action'] ) . $body_params['timestamp'];
		$expected_signature = $auth->generate_token( $data, $secret_key );

		if ( ! hash_equals( $expected_signature, $body_params['signature'] ) ) {
			return new WP_Error( 'invalid_signature', esc_html__( 'Invalid request signature', 'uncanny-automator' ), array( 'status' => 403 ) );
		}

		return true;
	}

	/**
	 * background_action_rest
	 *
	 * @return void
	 */
	public function background_action_rest( $request ) {
		// Read request JSON parameters.
		$params = $request->get_json_params();

		$action = $params['action'];

		$action = apply_filters( 'automator_before_background_action_executed', $action );

		if ( isset( $action['process_further'] ) && false === boolval( $action['process_further'] ) ) {
			automator_log( 'Action was skipped by automator_before_background_action_executed filter.' );
			return;
		}

		// A dispatch from before this key existed leaves it out: the token then reads this request, as it did.
		User_Ip_Address::use_dispatching_ip( $action['action_data'][ self::DISPATCHING_IP_KEY ] ?? null );

		try {
			$this->run_action( $action );
		} finally {
			User_Ip_Address::use_dispatching_ip( null );
		}
	}

	/**
	 * run_action
	 *
	 * This function  will run the actions at the background.
	 *
	 * @param array $action
	 *
	 * @return void
	 */
	public function run_action( $action ) {

		$action_code = $this->get_action_code( $action );

		$action_execution_function = Automator()->get->action_execution_function_from_action_code( $action_code );

		if ( isset( $action['process_further'] ) ) {
			unset( $action['process_further'] );
		}

		$action['action_data']['background_action_processed'] = time();

		try {
			call_user_func_array( $action_execution_function, $action );
			do_action( 'automator_bg_action_after_run', $action );
		} catch ( \Error $e ) {
			$this->complete_with_error( $action, $e->getMessage() );
		} catch ( \Exception $e ) {
			$this->complete_with_error( $action, $e->getMessage() );
		}

		// Finalize recipe status — action() no longer calls recipe().
		$this->finalize_recipe_status( $action );
	}

	/**
	 * Finalize recipe status after a background action completes.
	 *
	 * Uses finalize_recipe() which reads all action statuses from DB
	 * in one pass via Recipe_Status_Resolver + severity guard.
	 *
	 * @param array $action The action array with recipe_id, user_id, args.
	 *
	 * @return void
	 */
	private function finalize_recipe_status( $action ) {

		$recipe_id     = absint( $action['recipe_id'] ?? 0 );
		$user_id       = absint( $action['user_id'] ?? 0 );
		$recipe_log_id = absint( $action['args']['recipe_log_id'] ?? 0 );

		if ( 0 === $recipe_log_id ) {
			return;
		}

		Automator()->recipe_runner->finalize_recipe(
			$recipe_id,
			$user_id,
			$recipe_log_id,
			$action['args'] ?? array()
		);
	}

	/**
	 * complete_with_error
	 *
	 * @param mixed $action
	 * @param mixed $error
	 *
	 * @return void
	 */
	public function complete_with_error( $action, $error = '' ) {

		$recipe_id = $action['recipe_id'];
		$user_id   = $action['user_id'];

		$action['action_data']['complete_with_errors'] = true;

		Automator()->complete->action( $user_id, $action['action_data'], $recipe_id, $error );
	}

	/**
	 * get_action_code
	 *
	 * @param mixed $action
	 *
	 * @return mixed
	 */
	public function get_action_code( $action ) {
		return empty( $action['action_data']['meta']['code'] ) ? null : $action['action_data']['meta']['code'];
	}

	/**
	 * maybe_show_error
	 *
	 * @return void
	 */
	public function maybe_show_error() {

		$error_message = '';

		$errors = (array) get_settings_errors( self::OPTION_NAME );

		if ( empty( $errors ) ) {
			return;
		}

		$error         = array_shift( $errors );
		$error_message = $error['message'];

		?>

		<uas-alert class="uap-spacing-top" type="error"
					heading="<?php esc_html_e( 'Background actions have been automatically disabled because an error was detected:', 'uncanny-automator' ); ?>">

			<?php echo esc_html( $error_message ); ?>

		</uas-alert>

		<?php
	}

	/**
	 * settings_output
	 *
	 * Outputs the background action setting, frozen since 8.0.0: the switch
	 * shows the value the site had and cannot be changed. Nothing registers
	 * the option for saving any more.
	 *
	 * @param mixed $action
	 *
	 * @return void
	 */
	public function settings_output() {

		$bg_actions_enabled = $this->bg_actions_enabled();

		?>

		<?php $this->maybe_show_error(); ?>

		<div class="uap-field uap-spacing-top--small">

			<uo-switch
				id="<?php echo esc_attr( self::OPTION_NAME ); ?>"
				<?php echo $bg_actions_enabled ? 'checked' : ''; ?>
				disabled

				status-label="<?php esc_attr_e( 'Enabled', 'uncanny-automator' ); ?>,<?php esc_attr_e( 'Disabled', 'uncanny-automator' ); ?>"

				class="uap-spacing-top"
			></uo-switch>

			<div class="uap-field-description">
				<?php esc_html_e( 'When enabled, actions that send data to an external site or service will be run in a background process to accelerate the execution of recipes.', 'uncanny-automator' ); ?>
			</div>

			<div class="uap-field-description">
				<?php esc_html_e( 'This setting is retired. It keeps the value it had before Uncanny Automator 8.0.0 and can no longer be changed.', 'uncanny-automator' ); ?>
			</div>

		</div>
		<?php
	}
}
