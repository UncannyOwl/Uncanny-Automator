<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

/**
 * Class Supportcandy_Tokens
 *
 * The token families several triggers share:
 * - ticket: the doc's shared ticket token set;
 * - reply: a reply thread (trigger 3);
 * - note: a note thread (trigger 7, Pro).
 *
 * Each hydrate method returns its full keyset, empty when the entity is
 * missing (R23).
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 */
class Supportcandy_Tokens {

	/**
	 * @var Supportcandy_Helpers
	 */
	private $helpers;

	/**
	 * @param Supportcandy_Helpers $helpers
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * @return array
	 */
	public function ticket_definitions() {

		$h = $this->helpers;

		return array(
			$h->token_def( 'WPSC_TICKET_ID', esc_html_x( 'Ticket ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			$h->token_def( 'WPSC_TICKET_SUBJECT', esc_html_x( 'Ticket subject', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_TICKET_DESCRIPTION', esc_html_x( 'Ticket description', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_TICKET_URL', esc_html_x( 'Ticket URL', 'SupportCandy', 'uncanny-automator' ), 'url' ),
			$h->token_def( 'WPSC_TICKET_STATUS', esc_html_x( 'Ticket status', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_TICKET_STATUS_ID', esc_html_x( 'Ticket status ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			$h->token_def( 'WPSC_TICKET_PRIORITY', esc_html_x( 'Ticket priority', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_TICKET_PRIORITY_ID', esc_html_x( 'Ticket priority ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			$h->token_def( 'WPSC_TICKET_CATEGORY', esc_html_x( 'Ticket category', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_TICKET_CATEGORY_ID', esc_html_x( 'Ticket category ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			$h->token_def( 'WPSC_TICKET_TAGS', esc_html_x( 'Ticket tags', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_TICKET_AGENTS', esc_html_x( 'Assigned agents', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_TICKET_AGENT_IDS', esc_html_x( 'Assigned agent IDs', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_TICKET_CUSTOMER', esc_html_x( 'Customer name', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_TICKET_CUSTOMER_EMAIL', esc_html_x( 'Customer email', 'SupportCandy', 'uncanny-automator' ), 'email' ),
			$h->token_def( 'WPSC_TICKET_CUSTOMER_ID', esc_html_x( 'Customer ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			$h->token_def( 'WPSC_TICKET_CUSTOMER_USER_ID', esc_html_x( 'Customer WordPress user ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			$h->token_def( 'WPSC_TICKET_DATE_CREATED', esc_html_x( 'Ticket date created', 'SupportCandy', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * @param mixed $ticket Ticket object or id.
	 *
	 * @return array
	 */
	public function hydrate_ticket( $ticket ) {

		$h = $this->helpers;

		if ( ! is_object( $ticket ) ) {
			$ticket = $h->get_ticket( $ticket );
		}

		if ( 0 === $h->model_id( $ticket ) ) {
			return $h->empty_keyset( $this->ticket_definitions() );
		}

		$customer = $h->entity_attr( $ticket, 'customer' );
		$agents   = $h->entity_attr( $ticket, 'assigned_agent' );

		return array(
			'WPSC_TICKET_ID'               => $h->model_id( $ticket ),
			'WPSC_TICKET_SUBJECT'          => (string) $h->entity_attr( $ticket, 'subject' ),
			'WPSC_TICKET_DESCRIPTION'      => $this->ticket_description( $ticket ),
			'WPSC_TICKET_URL'              => $h->ticket_url( $ticket ),
			'WPSC_TICKET_STATUS'           => $h->ref_label( $h->entity_attr( $ticket, 'status' ) ),
			'WPSC_TICKET_STATUS_ID'        => $h->ref_id( $h->entity_attr( $ticket, 'status' ) ),
			'WPSC_TICKET_PRIORITY'         => $h->ref_label( $h->entity_attr( $ticket, 'priority' ) ),
			'WPSC_TICKET_PRIORITY_ID'      => $h->ref_id( $h->entity_attr( $ticket, 'priority' ) ),
			'WPSC_TICKET_CATEGORY'         => $h->ref_label( $h->entity_attr( $ticket, 'category' ) ),
			'WPSC_TICKET_CATEGORY_ID'      => $h->ref_id( $h->entity_attr( $ticket, 'category' ) ),
			'WPSC_TICKET_TAGS'             => $h->ref_labels( $h->entity_attr( $ticket, 'tags' ) ),
			'WPSC_TICKET_AGENTS'           => $h->ref_labels( $agents ),
			'WPSC_TICKET_AGENT_IDS'        => implode( ', ', $h->ref_ids( $agents ) ),
			'WPSC_TICKET_CUSTOMER'         => $h->ref_label( $customer ),
			'WPSC_TICKET_CUSTOMER_EMAIL'   => (string) $h->entity_attr( $customer, 'email' ),
			'WPSC_TICKET_CUSTOMER_ID'      => $h->ref_id( $customer ),
			'WPSC_TICKET_CUSTOMER_USER_ID' => $h->customer_user_id( $customer ),
			'WPSC_TICKET_DATE_CREATED'     => $this->date_string( $h->entity_attr( $ticket, 'date_created' ) ),
		);
	}

	/**
	 * @return array
	 */
	public function reply_definitions() {

		$h = $this->helpers;

		return array(
			$h->token_def( 'WPSC_THREAD_ID', esc_html_x( 'Reply ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			$h->token_def( 'WPSC_THREAD_BODY', esc_html_x( 'Reply body', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_THREAD_AUTHOR', esc_html_x( 'Reply author name', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_THREAD_AUTHOR_EMAIL', esc_html_x( 'Reply author email', 'SupportCandy', 'uncanny-automator' ), 'email' ),
			$h->token_def( 'WPSC_THREAD_AUTHOR_USER_ID', esc_html_x( 'Reply author WordPress user ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			$h->token_def( 'WPSC_THREAD_AUTHOR_IS_AGENT', esc_html_x( 'Reply author is an agent', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_THREAD_DATE', esc_html_x( 'Reply date', 'SupportCandy', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * The reply hook fires for agent and customer replies alike, so the author
	 * and whether they are an agent are tokens a recipe can branch on.
	 *
	 * @param mixed $thread
	 *
	 * @return array
	 */
	public function hydrate_reply( $thread ) {

		$h = $this->helpers;

		if ( 0 === $h->model_id( $thread ) ) {
			return $h->empty_keyset( $this->reply_definitions() );
		}

		$customer = $h->entity_attr( $thread, 'customer' );
		$user_id  = $h->customer_user_id( $customer );

		return array(
			'WPSC_THREAD_ID'              => $h->model_id( $thread ),
			'WPSC_THREAD_BODY'            => (string) $h->entity_attr( $thread, 'body' ),
			'WPSC_THREAD_AUTHOR'          => $h->ref_label( $customer ),
			'WPSC_THREAD_AUTHOR_EMAIL'    => (string) $h->entity_attr( $customer, 'email' ),
			'WPSC_THREAD_AUTHOR_USER_ID'  => $user_id,
			'WPSC_THREAD_AUTHOR_IS_AGENT' => $h->is_agent_user( $user_id )
				? esc_html_x( 'Yes', 'SupportCandy', 'uncanny-automator' )
				: esc_html_x( 'No', 'SupportCandy', 'uncanny-automator' ),
			'WPSC_THREAD_DATE'            => $this->date_string( $h->entity_attr( $thread, 'date_created' ) ),
		);
	}

	/**
	 * @return array
	 */
	public function note_definitions() {

		$h = $this->helpers;

		return array(
			$h->token_def( 'WPSC_NOTE_ID', esc_html_x( 'Note ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			$h->token_def( 'WPSC_NOTE_BODY', esc_html_x( 'Note body', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_NOTE_AUTHOR', esc_html_x( 'Note author name', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			$h->token_def( 'WPSC_NOTE_AUTHOR_EMAIL', esc_html_x( 'Note author email', 'SupportCandy', 'uncanny-automator' ), 'email' ),
			$h->token_def( 'WPSC_NOTE_DATE', esc_html_x( 'Note date', 'SupportCandy', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * @param mixed $thread
	 *
	 * @return array
	 */
	public function hydrate_note( $thread ) {

		$h = $this->helpers;

		if ( 0 === $h->model_id( $thread ) ) {
			return $h->empty_keyset( $this->note_definitions() );
		}

		$customer = $h->entity_attr( $thread, 'customer' );

		return array(
			'WPSC_NOTE_ID'           => $h->model_id( $thread ),
			'WPSC_NOTE_BODY'         => (string) $h->entity_attr( $thread, 'body' ),
			'WPSC_NOTE_AUTHOR'       => $h->ref_label( $customer ),
			'WPSC_NOTE_AUTHOR_EMAIL' => (string) $h->entity_attr( $customer, 'email' ),
			'WPSC_NOTE_DATE'         => $this->date_string( $h->entity_attr( $thread, 'date_created' ) ),
		);
	}

	/**
	 * Ticket description, which lives on its `report` thread.
	 *
	 * @param object $ticket
	 *
	 * @return string
	 */
	private function ticket_description( $ticket ) {

		if ( ! is_object( $ticket ) || ! method_exists( $ticket, 'get_description_thread' ) ) {
			return '';
		}

		try {
			$thread = $ticket->get_description_thread();
		} catch ( \Throwable $e ) {
			return '';
		}

		return is_object( $thread ) ? (string) $this->helpers->entity_attr( $thread, 'body' ) : '';
	}

	/**
	 * A date value, which arrives as a DateTime or a string.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	private function date_string( $value ) {

		if ( $value instanceof \DateTime ) {
			return $value->format( 'Y-m-d H:i:s' );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}
}
