<?php

use Uncanny_Automator\Integrations\Ninja_Tables\Ninja_Tables_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( '\\Uncanny_Automator\\Integrations\\Ninja_Tables\\Ninja_Tables_Integration' ) ) {
	return;
}

new Ninja_Tables_Integration();
