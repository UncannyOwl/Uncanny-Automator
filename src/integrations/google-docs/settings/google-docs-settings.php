<?php
/**
 * Google Docs Settings
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\Google_File_Picker;
use Uncanny_Automator\Settings\Google_File_Trigger_Settings;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;

/**
 * Class Google_Docs_Settings
 *
 * Connecting, "Use <email>", disconnecting and the account's files come from
 * Google_Account_Connection, which Google Docs shares with Google Drive,
 * Slides and Forms. The page picks documents in the platform's picker window;
 * each pick goes to Docs' own list of the Google account's files, which only
 * Docs' fields offer. Folders are picked on Drive's page.
 *
 * @property Google_Docs_App_Helpers $helpers
 * @property Google_Docs_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Settings extends App_Integration_Settings {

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
	 * @return Google_Docs_Trigger_Intent
	 */
	protected function new_google_file_trigger_intent() {
		return new Google_Docs_Trigger_Intent();
	}

	/**
	 * Documents, several at a time. Folders are selected on the Google Drive settings page.
	 *
	 * @return array<string, bool>
	 */
	protected function google_file_picker_kinds() {
		return array(
			'document' => true,
		);
	}

	/**
	 * Display main disconnected content.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to Google Docs to create documents, edit text and export documents.', 'Google Docs', 'uncanny-automator' )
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
	 * Display main connected content: Enable triggers first, then the documents
	 * the account's recipes can use, with their picker in the list's header.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		// Enable triggers first: a long list must never push it out of sight (the lead, 2026-11-20).
		$this->output_trigger_switch();

		$this->output_google_resource_cohort(
			$this->google_file_cohort(
				array(
					'id'          => 'documents',
					'title'       => esc_html_x( 'Linked documents', 'Google Docs', 'uncanny-automator' ),
					'description' => esc_html_x( 'Recipes can use the documents you select here and those your actions create. To save into a folder, select it on the Google Drive settings page.', 'Google Docs', 'uncanny-automator' ),
					'column'      => esc_html_x( 'Document', 'Google Docs', 'uncanny-automator' ),
					'pick'        => 'document',
					'pick_label'  => esc_html_x( 'Select documents', 'Google Docs', 'uncanny-automator' ),
					'empty'       => esc_html_x( 'Select the documents your recipes use.', 'Google Docs', 'uncanny-automator' ),
					'actions'     => $this->docs_actions(),
					'triggers'    => $this->triggers_offered(),
				),
				$this->trigger_item_states()
			)
		);
	}

	/**
	 * Docs' actions that store a document, with the field they store it in.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array{label: string, meta: string}>
	 */
	private function docs_actions() {
		return array(
			'GOOGLE_DOCS_ADD_TEXT'             => array(
				'label' => esc_html_x( 'Add text', 'Google Docs', 'uncanny-automator' ),
				'meta'  => 'DOCUMENT',
			),
			'GOOGLE_DOCS_CREATE_FROM_TEMPLATE' => array(
				'label' => esc_html_x( 'Create from a template', 'Google Docs', 'uncanny-automator' ),
				'meta'  => 'TEMPLATE',
			),
			'GOOGLE_DOCS_EXPORT_DOCUMENT'      => array(
				'label' => esc_html_x( 'Export', 'Google Docs', 'uncanny-automator' ),
				'meta'  => 'DOCUMENT',
			),
			'GOOGLE_DOCS_REPLACE_TEXT'         => array(
				'label' => esc_html_x( 'Replace text', 'Google Docs', 'uncanny-automator' ),
				'meta'  => 'DOCUMENT',
			),
			'GOOGLE_DOCS_UPDATE_TITLE'         => array(
				'label' => esc_html_x( 'Update the title', 'Google Docs', 'uncanny-automator' ),
				'meta'  => 'DOCUMENT',
			),
		);
	}
}
