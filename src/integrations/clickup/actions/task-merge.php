<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Action: Merge tasks into {{a task}}.
 *
 * `merge-tasks`: the tasks picked are merged into the task kept. Dangerous (R11): ClickUp merges the other tasks
 * away. The tokens are the task kept, read after the merge; when that read fails the merge still landed, and the
 * platform's warning completes the step with a notice.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Merge extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	use ClickUp_Task_Action_Tokens;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_MERGE' );
		$this->set_action_meta( 'TASK' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Merge tasks into {{a task}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Task
				esc_html_x( 'Merge tasks into {{a task:%1$s}}', 'ClickUp', 'uncanny-automator' ),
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
				array_merge(
					$this->helpers->get_task_option_config( 'SOURCE_TASKS' ),
					array(
						'label'                    => esc_html_x( 'Tasks to merge', 'ClickUp', 'uncanny-automator' ),
						'supports_multiple_values' => true,
						'custom_value_description' => esc_html_x( 'Task IDs, separated by commas', 'ClickUp', 'uncanny-automator' ),
					)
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
		$task_id = self::task_id( $parsed, $this->get_action_meta(), esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' ) );
		$sources = self::task_ids( $parsed, 'SOURCE_TASKS', esc_html_x( 'Tasks to merge', 'ClickUp', 'uncanny-automator' ) );

		if ( array() === $sources || count( $sources ) > 100 ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Choose between 1 and 100 tasks to merge.', 'ClickUp', 'uncanny-automator' ) );
		}

		foreach ( $sources as $source ) {
			if ( ltrim( $source, '#' ) === ltrim( $task_id, '#' ) ) {
				throw Action_Error_Exception::validation_failed( esc_html_x( 'A task cannot be merged into itself.', 'ClickUp', 'uncanny-automator' ) );
			}
		}

		$body = array(
			'task_id'         => $task_id,
			'source_task_ids' => $sources,
		);

		return $this->write_v3( 'merge-tasks', $body, $parsed, $action_data );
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
