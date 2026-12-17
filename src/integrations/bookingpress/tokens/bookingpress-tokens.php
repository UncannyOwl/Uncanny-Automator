<?php

namespace Uncanny_Automator\Integrations\Bookingpress;

/**
 * Class Bookingpress_Tokens
 *
 * Define/hydrate pairs for the token groups the BookingPress triggers share (R23).
 *
 * @package Uncanny_Automator\Integrations\Bookingpress
 */
class Bookingpress_Tokens {

	/**
	 * The appointment set every appointment trigger carries.
	 *
	 * @return array[]
	 */
	public static function appointment_tokens() {
		return array(
			self::token( 'APPOINTMENT_ID', esc_html_x( 'Appointment ID', 'BookingPress', 'uncanny-automator' ), 'int' ),
			self::token( 'BOOKING_ID', esc_html_x( 'Booking ID', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'SERVICE_ID', esc_html_x( 'Service ID', 'BookingPress', 'uncanny-automator' ), 'int' ),
			self::token( 'SERVICE_NAME', esc_html_x( 'Service name', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'STAFF_MEMBER_ID', esc_html_x( 'Staff member ID', 'BookingPress', 'uncanny-automator' ), 'int' ),
			self::token( 'APPOINTMENT_DATE', esc_html_x( 'Appointment date', 'BookingPress', 'uncanny-automator' ), 'date' ),
			self::token( 'APPOINTMENT_TIME', esc_html_x( 'Appointment time', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'APPOINTMENT_END_TIME', esc_html_x( 'Appointment end time', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'APPOINTMENT_TIMEZONE', esc_html_x( 'Appointment timezone', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'APPOINTMENT_STATUS', esc_html_x( 'Appointment status', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'SERVICE_PRICE', esc_html_x( 'Service price', 'BookingPress', 'uncanny-automator' ), 'float' ),
			self::token( 'PAID_AMOUNT', esc_html_x( 'Paid amount', 'BookingPress', 'uncanny-automator' ), 'float' ),
			self::token( 'DUE_AMOUNT', esc_html_x( 'Due amount', 'BookingPress', 'uncanny-automator' ), 'float' ),
			self::token( 'CURRENCY', esc_html_x( 'Currency', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'CUSTOMER_FIRST_NAME', esc_html_x( 'Customer first name', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'CUSTOMER_LAST_NAME', esc_html_x( 'Customer last name', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'CUSTOMER_EMAIL', esc_html_x( 'Customer email', 'BookingPress', 'uncanny-automator' ), 'email' ),
			self::token( 'CUSTOMER_PHONE', esc_html_x( 'Customer phone', 'BookingPress', 'uncanny-automator' ), 'tel' ),
			self::token( 'CUSTOMER_ID', esc_html_x( 'Customer ID', 'BookingPress', 'uncanny-automator' ), 'int' ),
			self::token( 'CUSTOMER_WP_USER_ID', esc_html_x( 'Customer WordPress user ID', 'BookingPress', 'uncanny-automator' ), 'int' ),
		);
	}

	/**
	 * The full keyset every time: '' or 0 when the record is missing.
	 *
	 * @param array<string,mixed>|null $appointment  A raw appointment row.
	 * @param array<string,mixed>|null $customer     A normalised customer row.
	 * @param string                   $status_label The appointment status label.
	 *
	 * @return array
	 */
	public static function hydrate_appointment_tokens( $appointment, $customer, $status_label ) {

		$row      = is_array( $appointment ) ? $appointment : array();
		$customer = is_array( $customer ) ? $customer : array();

		return array(
			'APPOINTMENT_ID'       => absint( $row['bookingpress_appointment_booking_id'] ?? 0 ),
			'BOOKING_ID'           => self::text( $row, 'bookingpress_booking_id' ),
			'SERVICE_ID'           => absint( $row['bookingpress_service_id'] ?? 0 ),
			'SERVICE_NAME'         => self::text( $row, 'bookingpress_service_name' ),
			'STAFF_MEMBER_ID'      => absint( $row['bookingpress_staff_member_id'] ?? 0 ),
			'APPOINTMENT_DATE'     => self::text( $row, 'bookingpress_appointment_date' ),
			'APPOINTMENT_TIME'     => self::text( $row, 'bookingpress_appointment_time' ),
			'APPOINTMENT_END_TIME' => self::text( $row, 'bookingpress_appointment_end_time' ),
			'APPOINTMENT_TIMEZONE' => self::text( $row, 'bookingpress_appointment_timezone' ),
			'APPOINTMENT_STATUS'   => empty( $row ) ? '' : (string) $status_label,
			'SERVICE_PRICE'        => self::amount( $row, 'bookingpress_service_price' ),
			'PAID_AMOUNT'          => self::amount( $row, 'bookingpress_paid_amount' ),
			'DUE_AMOUNT'           => self::amount( $row, 'bookingpress_due_amount' ),
			'CURRENCY'             => self::text( $row, 'bookingpress_service_currency' ),
			'CUSTOMER_FIRST_NAME'  => self::text( $row, 'bookingpress_customer_firstname' ),
			'CUSTOMER_LAST_NAME'   => self::text( $row, 'bookingpress_customer_lastname' ),
			'CUSTOMER_EMAIL'       => self::text( $row, 'bookingpress_customer_email' ),
			'CUSTOMER_PHONE'       => self::text( $row, 'bookingpress_customer_phone' ),
			'CUSTOMER_ID'          => absint( $row['bookingpress_customer_id'] ?? 0 ),
			'CUSTOMER_WP_USER_ID'  => absint( $customer['wpUserId'] ?? 0 ),
		);
	}

	/**
	 * The customer set.
	 *
	 * @return array[]
	 */
	public static function customer_tokens() {
		return array(
			self::token( 'CUSTOMER_ID', esc_html_x( 'Customer ID', 'BookingPress', 'uncanny-automator' ), 'int' ),
			self::token( 'CUSTOMER_FIRST_NAME', esc_html_x( 'Customer first name', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'CUSTOMER_LAST_NAME', esc_html_x( 'Customer last name', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'CUSTOMER_EMAIL', esc_html_x( 'Customer email', 'BookingPress', 'uncanny-automator' ), 'email' ),
			self::token( 'CUSTOMER_PHONE', esc_html_x( 'Customer phone', 'BookingPress', 'uncanny-automator' ), 'tel' ),
			self::token( 'CUSTOMER_COUNTRY', esc_html_x( 'Customer country', 'BookingPress', 'uncanny-automator' ), 'text' ),
			self::token( 'CUSTOMER_WP_USER_ID', esc_html_x( 'Customer WordPress user ID', 'BookingPress', 'uncanny-automator' ), 'int' ),
		);
	}

	/**
	 * The country is the one BookingPress stores with the phone number; the
	 * booking form writes none.
	 *
	 * @param array<string,mixed>|null $customer A normalised customer row.
	 *
	 * @return array
	 */
	public static function hydrate_customer_tokens( $customer ) {

		$customer = is_array( $customer ) ? $customer : array();

		return array(
			'CUSTOMER_ID'         => absint( $customer['customerId'] ?? 0 ),
			'CUSTOMER_FIRST_NAME' => self::text( $customer, 'userFirstname' ),
			'CUSTOMER_LAST_NAME'  => self::text( $customer, 'userLastname' ),
			'CUSTOMER_EMAIL'      => self::text( $customer, 'userEmail' ),
			'CUSTOMER_PHONE'      => self::text( $customer, 'userPhone' ),
			'CUSTOMER_COUNTRY'    => self::text( $customer, 'userCountryPhone' ),
			'CUSTOMER_WP_USER_ID' => absint( $customer['wpUserId'] ?? 0 ),
		);
	}

	/**
	 * @param string $id
	 * @param string $name
	 * @param string $type
	 *
	 * @return array{tokenId:string,tokenName:string,tokenType:string}
	 */
	private static function token( $id, $name, $type ) {
		return array(
			'tokenId'   => $id,
			'tokenName' => $name,
			'tokenType' => $type,
		);
	}

	/**
	 * @param array  $row
	 * @param string $key
	 *
	 * @return string
	 */
	private static function text( array $row, $key ) {
		return is_scalar( $row[ $key ] ?? null ) ? (string) $row[ $key ] : '';
	}

	/**
	 * @param array  $row
	 * @param string $key
	 *
	 * @return float|string A number, or '' when the row has none.
	 */
	private static function amount( array $row, $key ) {
		return is_numeric( $row[ $key ] ?? null ) ? (float) $row[ $key ] : '';
	}
}
