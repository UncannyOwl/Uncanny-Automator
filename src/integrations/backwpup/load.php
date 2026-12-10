<?php

use Uncanny_Automator\Integrations\Backwpup\Backwpup_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( '\\Uncanny_Automator\\Integrations\\Backwpup\\Backwpup_Integration' ) ) {
	return;
}

new Backwpup_Integration();
