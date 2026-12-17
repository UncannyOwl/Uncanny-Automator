<?php
/**
 * Registers Constant Contact's trigger target shape before anything canonicalizes a target.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\Constant_Contact\Constant_Contact_Target_Shape::class );
