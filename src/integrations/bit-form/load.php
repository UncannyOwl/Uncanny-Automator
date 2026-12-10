<?php

use Uncanny_Automator\Integrations\Bit_Form\Bit_Form_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( '\\Uncanny_Automator\\Integrations\\Bit_Form\\Bit_Form_Integration' ) ) {
	return;
}

new Bit_Form_Integration();
