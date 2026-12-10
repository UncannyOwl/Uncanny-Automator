<?php

use Uncanny_Automator\Integrations\Metform\Metform_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( '\\Uncanny_Automator\\Integrations\\Metform\\Metform_Integration' ) ) {
	return;
}

new Metform_Integration();
