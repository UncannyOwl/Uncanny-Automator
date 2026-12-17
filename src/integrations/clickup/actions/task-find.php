<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Action: Find {{a task}}.
 *
 * `find-task`, a read: by task ID, custom task ID, name in a List or custom field value. Nothing found is no
 * failure: the Found token reads No, so a recipe can branch on it.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Find extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	use ClickUp_Task_Action_Tokens;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_FIND' );
		$this->set_action_meta( 'FIND_VALUE' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Find {{a task}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: The value to find
				esc_html_x( 'Find {{a task:%1$s}}', 'ClickUp', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		$not_required = array( 'required' => false );

		return array(
			array(
				'option_code'           => 'FIND_BY',
				'label'                 => esc_html_x( 'Find by', 'ClickUp', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => true,
				'supports_custom_value' => false,
				'default_value'         => 'task_id',
				'options'               => array(
					array(
						'value' => 'task_id',
						'text'  => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
					),
					array(
						'value' => 'custom_task_id',
						'text'  => esc_html_x( 'Custom task ID, in a team', 'ClickUp', 'uncanny-automator' ),
					),
					array(
						'value' => 'name',
						'text'  => esc_html_x( 'Task name, in a list', 'ClickUp', 'uncanny-automator' ),
					),
					array(
						'value' => 'custom_field',
						'text'  => esc_html_x( 'Custom field value, in a team', 'ClickUp', 'uncanny-automator' ),
					),
				),
			),
			array(
				'option_code'     => $this->get_action_meta(),
				'label'           => esc_html_x( 'Value to find', 'ClickUp', 'uncanny-automator' ),
				'description'     => esc_html_x( 'The task ID, custom task ID, task name or custom field value, as Find by says.', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
			),
			array_merge( $this->get_team_option_config(), $not_required ),
			array_merge( $this->get_space_option_config(), $not_required ),
			array_merge( $this->get_folder_option_config(), $not_required ),
			array_merge( $this->helpers->get_list_option_config(), $not_required ),
			$this->helpers->get_custom_field_option_config( 'CUSTOM_FIELD', false ),
			array(
				'option_code'   => 'INCLUDE_CLOSED',
				'label'         => esc_html_x( 'Include closed tasks', 'ClickUp', 'uncanny-automator' ),
				'description'   => esc_html_x( 'When finding by name or by custom field value.', 'ClickUp', 'uncanny-automator' ),
				'input_type'    => 'checkbox',
				'is_toggle'     => true,
				'default_value' => true,
			),
		);
	}

	/**
	 * Define the action's tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array_merge(
			array(
				'FOUND'         => array(
					'name' => esc_html_x( 'Found', 'ClickUp', 'uncanny-automator' ),
					'type' => 'text',
				),
				'MATCHED_COUNT' => array(
					'name' => esc_html_x( 'Matched tasks count', 'ClickUp', 'uncanny-automator' ),
					'type' => 'int',
				),
			),
			$this->task_tokens()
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
		// Matched against what ClickUp holds: as typed.
		$value = self::required_as_typed( $parsed, $this->get_action_meta(), esc_html_x( 'Value to find', 'ClickUp', 'uncanny-automator' ) );

		return $this->write_v3( 'find-task', $this->find_body( self::optional_text( $parsed, 'FIND_BY' ), $value, $parsed ), $parsed, $action_data );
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
			array_merge(
				array(
					'FOUND'         => self::yes_no( $data['found'] ?? false ),
					'MATCHED_COUNT' => is_numeric( $data['matched_count'] ?? null ) ? (int) $data['matched_count'] : 0,
				),
				$this->task_token_values( $data )
			)
		);

		return true;
	}

	/**
	 * The fields of the one way of finding the task Find by names.
	 *
	 * @param string $by     How to find it.
	 * @param string $value  The value to find.
	 * @param array  $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When the way is unknown or a field it needs is refused.
	 */
	private function find_body( string $by, string $value, array $parsed ): array {
		$include_closed = isset( $parsed['INCLUDE_CLOSED'] ) ? self::checked( $parsed, 'INCLUDE_CLOSED' ) : true;

		if ( 'task_id' === $by ) {
			return array( 'task_id' => self::task_id( array( 'task_id' => $value ), 'task_id', esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ) ) );
		}

		if ( 'custom_task_id' === $by ) {
			return array(
				'custom_task_id' => self::within( $value, 255 ),
				'team_id'        => self::team_id( $parsed ),
			);
		}

		if ( 'name' === $by ) {
			return array(
				'name'           => self::within( $value, 2048 ),
				'list_id'        => self::clickup_id( $parsed, 'LIST', esc_html_x( 'List', 'ClickUp', 'uncanny-automator' ) ),
				'include_closed' => $include_closed,
			);
		}

		if ( 'custom_field' === $by ) {
			return array(
				'custom_field_id'    => self::clickup_id( $parsed, 'CUSTOM_FIELD', esc_html_x( 'Custom field', 'ClickUp', 'uncanny-automator' ) ),
				'custom_field_value' => self::within( $value, 2048 ),
				'team_id'            => self::team_id( $parsed ),
				'include_closed'     => $include_closed,
			);
		}

		throw Action_Error_Exception::validation_failed( esc_html_x( 'Choose how to find the task in Find by.', 'ClickUp', 'uncanny-automator' ) );
	}
}
