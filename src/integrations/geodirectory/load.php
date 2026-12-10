<?php

use Uncanny_Automator\Integrations\Geodirectory\Geodirectory_Integration;

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( '\Uncanny_Automator\Integrations\Geodirectory\Geodirectory_Integration' ) ) {
	return;
}

new Geodirectory_Integration();
