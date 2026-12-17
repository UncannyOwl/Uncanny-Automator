<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A tag is added to or removed from a task in a List of the watched Workspace. The platform compares the tags
 * before and after the change; the trigger takes the first added or removed tag its Tag and Change fields take.
 *
 * The platform delivers `task.tags_changed` for the whole watched Workspace; every other field is checked here. An
 * anonymous run: a ClickUp user is a token, never a WordPress user (R10).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property ClickUp_App_Helpers $helpers
 */
class ClickUp_Task_Tag_Changed extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'CLICKUP_TASK_TAG_CHANGED', 'CLICKUP' )
			->trigger_meta( 'CLICKUP_TAG' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_clickup_task_tags_changed', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Tag field, %2$s: the Change field, %3$s: the List field */
				esc_html_x( '{{A tag:%1$s}} is {{added to/removed from:%2$s}} a task in {{a list:%3$s}}', 'ClickUp', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'CLICKUP_CHANGE:' . $this->get_trigger_meta(),
				'LIST:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( '{{A tag}} is {{added to/removed from}} a task in {{a list}}', 'ClickUp', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array_merge( $this->helpers->get_list_trigger_fields(), array( $this->helpers->get_tag_trigger_config(), $this->helpers->get_change_trigger_config() ) );
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( ClickUp_Event_Tokens::define( 'task.tags_changed' ), $tokens );
	}

	/**
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return $this->helpers->event_is_for( $trigger, $hook_args, 'task.tags_changed' )
			&& '' !== $this->helpers->tag_change( $trigger, $event )[0]
			&& $this->helpers->event_in_list( $trigger, $event );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event  = $hook_args[0] ?? null;
		$tokens = ClickUp_Event_Tokens::hydrate( 'task.tags_changed', $event, array( $this->helpers, 'date_time_text' ) );
		$change = $this->helpers->tag_change( $completed_trigger, is_array( $event ) ? $event : array() );

		return $this->with_field_tokens(
			$completed_trigger,
			array_merge(
				$tokens,
				array(
					'TEAM'           => $tokens['TEAM_NAME'],
					'LIST'           => $this->helpers->event_list_token( $completed_trigger, $event ),
					'CLICKUP_TAG'    => $change[0],
					'CLICKUP_CHANGE' => $change[1],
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
