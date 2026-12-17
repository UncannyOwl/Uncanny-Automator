<?php
namespace Uncanny_Automator\Settings;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Google_File_Trigger_Intent;
use Uncanny_Automator\App_Integrations\Google_File_Trigger_Words;
use Uncanny_Automator\App_Integrations\Google_File_Trigger_Targets;

/**
 * Google_File_Trigger_Settings
 *
 * Enable triggers on the settings page of a Google file app with file triggers (Drive, Docs, Slides), on the shared
 * App_Trigger_Settings: the switch first on the connected panel, above the picked files and their pickers; what the
 * platform says about each file or folder a live recipe watches is its row's Trigger column. The words come from the
 * app's helpers (Google_File_Trigger_Words).
 *
 * A class that uses this calls output_trigger_switch() first in its connected main content, its helpers
 * use \Uncanny_Automator\App_Integrations\Google_File_Trigger_Helpers, and its integration has a webhooks class on
 * \Uncanny_Automator\App_Integrations\Google_File_Webhooks. It brings Google_Account_Connection with it, so the
 * class doesn't use that trait itself.
 *
 * @package Uncanny_Automator\Settings
 *
 * @since 8.3.0
 */
trait Google_File_Trigger_Settings {

	/**
	 * The app's triggers register only once its triggers are on, so its page lists them from the items hidden
	 * until then: a disconnected app shows every trigger it will offer.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	protected function lists_items_hidden_by_requirements(): bool {
		return true;
	}

	use App_Trigger_Settings;

	use Google_Account_Connection {
		after_v3_oauth_connected as private google_account_after_v3_oauth_connected;
		handle_use_google_account as private google_account_handle_use_google_account;
		save_google_file_picker_files as private google_account_save_google_file_picker_files;
		handle_remove_google_file as private google_account_handle_remove_google_file;
	}

	/**
	 * Keep a pick on the app's list, then send the watched files again: a trigger watches only listed files and folders
	 * ({@see Google_File_Trigger_Targets}).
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
	 * REST action `remove_google_file`: take a file or folder off the app's list, then send the watched files again.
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
	 * A sign-in stored the connection: the account's other apps are re-read (Google_Account_Connection), and the
	 * watched files are brought to the switch, on or off, by the next run, never in this request. A disconnect cleared
	 * the switch, and a connection the platform brought back can still hold what it watched.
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
	 * The file triggers' intent; built on first use, set by tests.
	 *
	 * @var Google_File_Trigger_Intent|null
	 */
	private $google_file_trigger_intent = null;

	/**
	 * Returns each watched file and folder, by client_target_key, as Google_File_Trigger_Targets::collect_watched()
	 * does; set by tests.
	 *
	 * @var callable|null
	 */
	private $google_file_watched = null;

	/**
	 * The app's trigger intent.
	 *
	 * @return Google_File_Trigger_Intent
	 */
	abstract protected function new_google_file_trigger_intent();

	/**
	 * @return Google_File_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->google_file_trigger_intent ) {
			$this->google_file_trigger_intent = $this->new_google_file_trigger_intent();
		}

		return $this->google_file_trigger_intent;
	}

	/**
	 * @return string
	 */
	protected function triggers_on_alert() {
		return $this->trigger_intent()->helpers()->google_trigger_words()->triggers_on();
	}

	/**
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		$helpers = $this->trigger_intent()->helpers();
		$collect = $this->google_file_watched ?? static function () use ( $helpers ) {
			return ( new Google_File_Trigger_Targets( $helpers ) )->collect_watched();
		};

		return $collect();
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Google_File_Trigger_Words
	 */
	protected function watched_target_words() {
		return $this->trigger_intent()->helpers()->google_trigger_words();
	}

	/**
	 * @param array $target The file or folder.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $target ) {
		return $target['name'];
	}

	/**
	 * That no list holds it any more; that the site already watches as many as it may; what the platform's status
	 * says; or, while the platform reports none, what the last sync says.
	 *
	 * @param array                      $target The file or folder.
	 * @param Trigger_Target_Status|null $status The platform's status.
	 * @param array                      $last   The last sync's outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $target, $status, array $last ) {
		$words = $this->trigger_intent()->helpers()->google_trigger_words();
		if ( $target['unlisted'] ) {
			return $words->file_unavailable();
		}
		if ( $target['over_limit'] ) {
			return $words->over_limit();
		}
		if ( null !== $status ) {
			return implode( ' ', $words->sentences( $status, $target['kind'] ) );
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}
}
