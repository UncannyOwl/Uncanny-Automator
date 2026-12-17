<?php
/**
 * Google Forms Settings
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\Google_Account_Connection;
use Uncanny_Automator\Settings\Google_File_Picker;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;
use Uncanny_Automator\Settings\App_Trigger_Settings;

/**
 * Class Google_Forms_Settings
 *
 * Connecting, "Use <email>", disconnecting and the account's files come from
 * Google_Account_Connection, which Google Forms shares with Google Drive,
 * Docs and Slides. The page picks forms in the platform's picker window; each
 * pick goes to Forms' own list of the Google account's files, which only
 * Forms' fields offer. Folders are picked on Drive's page.
 *
 * On a build with the response trigger, Enable triggers comes first on the
 * connected panel: turning it on registers the forms the live recipes watch
 * (Google_Forms_Trigger_Intent), and its section lists each watched form's
 * state while it is on.
 *
 * @property Google_Forms_App_Helpers $helpers
 * @property Google_Forms_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Settings extends App_Integration_Settings {

	// Alerts and the connect button come from the older OAuth trait; the three
	// methods that talk to the platform come from the v3 one.
	use OAuth_App_Integration, OAuth_App_Integration_V3 {
		OAuth_App_Integration_V3::handle_oauth_init insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::process_oauth_authentication insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::validate_vault_signature insteadof OAuth_App_Integration;
	}
	use Google_File_Picker;
	use Google_Account_Connection {
		after_v3_oauth_connected as private google_account_after_v3_oauth_connected;
		handle_use_google_account as private google_account_handle_use_google_account;
		Google_Account_Connection::save_google_file_picker_files as private google_account_save_google_file_picker_files;
		handle_remove_google_file as private google_account_handle_remove_google_file;
	}
	use App_Trigger_Settings;

	/**
	 * The response trigger's intent; built on first use, set by tests.
	 *
	 * @var Google_Forms_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * Returns each watched form, by client_target_key, as
	 * Google_Forms_Trigger_Targets::collect_forms() does; set by tests.
	 *
	 * @var callable|null
	 */
	private $forms = null;

	/**
	 * Forms, several at a time. Folders are selected on the Google Drive settings page.
	 *
	 * @return array<string, bool>
	 */
	protected function google_file_picker_kinds() {
		return array(
			'form' => true,
		);
	}

	/**
	 * Keep a pick on Forms' list of the account's files, then send the watched
	 * forms again: the response trigger watches only the forms on that list.
	 *
	 * @since 8.3.0
	 *
	 * @param string $pick    The kind that was picked.
	 * @param array  $files   The picked files: `id`, `name`, `mime_type`, `url`.
	 * @param array  $binding The connection the picker started with.
	 *
	 * @return bool True: the page reloads to show the pick.
	 * @throws \Exception When the pick cannot be kept; asking again may keep it.
	 */
	protected function save_google_file_picker_files( $pick, array $files, array $binding = array() ) {
		$reload = $this->google_account_save_google_file_picker_files( $pick, $files, $binding );
		$this->watchable_items_changed();

		return $reload;
	}

	/**
	 * REST action `remove_google_file`: take a form off Forms' list, then send
	 * the watched forms again.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The framework's default response.
	 * @param array $data     The posted data: the file's Google id as the row id.
	 *
	 * @return array
	 */
	public function handle_remove_google_file( $response = array(), $data = array() ) {
		$response = $this->google_account_handle_remove_google_file( $response, $data );
		$this->watchable_items_changed();

		return $response;
	}

	/**
	 * The success alert of a save that turned the switch on, as Google Sheets
	 * says it (the lead, G27).
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function triggers_on_alert() {
		return esc_html_x( 'Google Forms triggers are now enabled.', 'Google Forms', 'uncanny-automator' );
	}

	/**
	 * A sign-in stored the connection: the account's other apps are re-read
	 * (Google_Account_Connection), and the watched forms are brought to the
	 * switch by the next run, never in this request.
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug        The app's platform slug.
	 * @param string $identity_id The account's identity id.
	 *
	 * @return void
	 */
	protected function after_v3_oauth_connected( $slug, $identity_id ) {
		$this->google_account_after_v3_oauth_connected( $slug, $identity_id );
		$this->trigger_intent()->on_connected();
	}

	/**
	 * "Use this account": the same as a sign-in once the account is attached.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The framework's default response.
	 * @param array $data     The posted data: the account's identity id as the row id.
	 *
	 * @return array
	 */
	public function handle_use_google_account( $response = array(), $data = array() ) {
		$response = $this->google_account_handle_use_google_account( $response, $data );

		if ( ! empty( $response['reload'] ) ) {
			$this->trigger_intent()->on_connected();
		}

		return $response;
	}

	/**
	 * A watched form's item is its form id.
	 *
	 * @since 8.3.0
	 *
	 * @param array $form The form, as collect_forms() gives it.
	 *
	 * @return string
	 */
	protected function watched_target_item( array $form ) {
		return (string) ( $form['form'] ?? '' );
	}

	/**
	 * Each form the live response triggers watch, by client_target_key.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$collect = $this->forms ?? static function () {
			return ( new Google_Forms_Trigger_Targets() )->collect_forms();
		};

		return $collect();
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Google_Forms_Watch_Status
	 */
	protected function watched_target_words() {
		return new Google_Forms_Watch_Status();
	}

	/**
	 * @since 8.3.0
	 *
	 * @param array $form The form, as collect_forms() gives it.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $form ) {
		return ( new Google_Forms_Watch_Status() )->visible( $form['name'] );
	}

	/**
	 * Why a form can't be watched, for a form whose id the platform does not
	 * take; to pick it, for a form the connected account has not picked; that
	 * the site already watches as many forms as it may, for a form the limit
	 * leaves out; otherwise what the platform's status says, or, while the
	 * platform reports none, what the last sync says.
	 *
	 * @since 8.3.0
	 *
	 * @param array                      $form   The form, as collect_forms() gives it.
	 * @param Trigger_Target_Status|null $status The platform's status for it.
	 * @param array                      $last   The last sync's outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $form, $status, array $last ) {
		$words = new Google_Forms_Watch_Status();
		if ( $form['refused'] ) {
			return $words->refused();
		}
		if ( ! empty( $form['not_picked'] ) ) {
			return $words->not_picked();
		}
		if ( $form['over_limit'] ) {
			return $words->over_limit();
		}
		if ( null !== $status ) {
			return $words->sentence( $status );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}

	/**
	 * @return Google_Forms_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Google_Forms_Trigger_Intent();
		}

		return $this->trigger_intent;
	}

	/**
	 * Display main disconnected content.
	 *
	 * @return void
	 */
	public function output_main_disconnected_content() {
		$this->output_disconnected_header(
			esc_html_x( 'Connect Uncanny Automator to Google Forms to create forms and update their questions.', 'Google Forms', 'uncanny-automator' )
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
	 * never pushes it out of sight (the lead, 2026-11-20); then the forms the
	 * account's recipes can use, with their picker in the list's header.
	 *
	 * @return void
	 */
	public function output_main_connected_content() {
		$this->output_trigger_switch();

		$this->output_google_resource_cohort(
			$this->google_file_cohort(
				array(
					'id'          => 'forms',
					'title'       => esc_html_x( 'Linked forms', 'Google Forms', 'uncanny-automator' ),
					'description' => esc_html_x( 'Recipes can use the forms you select here and those your actions create. To save into a folder, select it on the Google Drive settings page.', 'Google Forms', 'uncanny-automator' ),
					'column'      => esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ),
					'pick'        => 'form',
					'pick_label'  => esc_html_x( 'Select forms', 'Google Forms', 'uncanny-automator' ),
					'empty'       => esc_html_x( 'Select the forms your recipes use.', 'Google Forms', 'uncanny-automator' ),
					'actions'     => $this->forms_actions(),
					'triggers'    => $this->triggers_offered(),
				),
				$this->trigger_item_states()
			)
		);
	}

	/**
	 * Forms' actions that store a form, with the field they store it in.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array{label: string, meta: string}>
	 */
	private function forms_actions() {
		return array(
			'GOOGLE_FORMS_ADD_QUESTION'    => array(
				'label' => esc_html_x( 'Add a question', 'Google Forms', 'uncanny-automator' ),
				'meta'  => 'FORM',
			),
			'GOOGLE_FORMS_COPY_FORM'       => array(
				'label' => esc_html_x( 'Create from a template', 'Google Forms', 'uncanny-automator' ),
				'meta'  => 'FORM',
			),
			'GOOGLE_FORMS_DELETE_QUESTION' => array(
				'label' => esc_html_x( 'Delete a question', 'Google Forms', 'uncanny-automator' ),
				'meta'  => 'FORM',
			),
			'GOOGLE_FORMS_SET_FORM_STATUS' => array(
				'label' => esc_html_x( 'Set the status', 'Google Forms', 'uncanny-automator' ),
				'meta'  => 'FORM',
			),
			'GOOGLE_FORMS_UPDATE_FORM'     => array(
				'label' => esc_html_x( 'Update the form', 'Google Forms', 'uncanny-automator' ),
				'meta'  => 'FORM',
			),
			'GOOGLE_FORMS_UPDATE_QUESTION' => array(
				'label' => esc_html_x( 'Update a question', 'Google Forms', 'uncanny-automator' ),
				'meta'  => 'FORM',
			),
		);
	}
}
