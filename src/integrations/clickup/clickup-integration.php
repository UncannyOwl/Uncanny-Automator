<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * ClickUp Integration
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 */
class ClickUp_Integration extends \Uncanny_Automator\App_Integrations\App_Integration {

	/**
	 * Get the integration config.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'CLICKUP',
			'name'          => 'ClickUp',
			'api_endpoint'  => 'v2/clickup',
			'settings_id'   => 'clickup',
			'platform_slug' => 'clickup',
		);
	}

	/**
	 * Integration setup.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new ClickUp_App_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/clickup-icon.svg' );
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'ClickUp' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Load integration classes.
	 *
	 * @return void
	 */
	public function load() {
		// Settings.
		new ClickUp_Settings(
			$this->dependencies,
			$this->get_settings_config()
		);

		// Actions.
		new Space_List_Task_Create( $this->dependencies );
		new Space_List_Task_Update( $this->dependencies );
		new Space_List_Task_Delete( $this->dependencies );
		new Space_List_Task_Comment_Create( $this->dependencies );
		new Space_List_Task_Tag_Add( $this->dependencies );
		new Space_List_Task_Tag_Remove( $this->dependencies );
		new Space_List_Create( $this->dependencies );

		// Actions on routes only /v3 has.
		new Task_Find( $this->dependencies );
		new Task_Get( $this->dependencies );
		new Task_Rename( $this->dependencies );
		new Task_Status_Set( $this->dependencies );
		new Task_Custom_Field_Set( $this->dependencies );
		new Task_Assignees_Update( $this->dependencies );
		new Task_Move( $this->dependencies );
		new Task_List_Add( $this->dependencies );
		new Task_List_Remove( $this->dependencies );
		new Task_Dependency_Add( $this->dependencies );
		new Task_Dependency_Remove( $this->dependencies );
		new Task_Link_Add( $this->dependencies );
		new Task_Merge( $this->dependencies );
		new Task_Template_Create( $this->dependencies );
		new Task_Checklist_Add( $this->dependencies );
		new Checklist_Item_Add( $this->dependencies );
		new Task_Attachment_Add( $this->dependencies );
		new Comment_Reply_Add( $this->dependencies );
		new Comment_Update( $this->dependencies );
		new Comment_Delete( $this->dependencies );
		new Time_Entry_Create( $this->dependencies );
		new Folder_Create( $this->dependencies );

		// Triggers, delivered by the Automator platform.
		new ClickUp_Task_Created( $this->dependencies );
		new ClickUp_Task_Renamed( $this->dependencies );
		new ClickUp_Task_Status_Changed( $this->dependencies );
		new ClickUp_Task_Closed( $this->dependencies );
		new ClickUp_Task_Assignee_Changed( $this->dependencies );
		new ClickUp_Task_Due_Date_Changed( $this->dependencies );
		new ClickUp_Task_Priority_Changed( $this->dependencies );
		new ClickUp_Task_Tag_Changed( $this->dependencies );
		new ClickUp_Task_Description_Changed( $this->dependencies );
		new ClickUp_Task_Custom_Field_Changed( $this->dependencies );
		new ClickUp_Task_Moved( $this->dependencies );
		new ClickUp_Task_Comment_Posted( $this->dependencies );
		new ClickUp_Task_Comment_Updated( $this->dependencies );
		new ClickUp_Task_Deleted( $this->dependencies );
		new ClickUp_Task_Time_Tracked( $this->dependencies );
		new ClickUp_Task_Time_Estimate_Changed( $this->dependencies );
		new ClickUp_List_Created( $this->dependencies );
		new ClickUp_Folder_Created( $this->dependencies );
		new ClickUp_Space_Created( $this->dependencies );
	}

	/**
	 * Check if app is connected: by the `/v2` sign-in's token, as before; once the gate deleted it, by the site's own
	 * `clickup` connection.
	 *
	 * @return bool
	 */
	protected function is_app_connected() {
		$route = $this->helpers->route();
		if ( ! $route->has_local_token() ) {
			return null !== $route->connection();
		}

		return true;
	}

	/**
	 * Register hooks: the take-over of the site's `/v2` sign-in, the deletion of that sign-in once its calls are
	 * proven on `/v3`, the events the platform delivers, and the watched Workspaces.
	 *
	 * @return void
	 */
	public function register_hooks() {
		// Takes the existing ClickUp sign-in over, so it never signs in again.
		( new ClickUp_Account_Adoption() )->register();

		// Deletes the local /v2 sign-in once ClickUp is proven on /v3.
		$this->helpers->local_token_retirement()->register();

		// Turns each ClickUp event the platform delivers into its trigger's hook.
		( new ClickUp_Event_Fanout() )->register();

		// Keeps the platform's list of watched ClickUp Workspaces equal to the live triggers.
		( new ClickUp_Trigger_Intent() )->register();
	}
}
