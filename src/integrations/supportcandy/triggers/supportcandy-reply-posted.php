<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Supportcandy_Reply_Posted
 *
 * Fires for agent and customer replies alike; the reply tokens say who wrote
 * it. SupportCandy fires the hook with `false` when the thread insert fails.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 *
 * @property Supportcandy_Helpers $item_helpers
 */
class Supportcandy_Reply_Posted extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SUPPORTCANDY_REPLY_POSTED', 'SUPPORTCANDY' )
			->trigger_meta( 'WPSC_REPLY' )
			->trigger_type( 'anonymous' )
			->hook( 'wpsc_post_reply', 10, 1 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			esc_html_x( 'A reply is posted to a ticket', 'SupportCandy', 'uncanny-automator' )
		);

		$this->set_readable_sentence(
			esc_html_x( 'A reply is posted to a ticket', 'SupportCandy', 'uncanny-automator' )
		);
	}

	/**
	 * @return array
	 */
	public function options() {
		return array();
	}

	/**
	 * @param array $trigger
	 * @param array $tokens
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {

		return array_merge(
			$tokens,
			$this->item_helpers->ticket_token_definitions(),
			$this->item_helpers->reply_token_definitions()
		);
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$thread = $hook_args[0] ?? null;

		return is_object( $thread ) && 0 !== $this->item_helpers->model_id( $thread );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		$thread = is_object( $hook_args[0] ?? null ) ? $hook_args[0] : null;

		return array_merge(
			$this->item_helpers->hydrate_ticket_tokens( $this->item_helpers->entity_attr( $thread, 'ticket' ) ),
			$this->item_helpers->hydrate_reply_tokens( $thread )
		);
	}
}
