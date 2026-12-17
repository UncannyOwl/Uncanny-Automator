<?php
/**
 * Registers Slack's trigger target shapes (a channel, the workspace) on every
 * request, before any integration loads: the trigger journal is read where
 * Slack may never be constructed (connection sync's identity move, on cron).
 * Composer includes this file (`autoload.files` in composer.json).
 *
 * @package Uncanny_Automator
 * @since   8.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\Slack\Slack_Channel_Target_Shape::class );
\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\Slack\Slack_Workspace_Target_Shape::class );
