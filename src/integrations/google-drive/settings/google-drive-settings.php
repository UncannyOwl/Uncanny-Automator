<?php
/**
 * Google Drive Settings
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\Google_File_Picker;
use Uncanny_Automator\Settings\Google_File_Trigger_Settings;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;

/**
 * Class Google_Drive_Settings
 *
 * Connecting, "Use <email>", disconnecting and the account's files come from
 * Google_Account_Connection, which Google Drive shares with Google Docs,
 * Slides and Forms. The page picks folders and files in the platform's picker
 * window; each pick goes to Drive's own list of the Google account's files,
 * which only Drive's fields offer, except the folders, which every Google app
 * of the account offers in its folder fields. Enable triggers, on a build with
 * the file triggers, comes from Google_File_Trigger_Settings and is drawn first.
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Settings extends App_Integration_Settings {

	// Alerts and the connect button come from the older OAuth trait; the three
	// methods that talk to the platform come from the v3 one.
	use OAuth_App_Integration, OAuth_App_Integration_V3 {
		OAuth_App_Integration_V3::handle_oauth_init insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::process_oauth_authentication insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::validate_vault_signature insteadof OAuth_App_Integration;
	}
	use Google_File_Picker;
	use Google_File_Trigger_Settings;

	/**
	 * The file triggers' intent.
	 *
	 * @return Google_Drive_Trigger_Intent
	 */
	protected function new_google_file_trigger_intent() {
		return new Google_Drive_Trigger_Intent();
	}

	/**
	 * Files and folders, several at a time.
	 *
	 * @return array<string, bool>
	 */
	protected function google_file_picker_kinds() {
		return array(
			'file'   => true,
			'folder' => true,
		);
	}

	/**
	 * Display main disconnected content.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to Google Drive to upload, create, copy, share and export files.', 'Google Drive', 'uncanny-automator' )
		);

		$this->output_available_items();

		$this->output_google_account_choices();
	}

	/**
	 * Display bottom-left disconnected content.
	 *
	 * @return void
	 */
	public function output_bottom_left_disconnected_content() {
		$this->output_google_account_buttons();
	}

	/**
	 * Display main connected content: Enable triggers first, so a long list
	 * never pushes it out of sight (the lead, 2026-11-20), then the files and the
	 * folders the account's recipes can use, each list with its own picker.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_trigger_switch();

		$this->output_panel_subtitle(
			esc_html_x( 'Files and folders', 'Google Drive', 'uncanny-automator' ),
			'uap-spacing-bottom'
		);

		$this->output_subtle_panel_paragraph(
			esc_html_x( 'Recipes can use the files and folders you select here and those your actions create. Folders also show in Google Docs, Slides and Forms.', 'Google Drive', 'uncanny-automator' ),
			'uap-spacing-bottom'
		);

		$states   = $this->trigger_item_states();
		$offered  = $this->triggers_offered();
		$actions  = $this->drive_actions();
		$of_files = static function ( $state ) {
			return 'folder' !== $state['kind'];
		};

		$this->output_google_resource_cohort(
			$this->google_file_cohort(
				array(
					'id'         => 'files',
					'title'      => esc_html_x( 'Files', 'Google Drive', 'uncanny-automator' ),
					'column'     => esc_html_x( 'File', 'Google Drive', 'uncanny-automator' ),
					'pick'       => 'file',
					'pick_label' => esc_html_x( 'Select files', 'Google Drive', 'uncanny-automator' ),
					'empty'      => esc_html_x( 'Select the files your recipes use.', 'Google Drive', 'uncanny-automator' ),
					'actions'    => $actions,
					'triggers'   => $offered,
					'claims'     => $of_files,
				),
				$states
			)
		);

		$this->output_google_resource_cohort(
			$this->google_file_cohort(
				array(
					'id'         => 'folders',
					'title'      => esc_html_x( 'Folders', 'Google Drive', 'uncanny-automator' ),
					'column'     => esc_html_x( 'Folder', 'Google Drive', 'uncanny-automator' ),
					'folders'    => true,
					'pick'       => 'folder',
					'pick_label' => esc_html_x( 'Select folders', 'Google Drive', 'uncanny-automator' ),
					'empty'      => esc_html_x( 'Select the folders your recipes use.', 'Google Drive', 'uncanny-automator' ),
					'actions'    => $actions,
					'triggers'   => $offered,
					'claims'     => static function ( $state ) {
						return 'folder' === $state['kind'];
					},
				),
				$states
			)
		);
	}

	/**
	 * Drive's actions that store a file or a folder, with the fields they store it in. A file's and a folder's lists
	 * share the map: an id is one or the other.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array{label: string, meta: string[]}>
	 */
	private function drive_actions() {
		return array(
			'GOOGLE_DRIVE_COPY_FILE'        => array(
				'label' => esc_html_x( 'Copy a file', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'FILE_ID', 'FOLDER_ID' ),
			),
			'GOOGLE_DRIVE_CREATE_FILE'      => array(
				'label' => esc_html_x( 'Create a file', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'FOLDER_ID' ),
			),
			'GOOGLE_DRIVE_CREATE_FOLDER'    => array(
				'label' => esc_html_x( 'Create a folder', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'PARENT_FOLDER' ),
			),
			'GOOGLE_DRIVE_DELETE_ITEM'      => array(
				'label' => esc_html_x( 'Delete an item', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'ITEM_ID' ),
			),
			'GOOGLE_DRIVE_EXPORT_FILE'      => array(
				'label' => esc_html_x( 'Export a file', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'FILE_ID', 'FOLDER_ID' ),
			),
			'GOOGLE_DRIVE_GET_ITEM_DETAILS' => array(
				'label' => esc_html_x( 'Get the details of an item', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'ITEM_ID' ),
			),
			'GOOGLE_DRIVE_GET_SHARE_LINK'   => array(
				'label' => esc_html_x( 'Get a shareable link', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'ITEM_ID' ),
			),
			'GOOGLE_DRIVE_MOVE_ITEM'        => array(
				'label' => esc_html_x( 'Move an item', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'ITEM_ID', 'FOLDER_ID' ),
			),
			'GOOGLE_DRIVE_REMOVE_ACCESS'    => array(
				'label' => esc_html_x( 'Remove access', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'ITEM_ID' ),
			),
			'GOOGLE_DRIVE_RESTORE_ITEM'     => array(
				'label' => esc_html_x( 'Restore an item', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'ITEM_ID' ),
			),
			'GOOGLE_DRIVE_SHARE_ITEM'       => array(
				'label' => esc_html_x( 'Share an item', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'ITEM_ID' ),
			),
			'GOOGLE_DRIVE_TRASH_ITEM'       => array(
				'label' => esc_html_x( 'Trash an item', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'ITEM_ID' ),
			),
			'GOOGLE_DRIVE_UPDATE_ACCESS'    => array(
				'label' => esc_html_x( 'Update access', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'ITEM_ID' ),
			),
			'GOOGLE_DRIVE_UPLOAD_FILE'      => array(
				'label' => esc_html_x( 'Upload a file', 'Google Drive', 'uncanny-automator' ),
				'meta'  => array( 'FOLDER_ID' ),
			),
		);
	}
}
