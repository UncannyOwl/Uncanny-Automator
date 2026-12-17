<?php
/**
 * Registers the Google file apps' trigger target shape (Drive, Docs, Slides) on every request, before any integration
 * loads: the trigger journal is read where none of them may be constructed (connection sync's identity move, on
 * cron). Composer includes this file (`autoload.files` in composer.json).
 *
 * @package Uncanny_Automator
 * @since   8.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\App_Integrations\Google_File_Target_Shape::class );
