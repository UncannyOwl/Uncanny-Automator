<?php

use Uncanny_Automator\Integrations\Bookingpress\Bookingpress_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( '\\Uncanny_Automator\\Integrations\\Bookingpress\\Bookingpress_Integration' ) ) {
	return;
}

new Bookingpress_Integration();
