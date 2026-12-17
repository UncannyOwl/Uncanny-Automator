<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Action: Set {{a custom field}} on {{a task}} to {{a specific value}}.
 *
 * `set-custom-field`: the value goes to ClickUp in the format chosen, which must be the shape the field's type
 * takes (ClickUp's Set Custom Field Value). On a Free Forever Workspace each run spends one of its custom field
 * uses.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Custom_Field_Set extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_CUSTOM_FIELD_SET' );
		$this->set_action_meta( 'CUSTOM_FIELD' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Set {{a custom field}} on {{a task}} to {{a specific value}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Custom field, %2$s: Task, %3$s: Value
				esc_html_x( 'Set {{a custom field:%1$s}} on {{a task:%2$s}} to {{a specific value:%3$s}}', 'ClickUp', 'uncanny-automator' ),
				$this->get_action_meta(),
				'TASK',
				'VALUE'
			)
		);
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array_merge(
			$this->task_fields(),
			array(
				$this->helpers->get_custom_field_option_config( $this->get_action_meta() ),
				array(
					'option_code'           => 'VALUE_FORMAT',
					'label'                 => esc_html_x( 'Value format', 'ClickUp', 'uncanny-automator' ),
					'input_type'            => 'select',
					'required'              => true,
					'supports_custom_value' => false,
					'default_value'         => 'text',
					'options'               => array(
						array(
							'value' => 'text',
							'text'  => esc_html_x( 'Text', 'ClickUp', 'uncanny-automator' ),
						),
						array(
							'value' => 'number',
							'text'  => esc_html_x( 'Number', 'ClickUp', 'uncanny-automator' ),
						),
						array(
							'value' => 'boolean',
							'text'  => esc_html_x( 'Yes or no', 'ClickUp', 'uncanny-automator' ),
						),
						array(
							'value' => 'json',
							'text'  => esc_html_x( 'JSON (null clears the field)', 'ClickUp', 'uncanny-automator' ),
						),
					),
				),
				array(
					'option_code'     => 'VALUE',
					'label'           => esc_html_x( 'Value', 'ClickUp', 'uncanny-automator' ),
					'input_type'      => 'text',
					'required'        => true,
					'supports_tokens' => true,
				),
				array(
					'option_code'     => 'VALUE_OPTIONS',
					'label'           => esc_html_x( 'Value options', 'ClickUp', 'uncanny-automator' ),
					'description'     => esc_html_x( 'Optional: a JSON object of the extra members some field types take, such as {"time": true} for a date.', 'ClickUp', 'uncanny-automator' ),
					'input_type'      => 'text',
					'required'        => false,
					'supports_tokens' => true,
				),
			)
		);
	}

	/**
	 * Define the action's tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'TASK_ID'  => array(
				'name' => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FIELD_ID' => array(
				'name' => esc_html_x( 'Custom field ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'VALUE'    => array(
				'name' => esc_html_x( 'Value', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * Process the action.
	 *
	 * @param int   $user_id     The user ID.
	 * @param array $action_data The action data.
	 * @param int   $recipe_id   The recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed action data.
	 *
	 * @return bool
	 * @throws \Exception When an input is refused or the platform refuses the call.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		$body = array(
			'task_id'  => self::task_id( $parsed, 'TASK', esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' ) ),
			'field_id' => self::clickup_id( $parsed, $this->get_action_meta(), esc_html_x( 'Custom field', 'ClickUp', 'uncanny-automator' ) ),
			'value'    => self::typed_value( self::optional_text( $parsed, 'VALUE_FORMAT' ), self::required_as_typed( $parsed, 'VALUE', esc_html_x( 'Value', 'ClickUp', 'uncanny-automator' ) ) ),
		);

		if ( 'json' === self::optional_text( $parsed, 'VALUE_FORMAT' ) ) {
			$body['value'] = self::saved_json( $body['value'], $action_data, (int) $recipe_id, (int) $user_id, (array) $args );
		}

		$options = self::optional_as_typed( $parsed, 'VALUE_OPTIONS' );
		if ( '' !== $options ) {
			$decoded = json_decode( $options, true );
			if ( ! is_array( $decoded ) || ( array() !== $decoded && array_values( $decoded ) === $decoded ) ) {
				throw Action_Error_Exception::validation_failed( esc_html_x( 'Value options must be a JSON object, such as {"time": true}.', 'ClickUp', 'uncanny-automator' ) );
			}
			// An empty object adds nothing; as JSON a list would be sent, which the route refuses.
			if ( array() !== $decoded ) {
				$body['value_options'] = $decoded;
			}
		}

		return $this->write_v3( 'set-custom-field', $body, $parsed, $action_data );
	}

	/**
	 * Fill the tokens from the route's answer, from the call or the platform's completed job.
	 *
	 * @param array $response    The answer.
	 * @param array $parsed      The parsed fields.
	 * @param array $action_data The action data.
	 *
	 * @return bool
	 */
	protected function process_job( array $response, array $parsed, array $action_data ): bool {
		$data = self::answer( $response );

		$this->hydrate_tokens(
			array(
				'TASK_ID'  => self::value_text( $data['task_id'] ?? '' ),
				'FIELD_ID' => self::value_text( $data['field_id'] ?? '' ),
				'VALUE'    => self::value_text( $data['value'] ?? '' ),
			)
		);

		return true;
	}

	/**
	 * JSON as it was saved, each text in it with its tokens filled. The action parser reads a saved JSON object as
	 * a repeater's rows and drops every member that holds no object, so a location field's `formatted_address`
	 * never reached ClickUp beside its `location`. A value that only becomes JSON once its tokens are filled (a
	 * token for the whole value) stays as the parser gave it.
	 *
	 * @param mixed $parsed      The value decoded from the parsed field.
	 * @param array $action_data The action data, with the saved fields.
	 * @param int   $recipe_id   The recipe ID.
	 * @param int   $user_id     The user ID.
	 * @param array $args        The run's arguments.
	 *
	 * @return mixed
	 */
	private static function saved_json( $parsed, array $action_data, int $recipe_id, int $user_id, array $args ) {
		$saved = $action_data['meta']['VALUE'] ?? '';
		$saved = is_string( $saved ) ? json_decode( trim( $saved ), true ) : null;

		if ( ! is_array( $saved ) ) {
			return $parsed;
		}

		if ( isset( $action_data['loop'] ) ) {
			$args['loop'] = $action_data['loop'];
		}

		array_walk_recursive(
			$saved,
			static function ( &$member ) use ( $recipe_id, $user_id, $args ) {
				if ( is_string( $member ) ) {
					$member = Automator()->parse->text( $member, $recipe_id, $user_id, $args );
				}
			}
		);

		return $saved;
	}

	/**
	 * The value in the format chosen, from the value as typed: text as it is, a number, yes or no, or decoded JSON.
	 *
	 * @param string $format The format.
	 * @param string $value  The value as typed.
	 *
	 * @return mixed
	 * @throws Action_Error_Exception When the value is not in the format.
	 */
	private static function typed_value( string $format, string $value ) {
		if ( 'number' === $format ) {
			if ( ! is_numeric( $value ) ) {
				throw Action_Error_Exception::validation_failed( esc_html_x( 'The value is not a number.', 'ClickUp', 'uncanny-automator' ) );
			}

			return 0 + $value;
		}

		if ( 'boolean' === $format ) {
			$yes = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
			if ( null === $yes ) {
				throw Action_Error_Exception::validation_failed( esc_html_x( 'The value is not yes or no (true or false).', 'ClickUp', 'uncanny-automator' ) );
			}

			return $yes;
		}

		if ( 'json' === $format ) {
			$decoded = json_decode( $value, true );
			if ( JSON_ERROR_NONE !== json_last_error() ) {
				throw Action_Error_Exception::validation_failed( esc_html_x( 'The value is not valid JSON.', 'ClickUp', 'uncanny-automator' ) );
			}

			return $decoded;
		}

		return $value;
	}
}
