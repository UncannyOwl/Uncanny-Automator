<?php
/**
 * Google Slides Settings
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\Google_File_Picker;
use Uncanny_Automator\Settings\Google_File_Trigger_Settings;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;

/**
 * Class Google_Slides_Settings
 *
 * Connecting, "Use <email>", disconnecting and the account's files come from
 * Google_Account_Connection, which Google Slides shares with Google Drive,
 * Docs and Forms. The page picks presentations (templates are presentations
 * too) in the platform's picker window; each pick goes to Slides' own list of
 * the Google account's files, which only Slides' fields offer. Folders are
 * picked on Drive's page.
 *
 * @property Google_Slides_App_Helpers $helpers
 * @property Google_Slides_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Settings extends App_Integration_Settings {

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
	 * @return Google_Slides_Trigger_Intent
	 */
	protected function new_google_file_trigger_intent() {
		return new Google_Slides_Trigger_Intent();
	}

	/**
	 * Presentations, several at a time. Folders are selected on the Google Drive settings page.
	 *
	 * @return array<string, bool>
	 */
	protected function google_file_picker_kinds() {
		return array(
			'presentation' => true,
		);
	}

	/**
	 * Display main disconnected content.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to Google Slides to create presentations from templates, edit them and export them.', 'Google Slides', 'uncanny-automator' )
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
	 * Display main connected content: Enable triggers first, then the
	 * presentations the account's recipes can use, with their picker in the
	 * list's header.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		// Enable triggers first: a long list must never push it out of sight (the lead, 2026-11-20).
		$this->output_trigger_switch();

		$this->output_google_resource_cohort(
			$this->google_file_cohort(
				array(
					'id'          => 'presentations',
					'title'       => esc_html_x( 'Linked presentations', 'Google Slides', 'uncanny-automator' ),
					'description' => esc_html_x( 'Recipes can use the presentations you select here and those your actions create. To save into a folder, select it on the Google Drive settings page.', 'Google Slides', 'uncanny-automator' ),
					'column'      => esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ),
					'pick'        => 'presentation',
					'pick_label'  => esc_html_x( 'Select presentations', 'Google Slides', 'uncanny-automator' ),
					'empty'       => esc_html_x( 'Select the presentations your recipes use.', 'Google Slides', 'uncanny-automator' ),
					'actions'     => $this->slides_actions(),
					'triggers'    => $this->triggers_offered(),
				),
				$this->trigger_item_states()
			)
		);
	}

	/**
	 * Slides' actions that store a presentation, with the field they store it in.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array{label: string, meta: string}>
	 */
	private function slides_actions() {
		return array(
			'GOOGLE_SLIDES_ADD_SLIDE'            => array(
				'label' => esc_html_x( 'Add a slide', 'Google Slides', 'uncanny-automator' ),
				'meta'  => 'PRESENTATION',
			),
			'GOOGLE_SLIDES_CREATE_FROM_TEMPLATE' => array(
				'label' => esc_html_x( 'Create from a template', 'Google Slides', 'uncanny-automator' ),
				'meta'  => 'TEMPLATE',
			),
			'GOOGLE_SLIDES_DELETE_SLIDE'         => array(
				'label' => esc_html_x( 'Delete a slide', 'Google Slides', 'uncanny-automator' ),
				'meta'  => 'PRESENTATION',
			),
			'GOOGLE_SLIDES_EXPORT_PRESENTATION'  => array(
				'label' => esc_html_x( 'Export', 'Google Slides', 'uncanny-automator' ),
				'meta'  => 'PRESENTATION',
			),
			'GOOGLE_SLIDES_INSERT_IMAGE'         => array(
				'label' => esc_html_x( 'Add an image', 'Google Slides', 'uncanny-automator' ),
				'meta'  => 'PRESENTATION',
			),
			'GOOGLE_SLIDES_RENAME_PRESENTATION'  => array(
				'label' => esc_html_x( 'Update the title', 'Google Slides', 'uncanny-automator' ),
				'meta'  => 'PRESENTATION',
			),
			'GOOGLE_SLIDES_REPLACE_TEXT'         => array(
				'label' => esc_html_x( 'Replace text', 'Google Slides', 'uncanny-automator' ),
				'meta'  => 'PRESENTATION',
			),
		);
	}
}
