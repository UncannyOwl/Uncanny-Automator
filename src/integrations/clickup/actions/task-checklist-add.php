<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * Action: Add a checklist to {{a task}}.
 *
 * `create-checklist`: a new checklist on the task, named as given.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Checklist_Add extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_CHECKLIST_ADD' );
		$this->set_action_meta( 'TASK' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Add a checklist to {{a task}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Task
				esc_html_x( 'Add a checklist to {{a task:%1$s}}', 'ClickUp', 'uncanny-automator' ),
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
			$this->task_fields(),
			array(
				array(
					'option_code'     => 'NAME',
					'label'           => esc_html_x( 'Checklist name', 'ClickUp', 'uncanny-automator' ),
					'input_type'      => 'text',
					'required'        => true,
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
			'CHECKLIST_ID'    => array(
				'name' => esc_html_x( 'Checklist ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'TASK_ID'         => array(
				'name' => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'CHECKLIST_NAME'  => array(
				'name' => esc_html_x( 'Checklist name', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'CHECKLIST_ITEMS' => array(
				'name' => esc_html_x( 'Checklist items', 'ClickUp', 'uncanny-automator' ),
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
			'name'    => self::required_text( $parsed, 'NAME', esc_html_x( 'Checklist name', 'ClickUp', 'uncanny-automator' ) ),
		);

		return $this->write_v3( 'create-checklist', $body, $parsed, $action_data );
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
				'CHECKLIST_ID'    => self::value_text( $data['checklist_id'] ?? '' ),
				'TASK_ID'         => self::value_text( $data['task_id'] ?? '' ),
				'CHECKLIST_NAME'  => self::value_text( $data['name'] ?? '' ),
				'CHECKLIST_ITEMS' => self::value_text( array_column( is_array( $data['items'] ?? null ) ? $data['items'] : array(), 'name' ) ),
			)
		);

		return true;
	}
}
