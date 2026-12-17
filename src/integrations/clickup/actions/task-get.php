<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * Action: Get {{a task}}.
 *
 * `get-task`, a read: the task by its ID, or by its custom task ID in the picked team, with its subtasks when
 * asked. Every member of the task is a token.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Get extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	use ClickUp_Task_Action_Tokens;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_GET' );
		$this->set_action_meta( 'TASK' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Get {{a task}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Task
				esc_html_x( 'Get {{a task:%1$s}}', 'ClickUp', 'uncanny-automator' ),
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
		return array_merge(
			$this->task_fields( $this->get_action_meta() ),
			array(
				array(
					'option_code' => 'IS_CUSTOM_ID',
					'label'       => esc_html_x( 'The task is a custom task ID', 'ClickUp', 'uncanny-automator' ),
					'description' => esc_html_x( "The task is found by the team's custom task ID.", 'ClickUp', 'uncanny-automator' ),
					'input_type'  => 'checkbox',
					'is_toggle'   => true,
				),
				array(
					'option_code' => 'INCLUDE_SUBTASKS',
					'label'       => esc_html_x( 'Include subtasks', 'ClickUp', 'uncanny-automator' ),
					'input_type'  => 'checkbox',
					'is_toggle'   => true,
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
		return $this->task_tokens();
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
		$label = esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' );
		$body  = self::checked( $parsed, 'IS_CUSTOM_ID' )
			? array(
				'custom_task_id' => self::within( self::required_text( $parsed, $this->get_action_meta(), $label ), 255 ),
				'team_id'        => self::team_id( $parsed ),
			)
			: array( 'task_id' => self::task_id( $parsed, $this->get_action_meta(), $label ) );

		$body['include_subtasks'] = self::checked( $parsed, 'INCLUDE_SUBTASKS' );

		return $this->write_v3( 'get-task', $body, $parsed, $action_data );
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
		$this->hydrate_tokens( $this->task_token_values( self::answer( $response ) ) );

		return true;
	}
}
