<?php

namespace Uncanny_Automator\App_Integrations;

use Exception;
use InvalidArgumentException;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Account;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Account_Apps;
use Uncanny_Automator\App\Infrastructure\Connections\Google_File;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Picked_Files_Busy_Exception;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;
use function Uncanny_Automator\App\Infrastructure\automator_google_picked_files;

/**
 * Trait Google_App_Helpers
 *
 * What the helpers of every Google file app (Drive, Docs, Slides, Forms) share: the Google account the app's default
 * connection belongs to, the changes a step makes to the lists of the account it ran with (a file it made, renamed,
 * trashed, deleted or restored), and the select fields and options read from the default account's lists. A step's
 * change belongs to the account of the connection its write was sent with, or its background job ran with
 * ({@see \Uncanny_Automator\Recipe\App_Action::executing_connection_id()}): never to whichever connection is the
 * default by the time the answer is read, and nothing is filed when the site no longer holds that connection. Each app lists only the files picked on its own settings page and the ones its
 * steps made; every app's folder fields offer the folders on Drive's list. Under `drive.file` an app reaches only
 * files picked on a settings page or made by a recipe, so a file or folder is chosen from the list or given as a link,
 * an id or a token, never from a list of the whole Drive.
 *
 * For an `App_Helpers` subclass whose app is one of `Google_Account_Apps`; its `get_platform_slug()` names the app.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
trait Google_App_Helpers {

	/**
	 * The Google account the app's default connection belongs to, with its email when the site read it through that
	 * connection, so the list also holds what Google Sheets shares by email; null when the app has no connection.
	 *
	 * @return Google_Account|null
	 */
	public function google_account() {

		$row = automator_connection_registry()->lookup_default( $this->get_platform_slug() )->connection();

		if ( null === $row || '' === (string) $row->identity_id() ) {
			return null;
		}

		$email = '';

		if ( $row->is_active() ) {
			try {
				$info  = $this->get_account_info();
				$email = is_array( $info ) && is_string( $info['email'] ?? null ) ? $info['email'] : '';
			} catch ( Exception $e ) {
				$email = '';
			}

			// Only the email read through this very connection is this account's: an email cached for the connection
			// that was the default before (an account revoked, then a sign-in as another) is never paired with it.
			if ( $this->account_info_connection_id() !== $row->connection_id() ) {
				$email = '';
			}
		}

		try {
			return Google_Account::for_identity( (string) $row->identity_id(), $email );
		} catch ( InvalidArgumentException $e ) {
			return Google_Account::for_identity( (string) $row->identity_id() );
		}
	}

	/**
	 * The Google account of the connection `$connection_id`, the one a step's write or background job ran with, with
	 * its email when that connection is the app's active default and the site knows it; null when the site no longer
	 * holds that connection for this app, or names none. Never the default in its place: a step that ran with login A
	 * changes A's list even when B is the default by the time its answer is read.
	 *
	 * @since 8.3.0
	 *
	 * @param string $connection_id The platform connection the step ran with.
	 *
	 * @return Google_Account|null
	 */
	public function google_account_of( string $connection_id ) {

		if ( '' === $connection_id ) {
			return null;
		}

		$registry = automator_connection_registry();
		$row      = null === $registry ? null : $registry->get_by_connection_id( $connection_id );

		if ( null === $row || (string) $this->get_platform_slug() !== $row->integration() || '' === (string) $row->identity_id() ) {
			return null;
		}

		$default = $row->is_default() && $row->is_active() ? $this->google_account() : null;

		if ( null !== $default && $default->identity_id() === (string) $row->identity_id() ) {
			return $default;
		}

		return Google_Account::for_identity( (string) $row->identity_id() );
	}

	/**
	 * Add a file a step made to this app's list of the files of the account the step ran with, so the app's next
	 * dropdowns offer it; a file of a type the app does not work on (an export to PDF) goes to Drive's list. The file
	 * is made whatever happens here: when the list can't take it now (another write holds it, or the answer is not a
	 * file), or the site no longer holds the connection the step ran with, the step still succeeds and the miss is
	 * logged.
	 *
	 * @param array  $file          `id`, `name`, `mime_type`, `url`.
	 * @param string $connection_id The connection the step's write or job ran with ({@see App_Action::executing_connection_id()}).
	 *
	 * @return void
	 */
	public function remember_created( array $file, string $connection_id ) {

		if ( '' === (string) ( $file['id'] ?? '' ) ) {
			return;
		}

		$account = $this->google_account_for_change( $connection_id, (string) $file['id'] );

		if ( null === $account ) {
			return;
		}

		try {
			automator_google_picked_files()->remember_created( $account, (string) $this->get_platform_slug(), $file );
		} catch ( Google_Picked_Files_Busy_Exception $e ) {
			$this->log_google_file_not_remembered( $e );
		} catch ( InvalidArgumentException $e ) {
			$this->log_google_file_not_remembered( $e );
		}
	}

	/**
	 * Give a file the lists of the account the step ran with hold the name the step just gave it, on every app's
	 * list, so the dropdowns and the settings pages show it. The rename is done whatever happens here: when the list
	 * can't take the change now, the step still succeeds and the miss is logged. A file no list holds is left out.
	 *
	 * @param string $file_id       The file's Google id.
	 * @param string $name          Its new name.
	 * @param string $connection_id The connection the step's write or job ran with.
	 *
	 * @return void
	 */
	public function rename_remembered( $file_id, $name, string $connection_id ) {

		if ( '' === trim( (string) $file_id ) || '' === trim( (string) $name ) ) {
			return;
		}

		$account = $this->google_account_for_change( $connection_id, (string) $file_id );

		if ( null === $account ) {
			return;
		}

		try {
			automator_google_picked_files()->rename( $account, (string) $file_id, (string) $name );
		} catch ( Google_Picked_Files_Busy_Exception $e ) {
			$this->log_google_file_not_remembered( $e );
		} catch ( InvalidArgumentException $e ) {
			$this->log_google_file_not_remembered( $e );
		}
	}

	/**
	 * Take a file a step deleted for good out of every app's list of the account the step ran with, so no Google
	 * app's dropdowns offer it: the file is gone for all of them. The step is done whatever happens here: when the
	 * list can't take the change now, the step still succeeds and the miss is logged. A recipe that already saved the
	 * file's id keeps it.
	 *
	 * @since 8.3.0
	 *
	 * @param string $file_id       The file's Google id.
	 * @param string $connection_id The connection the step's write or job ran with.
	 *
	 * @return void
	 */
	public function forget_remembered( $file_id, string $connection_id ) {

		if ( '' === trim( (string) $file_id ) ) {
			return;
		}

		$account = $this->google_account_for_change( $connection_id, (string) $file_id );

		if ( null === $account ) {
			return;
		}

		try {
			automator_google_picked_files()->remove_everywhere( $account, (string) $file_id );
		} catch ( Google_Picked_Files_Busy_Exception $e ) {
			$this->log_google_file_not_remembered( $e );
		} catch ( InvalidArgumentException $e ) {
			$this->log_google_file_not_remembered( $e );
		}
	}

	/**
	 * A file a step moved to the trash stays on every app's list of the account the step ran with, in the trash, as
	 * Google Drive's own `file.trashed` event leaves it ({@see Google_Picked_Files::move_to_trash()}): no field offers
	 * it, and a trigger watching it keeps watching it, so its "is restored" trigger runs when it comes back. The step
	 * is done whatever happens here: when the list can't take the change now, the step still succeeds and the miss is
	 * logged. A file no list holds is left out.
	 *
	 * @since 8.3.0
	 *
	 * @param string $file_id       The file's Google id.
	 * @param string $connection_id The connection the step's write or job ran with.
	 *
	 * @return void
	 */
	public function trash_remembered( $file_id, string $connection_id ) {

		if ( '' === trim( (string) $file_id ) ) {
			return;
		}

		$account = $this->google_account_for_change( $connection_id, (string) $file_id );

		if ( null === $account ) {
			return;
		}

		try {
			automator_google_picked_files()->move_to_trash( $account, (string) $file_id );
		} catch ( Google_Picked_Files_Busy_Exception $e ) {
			$this->log_google_file_not_remembered( $e );
		} catch ( InvalidArgumentException $e ) {
			$this->log_google_file_not_remembered( $e );
		}
	}

	/**
	 * A file a step restored from the trash, with the restore's answer: `id`, `name`, `mime_type`, `url`. A file the
	 * lists still hold in the trash comes out of it as it was, picked or made, on the lists it was on. One no list
	 * holds (it was deleted from them, or never on them) comes back as made, on the list of the app whose step brought
	 * it back (Drive's: only Drive restores): a made file counts against the list's cap, so a recipe that restores on
	 * every run can't grow the list without end.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $file          `id`, `name`, `mime_type`, `url`.
	 * @param string $connection_id The connection the step's write or job ran with.
	 *
	 * @return void
	 */
	public function remember_restored( array $file, string $connection_id ) {

		if ( '' === (string) ( $file['id'] ?? '' ) ) {
			return;
		}

		$account = $this->google_account_for_change( $connection_id, (string) $file['id'] );

		if ( null === $account ) {
			return;
		}

		try {
			if ( automator_google_picked_files()->take_out_of_trash( $account, (string) $file['id'] ) ) {
				return;
			}
		} catch ( Google_Picked_Files_Busy_Exception $e ) {
			$this->log_google_file_not_remembered( $e );
			return;
		} catch ( InvalidArgumentException $e ) {
			$this->log_google_file_not_remembered( $e );
			return;
		}

		$this->remember_created( $file, $connection_id );
	}

	/**
	 * The account a step's change to the lists belongs to; null, with the miss logged, when the site can't name it.
	 *
	 * @param string $connection_id The connection the step ran with.
	 * @param string $file_id       The file the change is for, for the log.
	 *
	 * @return Google_Account|null
	 */
	private function google_account_for_change( string $connection_id, string $file_id ) {

		$account = $this->google_account_of( $connection_id );

		if ( null === $account ) {
			automator_log(
				sprintf( '%s did not update the account\'s list for file %s: the connection the step ran with (%s) is not one this site holds for the app.', $this->google_app_name(), $file_id, '' !== $connection_id ? $connection_id : 'none' ),
				$this->google_app_name(),
				false
			);
		}

		return $account;
	}

	/**
	 * A file or folder select, filled from the account's list through `$segment`, that also takes a link, an id or a
	 * token. For a folder the step reads or changes; a folder a new file goes into is
	 * {@see get_google_destination_folder_option_config()}. Its description says what to do when the file isn't
	 * listed; a step that adds its own puts it before that. It starts with no choice
	 * ({@see google_select_placeholder()}).
	 *
	 * @param string $option_code              The option code.
	 * @param string $label                    The field's label.
	 * @param string $segment                  The remote-data segment.
	 * @param bool   $is_folder                Whether the field takes a folder.
	 * @param bool   $required                 Whether the step needs a value.
	 * @param string $custom_value_description What the custom value takes; '' for the shared wording.
	 *
	 * @return array
	 */
	public function get_google_file_option_config( $option_code, $label, $segment, $is_folder = false, $required = true, $custom_value_description = '' ) {

		return array(
			'option_code'              => $option_code,
			'input_type'               => 'select',
			'label'                    => $label,
			'description'              => $this->google_not_listed_hint( $is_folder ),
			'placeholder'              => self::google_select_placeholder(),
			'required'                 => (bool) $required,
			'options'                  => array(),
			'options_show_id'          => false,
			'supports_custom_value'    => true,
			'supports_tokens'          => true,
			'custom_value_description' => '' !== (string) $custom_value_description ? (string) $custom_value_description : $this->google_custom_value_description( $is_folder ),
			'remote_data'              => $this->remote_data_load_config( $segment ),
		);
	}

	/**
	 * The folder a new file goes into: My Drive, the default, then the account's folders, or a folder's link, id or
	 * token. A destination is reached by its id when the account may add files there, picked or not, so its custom
	 * value says so. Its segment answers {@see google_destination_folder_options()}.
	 *
	 * @param string $option_code The option code.
	 * @param string $label       The field's label.
	 * @param string $segment     The remote-data segment.
	 * @param bool   $required    Whether the step needs a folder.
	 * @param string $description The field's own description, e.g. what an empty field means, put before the shared
	 *                            hint; '' for the hint alone.
	 *
	 * @return array
	 */
	public function get_google_destination_folder_option_config( $option_code, $label, $segment, $required = false, $description = '' ) {

		$field = $this->get_google_file_option_config(
			$option_code,
			$label,
			$segment,
			true,
			$required,
			esc_html_x( 'A folder link or ID, or a token. Any folder your account can add files to works, picked or not.', 'Google file apps', 'uncanny-automator' )
		);

		// An empty first choice would be selected over the default.
		unset( $field['placeholder'] );

		$field['default_value'] = Google_Account_Apps::MY_DRIVE;

		if ( '' !== (string) $description ) {
			$field['description'] = $description . ' ' . $field['description'];
		}

		return $field;
	}

	/**
	 * A destination folder field's value for a route that saves to My Drive when it gets no folder (Docs, Slides,
	 * Forms): '' for My Drive or an empty field, else the folder's id, link or a token's value. Drive's routes take
	 * My Drive's alias itself.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The folder field's option code.
	 *
	 * @return string
	 */
	public function destination_folder( array $parsed, $code ) {

		$folder = $this->optional( $parsed, $code );

		return Google_Account_Apps::MY_DRIVE === $folder ? '' : $folder;
	}

	/**
	 * This app's files: the ones picked on its settings page and the ones its steps made, folders left out, by name.
	 * Empty when the app has no connection.
	 *
	 * @return array<int, Google_File>
	 */
	protected function google_files() {

		$account = $this->google_account();

		return null === $account ? array() : automator_google_picked_files()->files( $account, (string) $this->get_platform_slug() );
	}

	/**
	 * This app's files as select options, each a name shown and an id sent. Empty when the app has no connection.
	 *
	 * @return array
	 */
	protected function google_file_options() {

		return self::google_options( $this->google_files() );
	}

	/**
	 * The account's folders as select options: the ones on Drive's list, which every app's folder fields offer.
	 * Empty when the app has no connection.
	 *
	 * @return array
	 */
	protected function google_folder_options() {

		$account = $this->google_account();

		return null === $account ? array() : self::google_options( automator_google_picked_files()->folders( $account ) );
	}

	/**
	 * Where a new file can go, as select options: My Drive, then the folders on Drive's list.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	protected function google_destination_folder_options() {

		return array_merge( array( self::google_my_drive_option() ), $this->google_folder_options() );
	}

	/**
	 * My Drive as a select option. Its value is Google's alias for the root: the builder drops an option whose value
	 * is empty.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	protected static function google_my_drive_option() {

		return array(
			'text'  => esc_html_x( 'My Drive', 'Google file apps', 'uncanny-automator' ),
			'value' => Google_Account_Apps::MY_DRIVE,
		);
	}

	/**
	 * The placeholder of a select whose list names no choice of its own (a file, a slide, a question, a person), so a
	 * new step starts with none: the builder gives a select an empty first choice only when it has a placeholder, and
	 * without one the browser selects the first option listed.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public static function google_select_placeholder() {

		return esc_html_x( 'Select an option', 'Google file apps', 'uncanny-automator' );
	}

	/**
	 * Files as select options: the name shown, the id sent.
	 *
	 * @param array<int, Google_File> $files The files.
	 *
	 * @return array
	 */
	protected static function google_options( array $files ) {

		$options = array();

		foreach ( $files as $file ) {
			$options[] = array(
				'text'  => $file->name(),
				'value' => $file->id(),
			);
		}

		return $options;
	}

	//
	// The checks a Google file app's steps run on their fields before a call, so a sync and a background run refuse
	// the same input.
	//

	/**
	 * A required field's value, trimmed.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the field is empty.
	 */
	public function required( array $parsed, $code, $label ) {

		$value = $this->optional( $parsed, $code );

		if ( '' === $value ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: the field's label */
					esc_html_x( '%s is required.', 'Google file apps', 'uncanny-automator' ),
					esc_html( $label )
				)
			);
		}

		return $value;
	}

	/**
	 * An optional field's value, trimmed; '' when it is empty or not text.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 *
	 * @return string
	 */
	public function optional( array $parsed, $code ) {

		$value = $parsed[ $code ] ?? '';

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * A text field's value as written: text a file gets, or text a find matches, keeps its spaces and newlines.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 *
	 * @return string
	 */
	public function text( array $parsed, $code ) {

		$value = $parsed[ $code ] ?? '';

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * A required text field's value as written.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the field is empty or only spaces.
	 */
	public function required_text( array $parsed, $code, $label ) {

		$this->required( $parsed, $code, $label );

		return $this->text( $parsed, $code );
	}

	/**
	 * A value no longer than the app takes, counted in characters.
	 *
	 * @param string $value The value.
	 * @param int    $max   The most characters the app takes.
	 * @param string $label The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value is longer.
	 */
	public function within( $value, $max, $label ) {

		if ( mb_strlen( (string) $value ) > (int) $max ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: 1: the field's label, 2: the most characters it takes */
					esc_html_x( '%1$s can be at most %2$d characters.', 'Google file apps', 'uncanny-automator' ),
					esc_html( $label ),
					(int) $max
				)
			);
		}

		return $value;
	}

	/**
	 * A value that is one of the field's choices.
	 *
	 * @param string $value   The value.
	 * @param array  $options The select options it must be one of.
	 * @param string $label   The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value is not one of them.
	 */
	public function one_of( $value, array $options, $label ) {

		if ( ! in_array( $value, array_column( $options, 'value' ), true ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: 1: the value given, 2: the field's label */
					esc_html_x( '%1$s is not a choice of %2$s.', 'Google file apps', 'uncanny-automator' ),
					esc_html( $value ),
					esc_html( $label )
				)
			);
		}

		return $value;
	}

	/**
	 * Whether a checkbox is on; `$fallback` when the recipe never saved the field.
	 *
	 * @param array  $parsed   The parsed field values.
	 * @param string $code     The option code.
	 * @param bool   $fallback The value of a field the recipe never saved.
	 *
	 * @return bool
	 */
	public function checked( array $parsed, $code, $fallback = false ) {

		if ( ! isset( $parsed[ $code ] ) || ! is_scalar( $parsed[ $code ] ) || '' === (string) $parsed[ $code ] ) {
			return (bool) $fallback;
		}

		return (bool) filter_var( $parsed[ $code ], FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * A parent field's value as the builder sends it to a dropdown, its custom value unwrapped.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 * @param string                                                                     $key     The parent field's option code.
	 *
	 * @return string
	 */
	protected static function field_value( $request, $key ) {

		$value = trim( (string) $request->get_field_value( $key ) );

		if ( 'automator_custom_value' === $value ) {
			$value = trim( (string) $request->get_field_value( $key . '_custom' ) );
		}

		return $value;
	}

	/**
	 * What a file or folder field's custom value takes, naming the app and its settings page.
	 *
	 * @param bool $is_folder Whether the field takes a folder.
	 *
	 * @return string
	 */
	private function google_custom_value_description( $is_folder ) {

		$app = $this->google_app_name();

		return $is_folder
			? sprintf(
				/* translators: %s: the app, e.g. "Google Docs" */
				esc_html_x( 'A folder link or ID, or a token. It must be picked on the %s settings page or made by a recipe.', 'Google file apps', 'uncanny-automator' ),
				esc_html( $app )
			)
			: sprintf(
				/* translators: %s: the app, e.g. "Google Docs" */
				esc_html_x( 'A %1$s link or ID, or a token. It must be picked on the %1$s settings page or made by a recipe.', 'Google file apps', 'uncanny-automator' ),
				esc_html( $app )
			);
	}

	/**
	 * What to do when a file or folder isn't in a field's list: select it on the settings page that lists it (Drive's
	 * for a folder, since only Drive selects folders), or use the ID token of the step that made it. Markdown: the
	 * builder renders a field's description as Markdown, so the page is a link.
	 *
	 * @param bool $is_folder Whether the field takes a folder.
	 *
	 * @return string
	 */
	private function google_not_listed_hint( $is_folder ) {

		$app = $is_folder ? Google_Account_Apps::name( 'google_drive' ) : $this->google_app_name();
		$url = $is_folder ? automator_get_premium_integrations_settings_url( Google_Account_Apps::settings_id( 'google_drive' ) ) : $this->get_settings_page_url();

		return sprintf(
			/* translators: 1: the app, e.g. "Google Docs", 2: the opening of the settings page's link, 3: its closing */
			esc_html_x( 'Not listed? Select it on the %2$s%1$s settings page%3$s, or use the ID token of the step that made it.', 'Google file apps', 'uncanny-automator' ),
			esc_html( $app ),
			'[',
			'](' . esc_url( $url ) . ')'
		);
	}

	/**
	 * Log that a file a step made is not in the account's list.
	 *
	 * @param Exception $e Why the list didn't take it.
	 *
	 * @return void
	 */
	private function log_google_file_not_remembered( Exception $e ) {

		$app = $this->google_app_name();

		automator_log( $app . ' could not update the account\'s list for a file a step made, renamed, trashed, deleted or restored: ' . $e->getMessage(), $app, false );
	}

	/**
	 * The app's name, for example "Google Docs".
	 *
	 * @return string
	 */
	private function google_app_name() {

		$slug = (string) $this->get_platform_slug();

		return Google_Account_Apps::is_app( $slug ) ? Google_Account_Apps::name( $slug ) : (string) $this->get_name();
	}
}
