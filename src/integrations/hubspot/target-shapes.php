<?php
/**
 * Registers HubSpot's trigger target shapes before anything canonicalizes a target: the new contacts target with its
 * import choice, the target of every other pushed event, each object's updated target and the form target.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	return;
}

\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\HubSpot\HubSpot_Target_Shape::class );
\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\HubSpot\HubSpot_Records_Target_Shape::class );
\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\HubSpot\HubSpot_Contact_Properties_Target_Shape::class );
\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\HubSpot\HubSpot_Company_Properties_Target_Shape::class );
\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\HubSpot\HubSpot_Deal_Properties_Target_Shape::class );
\Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry::register( \Uncanny_Automator\Integrations\HubSpot\HubSpot_Form_Target_Shape::class );
