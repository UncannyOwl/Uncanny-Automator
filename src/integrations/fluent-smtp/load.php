<?php

use Uncanny_Automator\Integrations\Fluent_Smtp\Fluent_Smtp_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( '\\Uncanny_Automator\\Integrations\\Fluent_Smtp\\Fluent_Smtp_Integration' ) ) {
	return;
}

new Fluent_Smtp_Integration();
