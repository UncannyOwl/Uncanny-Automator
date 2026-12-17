<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A task of the watched Workspace is deleted. ClickUp sends only the task's id: no name, no List, no one who
 * deleted it, so the trigger filters by Workspace alone.
 *
 * The platform delivers `task.deleted` for the whole watched Workspace; every other field is checked here. An
 * anonymous run: a ClickUp user is a token, never a WordPress user (R10).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property ClickUp_App_Helpers $helpers
 */
class ClickUp_Task_Deleted extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'CLICKUP_TASK_DELETED', 'CLICKUP' )
			->trigger_meta( 'TEAM' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_clickup_task_deleted', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Workspace field */
				esc_html_x( 'A task is deleted from {{a workspace:%1$s}}', 'ClickUp', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A task is deleted from {{a workspace}}', 'ClickUp', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array( $this->helpers->get_workspace_trigger_config() );
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( ClickUp_Event_Tokens::define( 'task.deleted' ), $tokens );
	}

	/**
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return $this->helpers->event_is_for( $trigger, $hook_args, 'task.deleted' );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$tokens = ClickUp_Event_Tokens::hydrate( 'task.deleted', $hook_args[0] ?? null, array( $this->helpers, 'date_time_text' ) );

		return $this->with_field_tokens(
			$completed_trigger,
			array_merge(
				$tokens,
				array(
					'TEAM' => $tokens['TEAM_NAME'],
				)
			)
		);
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
