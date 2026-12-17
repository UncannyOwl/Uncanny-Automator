<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A custom field's value on a task in a List of the watched Workspace changes. The values are ClickUp's, not
 * normalised: a list is joined, each entry by its name.
 *
 * The platform delivers `task.custom_field_changed` for the whole watched Workspace; every other field is checked here. An
 * anonymous run: a ClickUp user is a token, never a WordPress user (R10).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property ClickUp_App_Helpers $helpers
 */
class ClickUp_Task_Custom_Field_Changed extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'CLICKUP_TASK_CUSTOM_FIELD_CHANGED', 'CLICKUP' )
			->trigger_meta( 'CLICKUP_CUSTOM_FIELD' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_clickup_task_custom_field_changed', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Custom field field, %2$s: the List field */
				esc_html_x( '{{A custom field:%1$s}} is changed on a task in {{a list:%2$s}}', 'ClickUp', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'LIST:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( '{{A custom field}} is changed on a task in {{a list}}', 'ClickUp', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array_merge( $this->helpers->get_list_trigger_fields(), array( $this->helpers->get_custom_field_trigger_config() ) );
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( ClickUp_Event_Tokens::define( 'task.custom_field_changed' ), $tokens );
	}

	/**
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return $this->helpers->event_is_for( $trigger, $hook_args, 'task.custom_field_changed' )
			&& $this->helpers->custom_field_matches( $trigger, $event )
			&& $this->helpers->event_in_list( $trigger, $event );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$tokens = ClickUp_Event_Tokens::hydrate( 'task.custom_field_changed', $hook_args[0] ?? null, array( $this->helpers, 'date_time_text' ) );

		return $this->with_field_tokens(
			$completed_trigger,
			array_merge(
				$tokens,
				array(
					'TEAM'                 => $tokens['TEAM_NAME'],
					'LIST'                 => $this->helpers->event_list_token( $completed_trigger, $hook_args[0] ?? null ),
					'CLICKUP_CUSTOM_FIELD' => $tokens['CUSTOM_FIELD_NAME'],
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
