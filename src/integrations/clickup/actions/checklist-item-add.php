<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * Action: Add an item to {{a checklist}}.
 *
 * `add-checklist-item`: an item on a checklist named by its ID (the Task checklist IDs token of "Get a task", or
 * the Checklist ID token of "Add a checklist to a task"). ClickUp's answer names no task, so the Task ID token
 * is empty.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Checklist_Item_Add extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_CHECKLIST_ITEM_ADD' );
		$this->set_action_meta( 'CHECKLIST_ID' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Add an item to {{a checklist}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Checklist
				esc_html_x( 'Add an item to {{a checklist:%1$s}}', 'ClickUp', 'uncanny-automator' ),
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
			array(
				'option_code'     => $this->get_action_meta(),
				'label'           => esc_html_x( 'Checklist ID', 'ClickUp', 'uncanny-automator' ),
				'description'     => esc_html_x( 'Use the checklist ID token of "Get a task" or "Add a checklist to a task".', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
			),
			array(
				'option_code'     => 'NAME',
				'label'           => esc_html_x( 'Item name', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
			),
			array(
				'option_code'     => 'ASSIGNEE',
				'label'           => esc_html_x( 'Assignee', 'ClickUp', 'uncanny-automator' ),
				'description'     => esc_html_x( 'Optional: a ClickUp user ID.', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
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
			'checklist_id' => self::clickup_id( $parsed, $this->get_action_meta(), esc_html_x( 'Checklist ID', 'ClickUp', 'uncanny-automator' ) ),
			'name'         => self::required_text( $parsed, 'NAME', esc_html_x( 'Item name', 'ClickUp', 'uncanny-automator' ) ),
		);

		$assignee = self::user_id( $parsed, 'ASSIGNEE', esc_html_x( 'Assignee', 'ClickUp', 'uncanny-automator' ) );
		if ( null !== $assignee ) {
			$body['assignee'] = $assignee;
		}

		return $this->write_v3( 'add-checklist-item', $body, $parsed, $action_data );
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
