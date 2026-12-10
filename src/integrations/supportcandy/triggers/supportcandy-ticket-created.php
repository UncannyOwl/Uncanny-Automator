<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Supportcandy_Ticket_Created
 *
 * Anonymous: the ticket's customer is linked to a WordPress account by the
 * email typed into the form, so it is a token, not the run's user (R1).
 * SupportCandy also fires the hook for a duplicated ticket, a ticket created
 * from a thread and a ticket the AI chatbot raises.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 *
 * @property Supportcandy_Helpers $item_helpers
 */
class Supportcandy_Ticket_Created extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SUPPORTCANDY_TICKET_CREATED', 'SUPPORTCANDY' )
			->trigger_meta( 'WPSC_TICKET_CREATED' )
			->trigger_type( 'anonymous' )
			->hook( 'wpsc_create_new_ticket', 10, 1 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			esc_html_x( 'A ticket is created', 'SupportCandy', 'uncanny-automator' )
		);

		$this->set_readable_sentence(
			esc_html_x( 'A ticket is created', 'SupportCandy', 'uncanny-automator' )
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
		return array_merge( $tokens, $this->item_helpers->ticket_token_definitions() );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$ticket = $hook_args[0] ?? null;

		return is_object( $ticket ) && 0 !== $this->item_helpers->model_id( $ticket );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		$ticket = $hook_args[0] ?? null;

		return $this->item_helpers->hydrate_ticket_tokens( is_object( $ticket ) ? $ticket : null );
	}
}
