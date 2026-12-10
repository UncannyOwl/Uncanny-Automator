<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Supportcandy_Ticket_Status_Changed
 *
 * $prev and $new are status ids. The fourth argument is the customer who made
 * the change, 0 when SupportCandy changes the status itself after a reply.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 *
 * @property Supportcandy_Helpers $item_helpers
 */
class Supportcandy_Ticket_Status_Changed extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SUPPORTCANDY_TICKET_STATUS_CHANGED', 'SUPPORTCANDY' )
			->trigger_meta( 'WPSC_STATUS' )
			->trigger_type( 'anonymous' )
			->hook( 'wpsc_change_ticket_status', 10, 4 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected status */
				esc_html_x( 'A ticket changes to {{a status:%1$s}}', 'SupportCandy', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'A ticket changes to {{a status}}', 'SupportCandy', 'uncanny-automator' )
		);
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Status', 'SupportCandy', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'statuses' ),
			),
		);
	}

	/**
	 * @param array $trigger
	 * @param array $tokens
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( $tokens, $this->token_definitions() );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$change = $this->item_helpers->read_change( $hook_args );

		if ( null === $change ) {
			return false;
		}

		$selected = $this->item_helpers->required_meta_value( $trigger, $this->get_trigger_meta() );

		return null !== $selected && $this->item_helpers->matches( $selected, $this->item_helpers->ref_id( $change['new'] ) );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		$change = $this->item_helpers->read_change( $hook_args );

		if ( null === $change ) {
			return $this->item_helpers->empty_keyset( $this->token_definitions() );
		}

		$prev_id  = $this->item_helpers->ref_id( $change['prev'] );
		$new_id   = $this->item_helpers->ref_id( $change['new'] );
		$changer  = $this->item_helpers->get_customer( $change['customer_id'] );
		$by_name  = $this->item_helpers->ref_label( $changer );
		$by_email = (string) $this->item_helpers->entity_attr( $changer, 'email' );

		return array_merge(
			$this->item_helpers->hydrate_ticket_tokens( $change['ticket'] ),
			array(
				'WPSC_PREVIOUS_STATUS'    => $this->item_helpers->label_for_id( 'WPSC_Status', $prev_id ),
				'WPSC_PREVIOUS_STATUS_ID' => $prev_id,
				'WPSC_NEW_STATUS'         => $this->item_helpers->label_for_id( 'WPSC_Status', $new_id ),
				'WPSC_NEW_STATUS_ID'      => $new_id,
				'WPSC_CHANGED_BY_NAME'    => $by_name,
				'WPSC_CHANGED_BY_EMAIL'   => $by_email,
				'WPSC_CHANGED_BY_ID'      => $this->item_helpers->model_id( $changer ),
			)
		);
	}

	/**
	 * @return array
	 */
	private function token_definitions() {

		$h = $this->item_helpers;

		return array_merge(
			$h->ticket_token_definitions(),
			array(
				$h->token_def( 'WPSC_PREVIOUS_STATUS', esc_html_x( 'Previous status', 'SupportCandy', 'uncanny-automator' ), 'text' ),
				$h->token_def( 'WPSC_PREVIOUS_STATUS_ID', esc_html_x( 'Previous status ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
				$h->token_def( 'WPSC_NEW_STATUS', esc_html_x( 'New status', 'SupportCandy', 'uncanny-automator' ), 'text' ),
				$h->token_def( 'WPSC_NEW_STATUS_ID', esc_html_x( 'New status ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
				$h->token_def( 'WPSC_CHANGED_BY_NAME', esc_html_x( 'Changed by name', 'SupportCandy', 'uncanny-automator' ), 'text' ),
				$h->token_def( 'WPSC_CHANGED_BY_EMAIL', esc_html_x( 'Changed by email', 'SupportCandy', 'uncanny-automator' ), 'email' ),
				$h->token_def( 'WPSC_CHANGED_BY_ID', esc_html_x( 'Changed by customer ID', 'SupportCandy', 'uncanny-automator' ), 'int' ),
			)
		);
	}
}
