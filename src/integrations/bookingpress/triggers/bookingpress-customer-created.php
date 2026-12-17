<?php

namespace Uncanny_Automator\Integrations\Bookingpress;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Bookingpress_Customer_Created
 *
 * A first-time booker on the booking form fires this at submit, before the
 * appointment exists; for online payments that is a different request from
 * "An appointment is booked". A failed insert passes 0, which reads no row.
 *
 * @package Uncanny_Automator\Integrations\Bookingpress
 * @since 8.3.0
 *
 * @property Bookingpress_Helpers $item_helpers
 */
class Bookingpress_Customer_Created extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BOOKINGPRESS_CUSTOMER_CREATED', 'BOOKINGPRESS' )
			->trigger_meta( 'BOOKINGPRESS_CUSTOMER' )
			->trigger_type( 'anonymous' )
			->hook( 'bookingpress_after_create_customer', 10, 1 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_sentence( esc_html_x( 'A customer is created', 'BookingPress', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A customer is created', 'BookingPress', 'uncanny-automator' ) );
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
		return array_merge( $tokens, Bookingpress_Tokens::customer_tokens() );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$customer = $this->item_helpers->get_customer( $hook_args[0] ?? 0 );

		if ( null === $customer ) {
			return false;
		}

		// Record owner (R1, Q1): the customer row's own link, never an email
		// match, and never the staff member who made the change (R10).
		$this->set_user_id( 0 );

		$user = $this->item_helpers->get_linked_user( $customer );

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
		return $this->item_helpers->customer_token_values( $this->item_helpers->get_customer( $hook_args[0] ?? 0 ) );
	}
}
