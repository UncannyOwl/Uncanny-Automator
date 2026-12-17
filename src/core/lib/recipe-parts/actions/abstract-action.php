<?php
/**
 * Class Name
 *
 * Short description
 *
 * @class   Actions
 * @since   4.14
 * @version 4.14
 * @author  Ajay V.
 * @package Uncanny_Automator
 */


namespace Uncanny_Automator\Recipe;

use Uncanny_Automator\App\Integration_Catalog\Integration\Enums\Integration_Item_Types;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Abstract Actions
 *
 * @package Uncanny_Automator\Recipe
 */
abstract class Action {

	/**
	 * Action Setup. This trait handles action definitions.
	 */
	use Action_Setup;

	/**
	 * Item Requirements. What the action needs beyond its integration, and the answer stored at registration.
	 */
	use \Uncanny_Automator\Item_Requirements;

	/**
	 * One object per action: per class, or per code for a class that stands for many codes.
	 */
	use Item_Code_Identity;

	/**
	 * Action Conditions. This trait handles action conditions. This is where action conditionally executes. For
	 * example, a form ID has to be matched, a specific field needs to have a certain value.
	 */
	use Action_Conditions;

	/**
	 * Action Token Parser. This trait handles action meta's parser.
	 */
	use Action_Parser;

	/**
	 * Action Helpers. This trait repeated action helpers.
	 */
	use Action_Helpers;

	/**
	 * Action Process. This trait handles action execution.
	 */
	use Action_Process;

	/**
	 * Action Tokens.
	 */
	use Action_Tokens;

	/**
	 * errors
	 *
	 * @var array
	 */
	public $errors = array();

	/**
	 * Structured errors — typed Action_Error objects.
	 *
	 * Populated alongside $errors by add_log_error() (auto-inferred)
	 * and add_error() (explicit code). Carried on $action_data['structured_errors']
	 * for downstream consumers.
	 *
	 * @var \Uncanny_Automator\App\Recipe_Runner\Value_Objects\Action_Error[]
	 * @since 7.3
	 */
	public $structured_errors = array();

	/**
	 * user_id
	 *
	 * @var mixed
	 */
	public $user_id;

	/**
	 * action_data
	 *
	 * @var mixed
	 */
	protected $action_data;

	/**
	 * recipe_id
	 *
	 * @var mixed
	 */
	protected $recipe_id;

	/**
	 * args
	 *
	 * @var mixed
	 */
	protected $args;

	/**
	 * maybe_parsed
	 *
	 * @var mixed
	 */
	protected $maybe_parsed;

	/**
	 * Whether do_action() is running a step on this object.
	 *
	 * @since 8.3.0
	 *
	 * @var bool
	 */
	private $is_running_step = false;

	/**
	 * dependencies
	 *
	 * Use this variable for dependency injection.
	 *
	 * @var mixed
	 */
	protected $dependencies;

	/**
	 * item_helpers
	 *
	 * @var object|null
	 */
	protected $item_helpers;

	/**
	 * Set item helpers.
	 *
	 * @param object $helpers The helper object to set.
	 * @return void
	 */
	protected function set_item_helpers( $helpers ) {
		$this->item_helpers = $helpers;
	}

	/**
	 * Get item helpers.
	 *
	 * @return object|null The helper object or null if not set.
	 */
	protected function get_item_helpers() {
		return $this->item_helpers ?? null;
	}

	/**
	 * Set multiple helpers from dependencies.
	 *
	 * @param array $dependencies Array of dependency objects.
	 * @return void
	 */
	protected function set_helpers_from_dependencies( $dependencies ) {
		if ( ! empty( $dependencies ) && isset( $dependencies[0] ) ) {
			$this->set_item_helpers( $dependencies[0] );
		}
	}

	/**
	 * @var bool
	 */
	protected $complete_with_notice = false;

	/**
	 * __construct
	 *
	 * @param mixed $args
	 *
	 * @return void
	 */
	final public function __construct( ...$args ) {

		// One object per item: per class, or per code for a class that stands for many codes
		// (Item_Code_Identity). Free and Pro may both try to load the same action.
		if ( ! $this->claim_item_identity() ) {
			return;
		}

		$this->dependencies = $args;

		// Automatically set up helpers from dependencies
		$this->set_helpers_from_dependencies( $this->dependencies );

		$this->setup_action();

		if ( ! $this->is_built_for_its_code( $this->get_action_code() ) ) {
			return;
		}

		add_filter( 'automator_actions', array( $this, 'register_action' ) );

		if ( ! empty( $this->get_action_code() ) ) {
			$this->set_action_tokens(
				$this->define_tokens(),
				$this->get_action_code()
			);
		}
	}

	/**
	 * Define the action and store it with its requirements: in the actions the filter builds when they
	 * are met, on Automator's unavailable items when they are not.
	 *
	 * @param array $actions The actions registered so far, keyed by action code.
	 *
	 * @return array The actions, with this one when its requirements are met.
	 */
	public function register_action( $actions ) {

		$requirements = $this->evaluate_requirements();

		$action = array(
			'author'                => $this->get_author(),
			'support_link'          => $this->get_support_link(),
			'integration'           => $this->get_integration(),
			'is_pro'                => $this->is_is_pro(),
			'is_elite'              => $this->is_is_elite(),
			'is_deprecated'         => $this->is_is_deprecated(),
			'requires_user'         => $this->get_requires_user(),
			'code'                  => $this->get_action_code(),
			'meta_code'             => $this->get_action_meta(),
			'sentence'              => $this->get_sentence(),
			'select_option_name'    => $this->get_readable_sentence(),
			'execution_function'    => array( $this, 'do_action' ),
			'background_processing' => $this->get_background_processing(),
			'options_callback'      => array( $this, 'load_options' ),
			'loopable_tokens'       => $this->get_loopable_tokens(),
		);

		if ( ! empty( $this->get_buttons() ) ) {
			$action['buttons'] = $this->get_buttons();
		}

		// Extract manifest data if trait is used
		if ( $this->uses_item_manifest_trait() && is_callable( array( $this, 'extract_item_manifest_data' ) ) ) {
			$manifest = call_user_func( array( $this, 'extract_item_manifest_data' ) );
			if ( ! empty( $manifest ) ) {
				$action['manifest'] = $manifest;
			}
		}

		$action = $this->with_required_block_ancestors( $action );

		if ( ! $requirements['is_met'] ) {
			$action['requirements'] = $requirements;

			Automator()->set_unavailable_item( Integration_Item_Types::ACTION, (string) $this->get_integration(), (string) $this->get_action_code(), $action );

			return $actions;
		}

		$action                 = apply_filters( 'automator_register_action', $action );
		$action['requirements'] = $requirements;

		$this->maybe_register_loopable_tokens_hooks( $action );

		$actions[ $this->get_action_code() ] = $action;

		return $actions;
	}

	/**
	 * Registers the hooks for any loopable tokens this action declares.
	 *
	 * This base registers through the `automator_actions` filter rather than
	 * Automator()->register->action(), so the registrar's loopable-token block
	 * never runs for a modern action and a loop over the token resolves to
	 * nothing. Recipe\Trigger self-registers the same way.
	 *
	 * @param mixed[] $action The action definition.
	 *
	 * @return void
	 */
	private function maybe_register_loopable_tokens_hooks( $action ) {

		$loopable_tokens = $action['loopable_tokens'] ?? array();

		if ( empty( $loopable_tokens ) ) {
			return;
		}

		foreach ( (array) $loopable_tokens as $token_class ) {
			if ( is_string( $token_class ) && class_exists( $token_class ) ) {
				( new $token_class() )->register_hooks( $action );
			}
		}
	}

	/**
	 * Check if action uses Item_Manifest trait.
	 *
	 * @return bool True if trait is used
	 */
	private function uses_item_manifest_trait() {
		$traits = class_uses( get_class( $this ) );
		return in_array( 'Uncanny_Automator\Item_Manifest', $traits, true );
	}

	/**
	 * @return array
	 */
	public function define_tokens() {
		return array();
	}

	/**
	 * The node-test provider for this action, or null when it offers no tests in the recipe builder.
	 *
	 * An action that offers tests overrides this with its provider's class name.
	 *
	 * @since 8.3.0
	 *
	 * @return string|null
	 */
	public function node_test_provider(): ?string {
		return null;
	}

	/**
	 * add_log_error
	 *
	 * Any errors added using this method will display in the error log if the action failed.
	 * Also creates a structured Action_Error via from_legacy_message() for code-based classification.
	 *
	 * @param string $error
	 *
	 * @return void
	 */
	public function add_log_error( $error ) {
		$this->errors[] = $error;

		if ( is_string( $error ) && '' !== $error ) {
			$this->structured_errors[] = \Uncanny_Automator\App\Recipe_Runner\Value_Objects\Action_Error::from_legacy_message( $error );
		}
	}

	/**
	 * Add a structured error with an explicit error code.
	 *
	 * Preferred over add_log_error() for new integrations — provides
	 * code-based classification without message string inference.
	 *
	 * @param \Uncanny_Automator\App\Recipe_Runner\Value_Objects\Action_Error $error The structured error.
	 *
	 * @return void
	 * @since 7.3
	 */
	public function add_error( \Uncanny_Automator\App\Recipe_Runner\Value_Objects\Action_Error $error ) {
		$this->errors[]            = $error->get_message();
		$this->structured_errors[] = $error;
	}

	/**
	 * get_log_errors
	 *
	 * @return string
	 */
	public function get_log_errors() {
		return implode( '<br>', $this->errors );
	}

	/**
	 * @return bool
	 */
	public function is_complete_with_notice() {
		return $this->complete_with_notice;
	}

	/**
	 * @param $complete_with_notice
	 *
	 * @return void
	 */
	public function set_complete_with_notice( $complete_with_notice ) {
		$this->complete_with_notice = $complete_with_notice;
	}


	/**
	 * load_options
	 *
	 * Override this method to display multi-page options or have more granular control over the sentence/fields
	 *
	 * @return array
	 */
	public function load_options() {
		return array(
			'options_group' => array(
				$this->get_action_meta() => $this->options(),
			),
		);
	}

	/**
	 * options
	 *
	 * Override this method to display a default option group
	 *
	 * @return array
	 */
	public function options() {
		return array();
	}

	/**
	 * @param $user_id
	 * @param $action_data
	 * @param $recipe_id
	 * @param $args
	 *
	 * @throws \Exception
	 */
	public function do_action( $user_id, $action_data, $recipe_id, $args ) {

		// A step can run another step of this same action before it ends: give the outer step its values back.
		$is_inner_step = $this->is_running_step;
		$outer_parsed  = $this->maybe_parsed;

		$this->is_running_step = true;

		try {
			// Clear errors in case there are some left from a previous action.
			$this->errors            = array();
			$this->structured_errors = array();

			$this->user_id     = $user_id;
			$this->action_data = $action_data;
			$this->recipe_id   = $recipe_id;
			$this->args        = $args;

			do_action( 'automator_before_process_action', $this->user_id, $this->action_data, $this->recipe_id, $this->args );

			$this->maybe_parsed                = $this->maybe_parse_tokens( $this->user_id, $this->action_data, $this->recipe_id, $this->args );
			$this->action_data['maybe_parsed'] = $this->maybe_parsed;

			try {
				$result = $this->process_action( $this->user_id, $this->action_data, $this->recipe_id, $this->args, $this->maybe_parsed );
			} catch ( Action_Error_Exception $e ) {
				$result = false;
				$this->add_error( $e->to_action_error() );
			} catch ( \Error $e ) {
				$result = false;
				$this->add_log_error( $e->getMessage() );
			} catch ( \Exception $e ) {
				$result = false;
				$this->add_log_error( $e->getMessage() );
			}

			$this->complete_from_result( $this->settle_result( $result ) );

			do_action( 'automator_after_process_action', $this->user_id, $this->action_data, $this->recipe_id, $this->args, $this->maybe_parsed );
		} finally {
			$this->is_running_step = $is_inner_step;

			if ( $is_inner_step ) {
				$this->maybe_parsed = $outer_parsed;
			}
		}
	}

	/**
	 * Last look at the outcome of process_action() before the row completes. The base changes nothing.
	 *
	 * @param mixed $result What process_action() returned.
	 *
	 * @return mixed The result to complete with.
	 */
	protected function settle_result( $result ) {
		return $result;
	}

	/**
	 * Complete the action's row from a process result: false and null carry the collected errors,
	 * null without a notice is "did nothing", null with one is "completed with notice".
	 *
	 * @param mixed $result What process_action() or process_job() returned.
	 *
	 * @return void
	 */
	protected function complete_from_result( $result ) {

		$error = null;

		if ( false === $result ) {
			$this->action_data['complete_with_errors'] = true;
			$error                                     = $this->get_log_errors();
		}

		if ( null === $result && ! $this->is_complete_with_notice() ) {
			$this->action_data['complete_with_errors'] = true;
			$error                                     = $this->get_log_errors();
		}

		if ( null === $result && $this->is_complete_with_notice() ) {
			$this->action_data['complete_with_notice'] = true;
			$error                                     = $this->get_log_errors();
		}

		if ( ! empty( $this->structured_errors ) ) {
			$this->action_data['structured_errors'] = $this->structured_errors;
		}

		Automator()->complete->action( $this->user_id, $this->action_data, $this->recipe_id, $error );
	}

	/**
	 * get_parsed_meta_value
	 *
	 * @param string $meta
	 * @param mixed $default_value
	 *
	 * @return mixed
	 */
	public function get_parsed_meta_value( $meta, $default_value = '' ) {

		if ( ! isset( $this->maybe_parsed[ $meta ] ) ) {
			return $default_value;
		}

		return $this->maybe_parsed[ $meta ];
	}

	/**
	 * @param $user_id
	 * @param $action_data
	 * @param $recipe_id
	 * @param $args
	 * @param $parsed
	 *
	 * @return mixed
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		throw new \Exception( 'Please override the process_action() method to add the logic to your action.' );
	}
}
