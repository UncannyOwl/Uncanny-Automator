<?php

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( 'Uncanny_Automator\Integrations\Google_Drive\Google_Drive_Integration' ) ) {
	return;
}

new Uncanny_Automator\Integrations\Google_Drive\Google_Drive_Integration();
