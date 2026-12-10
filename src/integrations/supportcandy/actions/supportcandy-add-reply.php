<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Supportcandy_Add_Reply
 *
 * Adds a reply from the picked agent, as SupportCandy's reply box does for an
 * agent: insert the thread, update the ticket's reply columns, then fire
 * `wpsc_post_reply` with the ticket, the agent reply profile and the agent as
 * SupportCandy's current user set, so the after-reply status rule and the reply
 * email run as they do for that agent.
 *
 * The ticket is an ID field: a helpdesk holds too many tickets for a picker,
 * and the ID usually comes from a token.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 *
 * @property Supportcandy_Helpers $item_helpers
 */
class Supportcandy_Add_Reply extends Action {

	/**
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'SUPPORTCANDY' );
		$this->set_action_code( 'SUPPORTCANDY_ADD_REPLY' );
		$this->set_action_meta( 'WPSC_TICKET' );
		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The ticket */
				esc_html_x( 'Add a reply to {{a ticket:%1$s}}', 'SupportCandy', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Add a reply to {{a ticket}}', 'SupportCandy', 'uncanny-automator' )
		);
	}

	/**
	 * @return array
	 */
	public function options() {

		return array(
			array(
				'option_code' => $this->get_action_meta(),
				'label'       => esc_html_x( 'Ticket ID', 'SupportCandy', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => true,
			),
			array(
				'option_code' => 'WPSC_REPLY_BODY',
				'label'       => esc_html_x( 'Reply', 'SupportCandy', 'uncanny-automator' ),
				'input_type'  => 'textarea',
				'required'    => true,
			),
			array(
				'option_code' => 'WPSC_AGENT',
				'label'       => esc_html_x( 'Reply as', 'SupportCandy', 'uncanny-automator' ),
				'input_type'  => 'select',
				'required'    => true,
				'options'     => array(),
				'remote_data' => $this->item_helpers->remote_data_load_config( 'agents_strict' ),
				'description' => esc_html_x( 'The reply is posted as this agent.', 'SupportCandy', 'uncanny-automator' ),
			),
		);
	}

	/**
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'WPSC_REPLY_ID'        => array(
				'name' => esc_html_x( 'Reply ID', 'SupportCandy', 'uncanny-automator' ),
				'type' => 'int',
			),
			'WPSC_REPLY_TICKET_ID' => array(
				'name' => esc_html_x( 'Ticket ID', 'SupportCandy', 'uncanny-automator' ),
				'type' => 'int',
			),
		);
	}

	/**
	 * @param int   $user_id
	 * @param array $action_data
	 * @param int   $recipe_id
	 * @param array $args
	 * @param array $parsed
	 *
	 * @return bool
	 * @throws Action_Error_Exception When the reply or agent is missing, the ticket does not exist, or SupportCandy does not save the reply.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( ! class_exists( '\WPSC_Thread' ) || ! class_exists( '\WPSC_Individual_Ticket' ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'SupportCandy is not available.', 'SupportCandy', 'uncanny-automator' ) );
		}

		$ticket_id = absint( $parsed[ $this->get_action_meta() ] ?? 0 );
		$body      = trim( wp_kses_post( (string) ( $parsed['WPSC_REPLY_BODY'] ?? '' ) ) );
		$agent_id  = absint( $parsed['WPSC_AGENT'] ?? 0 );

		if ( '' === $body ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'A reply is required.', 'SupportCandy', 'uncanny-automator' ) );
		}

		$ticket = $this->item_helpers->get_ticket( $ticket_id );

		if ( ! $this->item_helpers->is_active_ticket( $ticket ) ) {
			throw Action_Error_Exception::not_found(
				sprintf(
					/* translators: %d: The ticket ID */
					esc_html_x( 'Ticket %d was not found, or is deleted.', 'SupportCandy', 'uncanny-automator' ),
					absint( $ticket_id )
				)
			);
		}

		$agent       = $this->item_helpers->get_active_agent( $agent_id );
		$customer_id = $this->item_helpers->agent_customer_id( $agent );

		if ( null === $agent || 0 === $customer_id ) {
			throw Action_Error_Exception::not_found(
				sprintf(
					/* translators: %d: The agent ID */
					esc_html_x( 'Agent %d is not an active SupportCandy agent.', 'SupportCandy', 'uncanny-automator' ),
					absint( $agent_id )
				)
			);
		}

		$thread = \WPSC_Thread::insert(
			array(
				'ticket'   => $ticket_id,
				'customer' => $customer_id,
				'type'     => 'reply',
				'body'     => $body,
				'source'   => 'browser',
			)
		);

		if ( 0 === $this->item_helpers->model_id( $thread ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'SupportCandy did not save the reply.', 'SupportCandy', 'uncanny-automator' ) );
		}

		$ticket->last_reply_on     = new \DateTime();
		$ticket->last_reply_by     = $customer_id;
		$ticket->last_reply_source = 'browser';
		$ticket->date_updated      = new \DateTime();
		$ticket->save();

		// The reply email leaves out SupportCandy's current user, who is the
		// agent in SupportCandy's own reply box, not whoever ran the recipe.
		$this->item_helpers->with_current_ticket(
			$ticket,
			function () use ( $thread ) {
				do_action( 'wpsc_post_reply', $thread );
			},
			'agent',
			$this->item_helpers->agent_emails( array( $agent ) )
		);

		$this->hydrate_tokens(
			array(
				'WPSC_REPLY_ID'        => $this->item_helpers->model_id( $thread ),
				'WPSC_REPLY_TICKET_ID' => $ticket_id,
			)
		);

		return true;
	}
}
