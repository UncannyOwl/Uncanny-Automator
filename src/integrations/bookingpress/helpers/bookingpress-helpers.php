<?php

namespace Uncanny_Automator\Integrations\Bookingpress;

use BookingPress;
use BookingPress\Vue3\Repositories\AppointmentRepository;
use BookingPress\Vue3\Repositories\CustomerRepository;
use BookingPress\Vue3\Repositories\PaymentTransactionRepository;
use Uncanny_Automator\Recipe\Abstract_Helpers;
use WP_User;

/**
 * Class Bookingpress_Helpers
 *
 * Pickers, record reads and token values shared by the BookingPress parts.
 * Records are read through BookingPress's own repositories (R13).
 *
 * @package Uncanny_Automator\Integrations\Bookingpress
 */
class Bookingpress_Helpers extends Abstract_Helpers {

	/**
	 * The "Any" dropdown value.
	 *
	 * @var string
	 */
	const ANY = '-1';

	/**
	 * Services, "Any service" first.
	 *
	 * @param mixed $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_services( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->get_service_options( true ) );
	}

	/**
	 * @param bool $include_any Prepend "Any service".
	 *
	 * @return array<int,array{text:string,value:string}>
	 */
	public function get_service_options( $include_any ) {

		$options = $include_any ? array( $this->any_option( esc_html_x( 'Any service', 'BookingPress', 'uncanny-automator' ) ) ) : array();

		$bookingpress = $GLOBALS['BookingPress'] ?? null;

		if ( ! $bookingpress instanceof BookingPress ) {
			return $options;
		}

		foreach ( (array) $bookingpress->get_bookingpress_service_data_group_with_category() as $category ) {
			foreach ( (array) ( $category['category_services'] ?? array() ) as $service ) {
				$options[] = array(
					'text'  => (string) ( $service['service_name'] ?? '' ),
					'value' => (string) absint( $service['service_id'] ?? 0 ),
				);
			}
		}

		return $options;
	}

	/**
	 * The appointment statuses BookingPress defines, Pro's included.
	 *
	 * @param bool $include_any Prepend "Any status".
	 *
	 * @return array<int,array{text:string,value:string}>
	 */
	public function get_status_options( $include_any ) {

		$options = $include_any ? array( $this->any_option( esc_html_x( 'Any status', 'BookingPress', 'uncanny-automator' ) ) ) : array();

		foreach ( $this->get_status_labels() as $value => $label ) {
			$options[] = array(
				'text'  => $label,
				'value' => (string) $value,
			);
		}

		return $options;
	}

	/**
	 * @return array<string,string> Status value => label.
	 */
	public function get_status_labels() {
		return $this->global_option_labels( 'appointment_status' );
	}

	/**
	 * @param mixed $status An appointment status value.
	 *
	 * @return string
	 */
	public function get_status_label( $status ) {
		return $this->get_status_labels()[ (string) $status ] ?? '';
	}

	/**
	 * @param mixed $status A payment status value.
	 *
	 * @return string
	 */
	public function get_payment_status_label( $status ) {
		return $this->global_option_labels( 'payment_status' )[ (string) $status ] ?? '';
	}

	/**
	 * @param mixed $appointment_id
	 *
	 * @return array<string,mixed>|null The raw appointment row.
	 */
	public function get_appointment( $appointment_id ) {

		$appointment_id = $this->parse_id( $appointment_id );

		if ( 0 === $appointment_id || ! class_exists( AppointmentRepository::class ) ) {
			return null;
		}

		return ( new AppointmentRepository() )->find( $appointment_id );
	}

	/**
	 * @param mixed $customer_id
	 *
	 * @return array<string,mixed>|null BookingPress's normalised customer row.
	 */
	public function get_customer( $customer_id ) {

		$customer_id = $this->parse_id( $customer_id );

		if ( 0 === $customer_id || ! class_exists( CustomerRepository::class ) ) {
			return null;
		}

		return ( new CustomerRepository() )->find( $customer_id );
	}

	/**
	 * The oldest customer row with this email.
	 *
	 * @param string $email
	 *
	 * @return array<string,mixed>|null BookingPress's normalised customer row.
	 */
	public function find_customer_by_email( $email ) {

		if ( ! class_exists( CustomerRepository::class ) ) {
			return null;
		}

		return ( new CustomerRepository() )->find_by_email( (string) $email );
	}

	/**
	 * @param mixed $payment_id
	 *
	 * @return array<string,mixed>|null The raw payment-log row.
	 */
	public function get_payment( $payment_id ) {

		$payment_id = $this->parse_id( $payment_id );

		if ( 0 === $payment_id || ! class_exists( PaymentTransactionRepository::class ) ) {
			return null;
		}

		return ( new PaymentTransactionRepository() )->find( $payment_id );
	}

	/**
	 * @param array<string,mixed>|null $appointment A raw appointment row.
	 *
	 * @return array<string,mixed>|null
	 */
	public function get_appointment_customer( $appointment ) {
		return is_array( $appointment ) ? $this->get_customer( $appointment['bookingpress_customer_id'] ?? 0 ) : null;
	}

	/**
	 * The WordPress user a customer row is linked to. The link is BookingPress's
	 * own, but it can come from a typed email, so a trigger binds it only when
	 * automator_can_bind_user() accepts it (R1, decided 2026-10-12, Q1).
	 *
	 * @param array<string,mixed>|null $customer A normalised customer row.
	 *
	 * @return WP_User|null
	 */
	public function get_linked_user( $customer ) {

		$user_id = is_array( $customer ) ? absint( $customer['wpUserId'] ?? 0 ) : 0;

		if ( 0 === $user_id ) {
			return null;
		}

		$user = get_user_by( 'id', $user_id );

		return $user instanceof WP_User ? $user : null;
	}

	/**
	 * The appointment token values: the booking from the appointment row, the
	 * WordPress user ID from the customer row.
	 *
	 * @param array<string,mixed>|null $appointment A raw appointment row.
	 * @param array<string,mixed>|null $customer    A normalised customer row.
	 *
	 * @return array
	 */
	public function appointment_token_values( $appointment, $customer ) {

		$status = is_array( $appointment ) ? (string) ( $appointment['bookingpress_appointment_status'] ?? '' ) : '';

		return Bookingpress_Tokens::hydrate_appointment_tokens( $appointment, $customer, $this->get_status_label( $status ) );
	}

	/**
	 * @param array<string,mixed>|null $customer A normalised customer row.
	 *
	 * @return array
	 */
	public function customer_token_values( $customer ) {
		return Bookingpress_Tokens::hydrate_customer_tokens( $customer );
	}

	/**
	 * A trigger's saved selection, with a custom value unwrapped (R15).
	 *
	 * @param array  $trigger     The trigger row.
	 * @param string $option_code The field's option code.
	 *
	 * @return string
	 */
	public function selected_value( $trigger, $option_code ) {

		$meta  = (array) ( $trigger['meta'] ?? array() );
		$value = $meta[ $option_code ] ?? '';

		if ( 'automator_custom_value' === $value ) {
			$value = $meta[ $option_code . '_custom' ] ?? '';
		}

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * "Any" is compared as a string before anything else (R15); an empty
	 * selection never matches.
	 *
	 * @param string $selected The saved selection.
	 * @param mixed  $actual   The record's value.
	 *
	 * @return bool
	 */
	public function matches( $selected, $actual ) {

		$selected = (string) $selected;

		if ( self::ANY === $selected ) {
			return true;
		}

		return '' !== $selected && is_scalar( $actual ) && trim( (string) $actual ) === $selected;
	}

	/**
	 * An ID from a hook or a field: a positive int, or a string of digits.
	 * Anything else (a WP_Error, an array, an object) is 0.
	 *
	 * @param mixed $value
	 *
	 * @return int
	 */
	public function parse_id( $value ) {

		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		if ( is_string( $value ) && '' !== $value && ctype_digit( $value ) ) {
			return (int) $value;
		}

		return 0;
	}

	/**
	 * Value => label for one of BookingPress's global option lists.
	 *
	 * @param string $key 'appointment_status' or 'payment_status'.
	 *
	 * @return array<string,string>
	 */
	private function global_option_labels( $key ) {

		global $bookingpress_global_options;

		if ( ! is_object( $bookingpress_global_options ) || ! method_exists( $bookingpress_global_options, 'bookingpress_global_options' ) ) {
			return array();
		}

		$labels = array();

		foreach ( (array) ( $bookingpress_global_options->bookingpress_global_options()[ $key ] ?? array() ) as $row ) {
			if ( isset( $row['value'], $row['text'] ) ) {
				$labels[ (string) $row['value'] ] = (string) $row['text'];
			}
		}

		return $labels;
	}

	/**
	 * @param string $label
	 *
	 * @return array{text:string,value:string}
	 */
	private function any_option( $label ) {
		return array(
			'text'  => $label,
			'value' => self::ANY,
		);
	}
}
