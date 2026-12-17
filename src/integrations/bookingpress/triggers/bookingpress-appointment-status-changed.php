<?php

namespace Uncanny_Automator\Integrations\Bookingpress;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Bookingpress_Appointment_Status_Changed
 *
 * Three hooks, one meaning: the status hook passes the new status; a customer
 * cancellation fires only the cancel hook (status 3); a completed pay-later
 * payment in BookingPress Pro fires only the third (status 1, decided
 * 2026-10-12, Q3). BookingPress writes the status without checking the write,
 * so the run goes ahead only when the row holds the status the hook reports.
 *
 * @package Uncanny_Automator\Integrations\Bookingpress
 * @since 8.3.0
 *
 * @property Bookingpress_Helpers $item_helpers
 */
class Bookingpress_Appointment_Status_Changed extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BOOKINGPRESS_APPOINTMENT_STATUS_CHANGED', 'BOOKINGPRESS' )
			->trigger_meta( 'BOOKINGPRESS_STATUS' )
			->trigger_type( 'anonymous' )
			->hook( 'bookingpress_after_change_appointment_status', 10, 2 )
			->hook( 'bookingpress_after_cancel_appointment', 10, 1 )
			->hook( 'bookingpress_complete_payment_finalized', 10, 4 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The status */
				esc_html_x( "An appointment's status is changed to {{a status:%1\$s}}", 'BookingPress', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( "An appointment's status is changed to {{a status}}", 'BookingPress', 'uncanny-automator' )
		);
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Status', 'BookingPress', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => $this->item_helpers->get_status_options( true ),
				'relevant_tokens' => array(),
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
		return array_merge(
			$tokens,
			Bookingpress_Tokens::appointment_tokens(),
			array(
				array(
					'tokenId'   => 'NEW_STATUS',
					'tokenName' => esc_html_x( 'New status', 'BookingPress', 'uncanny-automator' ),
					'tokenType' => 'text',
				),
			)
		);
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$status = $this->hook_status( $hook_args );

		if ( '' === $status ) {
			return false;
		}

		$appointment = $this->item_helpers->get_appointment( $hook_args[0] ?? 0 );

		if ( null === $appointment || (string) ( $appointment['bookingpress_appointment_status'] ?? '' ) !== $status ) {
			return false;
		}

		if ( ! $this->item_helpers->matches( $this->item_helpers->selected_value( $trigger, $this->get_trigger_meta() ), $status ) ) {
			return false;
		}

		// Record owner (R1, Q1): the customer row's own link, never an email
		// match, and never the staff member who made the change (R10).
		$this->set_user_id( 0 );

		$user = $this->item_helpers->get_linked_user( $this->item_helpers->get_appointment_customer( $appointment ) );

		if ( null !== $user && automator_can_bind_user( $user ) ) {
			$this->set_user_id( $user->ID );
		}

		return true;
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		$appointment = $this->item_helpers->get_appointment( $hook_args[0] ?? 0 );
		$status      = null === $appointment ? '' : $this->hook_status( $hook_args );

		return array_merge(
			$this->item_helpers->appointment_token_values( $appointment, $this->item_helpers->get_appointment_customer( $appointment ) ),
			array( 'NEW_STATUS' => $this->item_helpers->get_status_label( $status ) )
		);
	}

	/**
	 * The status a hook call reports. The queue replays each call inside its
	 * hook, so current_action() names it.
	 *
	 * @param array $hook_args
	 *
	 * @return string
	 */
	private function hook_status( $hook_args ) {

		switch ( current_action() ) {
			case 'bookingpress_after_cancel_appointment':
				return '3';
			case 'bookingpress_complete_payment_finalized':
				return '1';
			case 'bookingpress_after_change_appointment_status':
				return is_scalar( $hook_args[1] ?? null ) ? trim( (string) $hook_args[1] ) : '';
			default:
				return '';
		}
	}
}
