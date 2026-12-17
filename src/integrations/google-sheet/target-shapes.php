<?php
/**
 * Registers Google Sheets' trigger target shape on every request, before any
 * integration loads: the trigger journal is read where Google Sheets may never
 * be constructed (connection sync's identity move, on cron). Composer includes
 * this file (`autoload.files` in composer.json).
 *
 * @package Uncanny_Automator
 * @since   8.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\Google_Sheet\Google_Sheet_Target_Shape::class );
