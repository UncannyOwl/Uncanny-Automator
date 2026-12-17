<?php

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

if ( ! class_exists( 'Uncanny_Automator\Integrations\Webhooks\Webhooks_Integration' ) ) {
	return;
}

new Uncanny_Automator\Integrations\Webhooks\Webhooks_Integration();
