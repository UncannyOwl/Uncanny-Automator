<?php

namespace Uncanny_Automator\Integrations\Bookingpress;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Bookingpress_Appointment_Booked
 *
 * The admin screen and the legacy form fire the first hook, the booking form
 * the second; one appointment fires one of them. Both pass the appointment ID
 * first.
 *
 * @package Uncanny_Automator\Integrations\Bookingpress
 * @since 8.3.0
 *
 * @property Bookingpress_Helpers $item_helpers
 */
class Bookingpress_Appointment_Booked extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BOOKINGPRESS_APPOINTMENT_BOOKED', 'BOOKINGPRESS' )
			->trigger_meta( 'BOOKINGPRESS_SERVICE' )
			->trigger_type( 'anonymous' )
			->hook( 'bookingpress_after_insert_appointment', 10, 1 )
			->hook( 'bookingpress_form_v3_after_booking', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The service */
				esc_html_x( 'An appointment for {{a service:%1$s}} is booked', 'BookingPress', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'An appointment for {{a service}} is booked', 'BookingPress', 'uncanny-automator' )
		);
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Service', 'BookingPress', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'services' ),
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
		return array_merge( $tokens, Bookingpress_Tokens::appointment_tokens() );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$appointment = $this->item_helpers->get_appointment( $hook_args[0] ?? 0 );

		if ( null === $appointment ) {
			return false;
		}

		$selected = $this->item_helpers->selected_value( $trigger, $this->get_trigger_meta() );

		if ( ! $this->item_helpers->matches( $selected, $appointment['bookingpress_service_id'] ?? '' ) ) {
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

		return $this->item_helpers->appointment_token_values( $appointment, $this->item_helpers->get_appointment_customer( $appointment ) );
	}
}
