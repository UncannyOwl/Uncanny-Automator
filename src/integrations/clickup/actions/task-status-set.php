<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * Action: Set {{a task's}} status to {{a status}}.
 *
 * `set-task-status`: ClickUp is sent the status only, a status of the task's List by name (`list-statuses`).
 * The tokens are the task as ClickUp answers the update.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Status_Set extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	use ClickUp_Task_Action_Tokens;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_STATUS_SET' );
		$this->set_action_meta( 'TASK' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( "Set {{a task's}} status to {{a status}}", 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Task, %2$s: Status
				esc_html_x( "Set {{a task's:%1\$s}} status to {{a status:%2\$s}}", 'ClickUp', 'uncanny-automator' ),
				$this->get_action_meta(),
				'STATUS'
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
			array( $this->helpers->get_list_status_option_config( 'STATUS' ) )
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
		$body = array(
			'task_id' => self::task_id( $parsed, $this->get_action_meta(), esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' ) ),
			'status'  => self::within( self::required_text( $parsed, 'STATUS', esc_html_x( 'Status', 'ClickUp', 'uncanny-automator' ) ), 255 ),
		);

		return $this->write_v3( 'set-task-status', $body, $parsed, $action_data );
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
