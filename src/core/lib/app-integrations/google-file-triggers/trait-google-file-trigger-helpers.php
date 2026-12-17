<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Account_Apps;
use Uncanny_Automator\App\Infrastructure\Connections\Google_File;

use function Uncanny_Automator\App\Infrastructure\automator_google_picked_files;

/**
 * Trait Google_File_Trigger_Helpers
 *
 * What the helpers of the Google file apps with file triggers (Drive, Docs, Slides) share: whether the triggers run,
 * their File and Folder fields, which file or folder a saved trigger watches, which event belongs to it, and the key
 * a run is charged under. Each app names its own switch, trigger codes and words; the rest is the same
 * for the three, since the platform gives them one target shape and one event body.
 *
 * A trigger watches what its field holds: a picked file, or a folder, meaning every file in it and in its subfolders.
 * Its event belongs to it when the event was found for that target: an event found in a watched folder names the
 * folder (`folder_id`), and an event about a picked file names none, so a file picked on its own and also inside a
 * watched folder runs each recipe once, for its own target.
 *
 * For an App_Helpers subclass that also uses Google_App_Helpers.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
trait Google_File_Trigger_Helpers {

	/**
	 * The option Enable triggers is stored in, as the app's webhooks class names it.
	 *
	 * @return string
	 */
	abstract public function google_triggers_switch_option();

	/**
	 * The app's file trigger codes, each with what it is about (a key of Google_File_Trigger_Targets::KIND_EVENTS).
	 *
	 * @return array<string, string>
	 */
	abstract public function google_trigger_codes();

	/**
	 * What a site owner is told about the app's file triggers.
	 *
	 * @return Google_File_Trigger_Words
	 */
	abstract public function google_trigger_words();

	/**
	 * Whether the file triggers run: the platform takes the app's configured targets (a trigger
	 * intent version above 0), and Enable triggers is on. The switch is stored as 'on'/'off' as well as booleans,
	 * as App_Webhooks stores it.
	 *
	 * @return bool
	 */
	public function triggers_enabled() {

		return 0 < ( new Capability_Discovery() )->trigger_intent_version( (string) $this->get_platform_slug() )
			&& filter_var( automator_get_option( $this->google_triggers_switch_option(), false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * What a trigger code is about, '' for a code that is not one of the app's file triggers.
	 *
	 * @param string $code The trigger code.
	 *
	 * @return string
	 */
	public function google_trigger_kind_of_code( $code ) {

		$codes = $this->google_trigger_codes();

		return isset( $codes[ $code ] ) ? $codes[ $code ] : '';
	}

	//
	// Fields.
	//

	/**
	 * The field of a trigger about a file: a picked file, or a folder, meaning every file in it. It lists this app's
	 * files and the folders selected on the Google Drive settings page, and says what a folder trigger sees. A target
	 * must be a file the account reaches, and the platform takes only its Drive id, so there is no custom value; a file
	 * a recipe made is on the list already. It declares no field token: the file's own tokens say what it is.
	 *
	 * @param string $option_code The trigger's meta.
	 * @param string $kind        The trigger's kind, for what its help adds ({@see Google_File_Trigger_Words::field_note()}).
	 *
	 * @return array
	 */
	public function get_google_trigger_file_field( $option_code, $kind = '' ) {

		$words       = $this->google_trigger_words();
		$description = trim( $words->file_field_description( $this->get_settings_page_url(), self::google_drive_settings_url() ) . ' ' . $words->field_note( $kind ) );

		return $this->google_trigger_field( $option_code, $words->file_field_label(), $description, 'trigger_items_strict' );
	}

	/**
	 * The field of a trigger about a folder's files: the folders selected on the Google Drive settings page.
	 *
	 * @param string $option_code The trigger's meta.
	 *
	 * @return array
	 */
	public function get_google_trigger_folder_field( $option_code ) {

		$words = $this->google_trigger_words();

		return $this->google_trigger_field( $option_code, $words->folder_field_label(), $words->folder_field_description( self::google_drive_settings_url() ), 'trigger_folders_strict' );
	}

	/**
	 * This app's files, then Drive's folders, as Drive's own file-or-folder fields list them.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_trigger_items_strict( $request ): array {

		return $this->remote_data_success( array_merge( $this->google_folder_options(), self::google_options( $this->google_trigger_files() ) ) );
	}

	/**
	 * The folders selected on the Google Drive settings page.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_trigger_folders_strict( $request ): array {

		return $this->remote_data_success( $this->google_folder_options() );
	}

	//
	// What a saved trigger watches.
	//

	/**
	 * A trigger field's value, its custom value unwrapped (R15); '' when it holds none.
	 *
	 * @param mixed  $meta The trigger's meta.
	 * @param string $code The field's option code.
	 *
	 * @return string
	 */
	public static function google_trigger_value( $meta, $code ) {

		$meta  = is_array( $meta ) ? $meta : array();
		$value = $meta[ $code ] ?? '';

		if ( 'automator_custom_value' === $value ) {
			$value = $meta[ $code . '_custom' ] ?? '';
		}

		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Every file and folder this app's triggers can watch, by id: the folders on Drive's list and this app's files
	 * of its own type, each `kind` ('file' or 'folder') and `name`. Empty when the app has no connection. A file or
	 * folder in the trash is here too, though no field offers it: it can be restored, and its triggers keep watching it.
	 *
	 * @return array<string, array{kind: string, name: string}>
	 */
	public function google_trigger_listed() {

		$account = $this->google_account();

		if ( null === $account ) {
			return array();
		}

		$store   = automator_google_picked_files();
		$folders = array_merge( $store->folders( $account ), $store->trashed_folders( $account ) );
		$files   = array_merge( $this->google_trigger_files(), $this->google_of_trigger_type( $store->trashed_files( $account, (string) $this->get_platform_slug() ) ) );
		$listed  = array();

		foreach ( $folders as $folder ) {
			$listed[ $folder->id() ] = array(
				'kind' => 'folder',
				'name' => $folder->name(),
			);
		}

		foreach ( $files as $file ) {
			if ( ! isset( $listed[ $file->id() ] ) ) {
				$listed[ $file->id() ] = array(
					'kind' => 'file',
					'name' => $file->name(),
				);
			}
		}

		return $listed;
	}

	/**
	 * Whether a saved value is a folder ('folder'), a file ('file'), or on no list ('').
	 *
	 * @param string $file_id The saved value.
	 *
	 * @return string
	 */
	public function google_trigger_kind( $file_id ) {

		$listed = $this->google_trigger_listed();

		return isset( $listed[ $file_id ] ) ? $listed[ $file_id ]['kind'] : '';
	}

	/**
	 * Whether an event belongs to the trigger whose field holds `$option_code` in `$meta`: an event found in a watched
	 * folder belongs to that folder's triggers, and an event about a picked file to that file's. A trigger about a
	 * folder's files (its field is the Folder field) reads only events found in a folder.
	 *
	 * @param mixed  $meta        The trigger's meta.
	 * @param string $option_code The trigger's field.
	 * @param mixed  $event       The event the fanout passed.
	 *
	 * @return bool
	 */
	public function google_event_matches( $meta, $option_code, $event ) {

		$value = self::google_trigger_value( $meta, $option_code );

		if ( '' === $value || ! is_array( $event ) || ! is_array( $event['entry'] ?? null ) ) {
			return false;
		}

		$folder = $event['folder_id'] ?? null;

		if ( null !== $folder ) {
			return is_string( $folder ) && $value === $folder;
		}

		return Google_File_Trigger_Targets::FOLDER_META !== $option_code && ( $event['entry']['id'] ?? null ) === $value;
	}

	/**
	 * The key a run is charged under: the platform event, the recipe and the trigger, so an event delivered twice is
	 * charged once; null when the event id is not the platform's 64 hex characters.
	 *
	 * @param mixed $event_id   The platform's event id.
	 * @param mixed $recipe_id  The recipe's id.
	 * @param mixed $trigger_id The trigger's id.
	 *
	 * @return string|null
	 */
	public function google_event_charge_key( $event_id, $recipe_id, $trigger_id ) {

		$recipe_id  = is_numeric( $recipe_id ) ? (int) $recipe_id : 0;
		$trigger_id = is_numeric( $trigger_id ) ? (int) $trigger_id : 0;

		if ( ! is_string( $event_id ) || 1 !== preg_match( '/\A[0-9a-f]{64}\z/', $event_id ) || 1 > $recipe_id || 1 > $trigger_id ) {
			return null;
		}

		return $event_id . ':' . $recipe_id . ':' . $trigger_id;
	}

	/**
	 * A time the platform gives (UTC, RFC 3339), in the site's date and time format; '' when there is none, and the
	 * value as it is when it can't be read as a time.
	 *
	 * @param mixed $value The time, or null.
	 *
	 * @return string
	 */
	public function google_date_time_text( $value ) {

		$value = is_string( $value ) ? trim( $value ) : '';

		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );

		if ( false === $timestamp ) {
			return $value;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * This app's files a trigger can watch: Drive's of any type, Docs' and Slides' of their own type only, since only
	 * that type is ever told.
	 *
	 * @return array<int, Google_File>
	 */
	protected function google_trigger_files() {

		return $this->google_of_trigger_type( $this->google_files() );
	}

	/**
	 * The files of the type this app's triggers watch: any for Drive, Docs' and Slides' own type only.
	 *
	 * @param array<int, Google_File> $files The files.
	 *
	 * @return array<int, Google_File>
	 */
	private function google_of_trigger_type( array $files ) {

		$type = Google_Account_Apps::mime_type( (string) $this->get_platform_slug() );

		return array_values(
			array_filter(
				$files,
				static function ( Google_File $file ) use ( $type ): bool {
					return '' === $type || $type === $file->mime_type();
				}
			)
		);
	}

	/**
	 * A trigger's file or folder select.
	 *
	 * @param string $option_code The trigger's meta.
	 * @param string $label       The field's label.
	 * @param string $description What it watches and where to select it.
	 * @param string $segment     The remote-data segment.
	 *
	 * @return array
	 */
	private function google_trigger_field( $option_code, $label, $description, $segment ) {

		return array(
			'option_code'     => $option_code,
			'input_type'      => 'select',
			'label'           => $label,
			'description'     => $description,
			'placeholder'     => self::google_select_placeholder(),
			'required'        => true,
			'options'         => array(),
			'options_show_id' => false,
			'relevant_tokens' => array(),
			'remote_data'     => $this->remote_data_load_config( $segment ),
		);
	}

	/**
	 * The Google Drive settings page, the only page that selects folders.
	 *
	 * @return string
	 */
	private static function google_drive_settings_url() {

		return automator_get_premium_integrations_settings_url( Google_Account_Apps::settings_id( Google_Account_Apps::ACCOUNT ) );
	}
}
