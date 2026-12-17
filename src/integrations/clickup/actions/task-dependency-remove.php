<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Action: Remove a dependency between {{a task}} and {{another task}}.
 *
 * `remove-dependency`: the dependency in the direction Dependency says. Dangerous (R11): it takes the dependency
 * away.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Dependency_Remove extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_DEPENDENCY_REMOVE' );
		$this->set_action_meta( 'TASK' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Remove a dependency between {{a task}} and {{another task}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Task, %2$s: Other task
				esc_html_x( 'Remove a dependency between {{a task:%1$s}} and {{another task:%2$s}}', 'ClickUp', 'uncanny-automator' ),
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
				array(
					'option_code'           => 'DIRECTION',
					'label'                 => esc_html_x( 'Dependency', 'ClickUp', 'uncanny-automator' ),
					'input_type'            => 'select',
					'required'              => true,
					'supports_custom_value' => false,
					'default_value'         => 'depends_on',
					'options'               => array(
						array(
							'value' => 'depends_on',
							'text'  => esc_html_x( 'The task waits on the other task', 'ClickUp', 'uncanny-automator' ),
						),
						array(
							'value' => 'dependency_of',
							'text'  => esc_html_x( 'The other task waits on the task', 'ClickUp', 'uncanny-automator' ),
						),
					),
				),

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
			'TASK_ID'       => array(
				'name' => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'DEPENDS_ON'    => array(
				'name' => esc_html_x( 'Waits on task ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'DEPENDENCY_OF' => array(
				'name' => esc_html_x( 'Blocking task ID', 'ClickUp', 'uncanny-automator' ),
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

		$direction = self::optional_text( $parsed, 'DIRECTION' );
		if ( 'depends_on' !== $direction && 'dependency_of' !== $direction ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Choose which task waits on the other.', 'ClickUp', 'uncanny-automator' ) );
		}

		$body[ $direction ] = self::other_task_id( $parsed, $body['task_id'] );

		return $this->write_v3( 'remove-dependency', $body, $parsed, $action_data );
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
				'TASK_ID'       => self::value_text( $data['task_id'] ?? '' ),
				'DEPENDS_ON'    => self::value_text( $data['depends_on'] ?? '' ),
				'DEPENDENCY_OF' => self::value_text( $data['dependency_of'] ?? '' ),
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
