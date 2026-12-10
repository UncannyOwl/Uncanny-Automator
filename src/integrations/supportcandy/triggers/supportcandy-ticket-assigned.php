<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Supportcandy_Ticket_Assigned
 *
 * $prev and $new are the ticket's whole agent lists (arrays of WPSC_Agent),
 * so the hook also fires when an agent is removed or a second one is added.
 * Only agents in $new and not in $prev count as assigned.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 *
 * @property Supportcandy_Helpers $item_helpers
 */
class Supportcandy_Ticket_Assigned extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SUPPORTCANDY_TICKET_ASSIGNED', 'SUPPORTCANDY' )
			->trigger_meta( 'WPSC_AGENT' )
			->trigger_type( 'anonymous' )
			->hook( 'wpsc_change_assignee', 10, 4 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected agent */
				esc_html_x( 'A ticket is assigned to {{an agent:%1$s}}', 'SupportCandy', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'A ticket is assigned to {{an agent}}', 'SupportCandy', 'uncanny-automator' )
		);
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Agent', 'SupportCandy', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'agents' ),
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

		if ( null === $selected ) {
			return false;
		}

		$added = $this->item_helpers->added_agents( $change['prev'], $change['new'] );

		return $this->item_helpers->matches_any( $selected, $this->item_helpers->ref_ids( $added ) );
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

		$added = $this->item_helpers->added_agents( $change['prev'], $change['new'] );

		return array_merge(
			$this->item_helpers->hydrate_ticket_tokens( $change['ticket'] ),
			array(
				'WPSC_PREVIOUS_AGENTS'  => $this->item_helpers->ref_labels( $change['prev'] ),
				'WPSC_NEW_AGENTS'       => $this->item_helpers->ref_labels( $added ),
				'WPSC_NEW_AGENT_IDS'    => implode( ', ', $this->item_helpers->ref_ids( $added ) ),
				'WPSC_NEW_AGENT_EMAILS' => $this->item_helpers->agent_emails( $added ),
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
				$h->token_def( 'WPSC_PREVIOUS_AGENTS', esc_html_x( 'Previous agents', 'SupportCandy', 'uncanny-automator' ), 'text' ),
				$h->token_def( 'WPSC_NEW_AGENTS', esc_html_x( 'Newly assigned agents', 'SupportCandy', 'uncanny-automator' ), 'text' ),
				$h->token_def( 'WPSC_NEW_AGENT_IDS', esc_html_x( 'Newly assigned agent IDs', 'SupportCandy', 'uncanny-automator' ), 'text' ),
				$h->token_def( 'WPSC_NEW_AGENT_EMAILS', esc_html_x( 'Agent email', 'SupportCandy', 'uncanny-automator' ), 'text' ),
			)
		);
	}
}
