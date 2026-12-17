<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Action: Add a link between {{a task}} and {{another task}}.
 *
 * `link-tasks`: the two tasks are linked.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Link_Add extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_LINK_ADD' );
		$this->set_action_meta( 'TASK' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Add a link between {{a task}} and {{another task}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Task, %2$s: Other task
				esc_html_x( 'Add a link between {{a task:%1$s}} and {{another task:%2$s}}', 'ClickUp', 'uncanny-automator' ),
				$this->get_action_meta(),
				'OTHER_TASK'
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
				array_merge(
					$this->helpers->get_task_option_config( 'OTHER_TASK' ),
					array( 'label' => esc_html_x( 'Other task', 'ClickUp', 'uncanny-automator' ) )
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
			'LINKS_TO' => array(
				'name' => esc_html_x( 'Linked task ID', 'ClickUp', 'uncanny-automator' ),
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
		$body = array( 'task_id' => self::task_id( $parsed, 'TASK', esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' ) ) );

		$body['links_to'] = self::other_task_id( $parsed, $body['task_id'] );

		return $this->write_v3( 'link-tasks', $body, $parsed, $action_data );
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
				'LINKS_TO' => self::value_text( $data['links_to'] ?? '' ),
			)
		);

		return true;
	}

	/**
	 * The other task's id, refused when it is the task itself.
	 *
	 * @param array  $parsed  The parsed field values.
	 * @param string $task_id The task.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the other task is not a task id, or is the task itself.
	 */
	private static function other_task_id( array $parsed, string $task_id ): string {
		$other = self::task_id( $parsed, 'OTHER_TASK', esc_html_x( 'Other task', 'ClickUp', 'uncanny-automator' ) );

		if ( ltrim( $other, '#' ) === ltrim( $task_id, '#' ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'The other task is the task itself. Choose another task.', 'ClickUp', 'uncanny-automator' ) );
		}

		return $other;
	}
}
