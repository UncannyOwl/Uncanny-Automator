<?php

use Uncanny_Automator\Integrations\Profilepress\Profilepress_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( '\\Uncanny_Automator\\Integrations\\Profilepress\\Profilepress_Integration' ) ) {
	return;
}

new Profilepress_Integration();
