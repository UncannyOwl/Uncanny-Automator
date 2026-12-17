<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * Action: Add {{a task}} to {{a list}}.
 *
 * `add-task-to-list`: the task also shows in another List; its home List stays. ClickUp's "Tasks in Multiple
 * Lists" may need to be on for the Workspace.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_List_Add extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_LIST_ADD' );
		$this->set_action_meta( 'TO_LIST' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Add {{a task}} to {{a list}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Task, %2$s: List
				esc_html_x( 'Add {{a task:%1$s}} to {{a list:%2$s}}', 'ClickUp', 'uncanny-automator' ),
				'TASK',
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
		return array_merge( $this->task_fields(), $this->helpers->get_destination_list_option_configs() );
	}

	/**
	 * Define the action's tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'TASK_ID' => array(
				'name' => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'LIST_ID' => array(
				'name' => esc_html_x( 'List ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'ADDED'   => array(
				'name' => esc_html_x( 'Added', 'ClickUp', 'uncanny-automator' ),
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
			'task_id' => self::task_id( $parsed, 'TASK', esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' ) ),
			'list_id' => self::clickup_id( $parsed, $this->get_action_meta(), esc_html_x( 'List', 'ClickUp', 'uncanny-automator' ) ),
		);

		return $this->write_v3( 'add-task-to-list', $body, $parsed, $action_data );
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
				'TASK_ID' => self::value_text( $data['task_id'] ?? '' ),
				'LIST_ID' => self::value_text( $data['list_id'] ?? '' ),
				'ADDED'   => self::yes_no( $data['added'] ?? false ),
			)
		);

		return true;
	}
}
