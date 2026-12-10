<?php

use Uncanny_Automator\Integrations\Supportcandy\Supportcandy_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( '\\Uncanny_Automator\\Integrations\\Supportcandy\\Supportcandy_Integration' ) ) {
	return;
}

new Supportcandy_Integration();
