<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * Action: Create a task from {{a template}}.
 *
 * `create-task-from-template`: a task named as given in the picked List, from one of the team's task templates.
 * The tokens are the new task, read after the create; when that read fails the task still exists, and the
 * platform's warning completes the step with a notice.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Template_Create extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	use ClickUp_Task_Action_Tokens;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_TEMPLATE_CREATE' );
		$this->set_action_meta( 'TEMPLATE' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Create a task from {{a template}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Template
				esc_html_x( 'Create a task from {{a template:%1$s}}', 'ClickUp', 'uncanny-automator' ),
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
		return array(
			$this->get_team_option_config(),
			$this->get_space_option_config(),
			$this->get_folder_option_config(),
			$this->helpers->get_list_option_config(),
			$this->helpers->get_template_option_config( $this->get_action_meta() ),
			array(
				'option_code'     => 'NAME',
				'label'           => esc_html_x( 'Task name', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
			),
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
			'list_id'     => self::clickup_id( $parsed, 'LIST', esc_html_x( 'List', 'ClickUp', 'uncanny-automator' ) ),
			'template_id' => self::clickup_id( $parsed, $this->get_action_meta(), esc_html_x( 'Template', 'ClickUp', 'uncanny-automator' ) ),
			'name'        => self::required_text( $parsed, 'NAME', esc_html_x( 'Task name', 'ClickUp', 'uncanny-automator' ) ),
		);

		return $this->write_v3( 'create-task-from-template', $body, $parsed, $action_data );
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
