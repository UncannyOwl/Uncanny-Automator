<?php

namespace Uncanny_Automator\Integrations\Bookingpress;

use Uncanny_Automator\Integration;

/**
 * Class Bookingpress_Integration
 *
 * @package Uncanny_Automator\Integrations\Bookingpress
 */
class Bookingpress_Integration extends Integration {

	/**
	 * Integration setup.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Bookingpress_Helpers();

		$this->set_integration( 'BOOKINGPRESS' );
		$this->set_name( 'BookingPress' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/bookingpress-icon.svg' );

		// Identical in Pro (R19).
		$this->set_plugin_file_path( 'bookingpress-appointment-booking/bookingpress-appointment-booking.php' );
		$this->set_developer_name( 'Booking & Appointment - Repute Infosystems' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'commercial' );
	}

	/**
	 * Load the triggers.
	 *
	 * @return void
	 */
	public function load() {
		new Bookingpress_Appointment_Booked( $this->helpers );
		new Bookingpress_Appointment_Status_Changed( $this->helpers );
		new Bookingpress_Customer_Created( $this->helpers );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'BOOKINGPRESS_VERSION' );
	}
}
