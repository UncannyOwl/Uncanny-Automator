<?php
/**
 * Registers Brevo's trigger target shapes (the list events', and the other events') before anything canonicalizes a target.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\Brevo\Brevo_Target_Shape::class );
\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\Brevo\Brevo_Events_Target_Shape::class );
