<?php

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( 'Uncanny_Automator\Integrations\Google_Forms\Google_Forms_Integration' ) ) {
	return;
}

new Uncanny_Automator\Integrations\Google_Forms\Google_Forms_Integration();
