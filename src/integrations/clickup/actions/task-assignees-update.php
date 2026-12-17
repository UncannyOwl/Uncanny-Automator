<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Action: Update the assignees of {{a task}}.
 *
 * `change-task-assignees`: ClickUp is sent the users to add and to remove only, as integers. The tokens are the
 * task as ClickUp answers the update.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Assignees_Update extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	use ClickUp_Task_Action_Tokens;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_ASSIGNEES_UPDATE' );
		$this->set_action_meta( 'TASK' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Update the assignees of {{a task}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Task
				esc_html_x( 'Update the assignees of {{a task:%1$s}}', 'ClickUp', 'uncanny-automator' ),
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
				$this->assignees_config( 'ADD', esc_html_x( 'Assignees to add', 'ClickUp', 'uncanny-automator' ) ),
				$this->assignees_config( 'REMOVE', esc_html_x( 'Assignees to remove', 'ClickUp', 'uncanny-automator' ) ),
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
		$body   = array( 'task_id' => self::task_id( $parsed, $this->get_action_meta(), esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' ) ) );
		$add    = self::user_ids( $parsed, 'ADD', esc_html_x( 'Assignees to add', 'ClickUp', 'uncanny-automator' ) );
		$remove = self::user_ids( $parsed, 'REMOVE', esc_html_x( 'Assignees to remove', 'ClickUp', 'uncanny-automator' ) );

		if ( array() === $add && array() === $remove ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Choose at least one assignee to add or to remove.', 'ClickUp', 'uncanny-automator' ) );
		}

		if ( count( $add ) > 100 || count( $remove ) > 100 ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'ClickUp takes at most 100 assignees to add and 100 to remove at once.', 'ClickUp', 'uncanny-automator' ) );
		}

		if ( array() !== $add ) {
			$body['add'] = $add;
		}

		if ( array() !== $remove ) {
			$body['remove'] = $remove;
		}

		return $this->write_v3( 'change-task-assignees', $body, $parsed, $action_data );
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

	/**
	 * A picker of the List's members that takes several, or ClickUp user IDs separated by commas.
	 *
	 * @param string $option_code The option code.
	 * @param string $label       The label.
	 *
	 * @return array
	 */
	private function assignees_config( $option_code, $label ) {
		return array_merge(
			$this->helpers->get_assignee_option_config( $option_code ),
			array(
				'label'                    => $label,
				'placeholder'              => '',
				'supports_multiple_values' => true,
			)
		);
	}
}
