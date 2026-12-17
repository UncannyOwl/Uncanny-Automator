<?php
/**
 * Google Drive App Helpers
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Exception;
use Uncanny_Automator\App\Infrastructure\Connections\Google_File;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\App_Integrations\Google_App_Helpers;
use Uncanny_Automator\App_Integrations\Google_File_Trigger_Helpers;

/**
 * Class Google_Drive_App_Helpers
 *
 * The fields every Google Drive action shares, the dropdowns they read from
 * Google Drive's list of the account's files and folders, and the checks
 * Drive's own request rules make. Under `drive.file` the account reaches only
 * files picked on a settings page or made by a recipe, so a file or folder is
 * chosen from that list or given as a link, an id or a token; never from a
 * list of the whole Drive.
 *
 * Drive applies its request rules only on a plain run: on a background run its
 * handlers check a few values by hand and refuse after the job was accepted.
 * So each action checks its fields here first, and refuses the same way on
 * both paths.
 *
 * The file triggers' facts are here too: their switch, codes
 * and words; what they share with Docs' and Slides' is Google_File_Trigger_Helpers.
 *
 * @property Google_Drive_Api_Caller $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_App_Helpers extends App_Helpers {

	use Google_App_Helpers;
	use Google_File_Trigger_Helpers;

	/**
	 * The trigger intent: its connection is the one the Google Drive file triggers watch, so
	 * an event another connection delivered runs none of them
	 * ({@see App_Helpers::delivered_on_trigger_connection()}).
	 *
	 * @since 8.3.0
	 *
	 * @return Google_Drive_Trigger_Intent
	 */
	protected function new_trigger_intent() {
		return new Google_Drive_Trigger_Intent();
	}

	/**
	 * The copy-destination choice that sends no folder, so the copy or export
	 * lands beside the original.
	 */
	const ORIGINALS_FOLDER = 'source';

	/**
	 * The permission id Google gives "Anyone with the link".
	 */
	const ANYONE_WITH_LINK = 'anyoneWithLink';

	/**
	 * The most a name may hold (Drive's rule).
	 */
	const MAX_NAME_LENGTH = 255;

	/**
	 * The most a description may hold (Drive's rule).
	 */
	const MAX_DESCRIPTION_LENGTH = 4096;

	/**
	 * The most a created file's content may hold, in bytes (1 MiB).
	 */
	const MAX_CONTENT_BYTES = 1048576;

	/**
	 * The Google types Drive can export.
	 */
	const EXPORTABLE_MIME_TYPES = array(
		'application/vnd.google-apps.document',
		'application/vnd.google-apps.spreadsheet',
		'application/vnd.google-apps.presentation',
		'application/vnd.google-apps.drawing',
	);

	//
	// File triggers.
	//

	/**
	 * Enable triggers' option, as Google_Drive_Webhooks names it.
	 *
	 * @return string
	 */
	public function google_triggers_switch_option() {
		return 'automator_google_drive_triggers_enabled';
	}

	/**
	 * The file triggers' codes, each with what it is about.
	 *
	 * @return array<string, string>
	 */
	public function google_trigger_codes() {
		return array(
			'GOOGLE_DRIVE_FILE_UPDATED'     => 'updated',
			'GOOGLE_DRIVE_FILE_RENAMED'     => 'renamed',
			'GOOGLE_DRIVE_FILE_MOVED'       => 'moved',
			'GOOGLE_DRIVE_FILE_DELETED'     => 'deleted',
			'GOOGLE_DRIVE_FILE_RESTORED'    => 'restored',
			'GOOGLE_DRIVE_FILE_UNAVAILABLE' => 'unavailable',
			'GOOGLE_DRIVE_FILE_CREATED'     => 'created',
			'GOOGLE_DRIVE_FILE_ADDED'       => 'added',
		);
	}

	/**
	 * What a site owner is told about the file triggers.
	 *
	 * @return Google_Drive_Trigger_Words
	 */
	public function google_trigger_words() {
		return new Google_Drive_Trigger_Words();
	}

	//
	// Fields.
	//

	/**
	 * The person whose access an action changes: the permissions of the file
	 * or folder chosen in `$parent_code`, or an email address or permission ID.
	 *
	 * @param string $option_code The option code.
	 * @param string $parent_code The file or folder field.
	 *
	 * @return array
	 */
	public function get_person_option_config( $option_code, $parent_code ) {
		return array(
			'option_code'              => $option_code,
			'input_type'               => 'select',
			'label'                    => esc_html_x( 'Person', 'Google Drive', 'uncanny-automator' ),
			'placeholder'              => self::google_select_placeholder(),
			'required'                 => true,
			'options'                  => array(),
			'options_show_id'          => false,
			'supports_custom_value'    => true,
			'supports_tokens'          => true,
			'custom_value_description' => esc_html_x( 'An email address or a permission ID', 'Google Drive', 'uncanny-automator' ),
			'remote_data'              => $this->remote_data_parent_config( 'file_permissions_strict', array( $parent_code ) ),
		);
	}

	/**
	 * The access a person gets.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_role_option_config( $option_code = 'ROLE' ) {
		return array(
			'option_code'   => $option_code,
			'input_type'    => 'select',
			'label'         => esc_html_x( 'Access', 'Google Drive', 'uncanny-automator' ),
			'required'      => true,
			'default_value' => 'reader',
			'options'       => self::role_options(),
		);
	}

	/**
	 * The roles Drive gives, as select options.
	 *
	 * @return array
	 */
	public static function role_options() {
		return array(
			array(
				'text'  => esc_html_x( 'Viewer', 'Google Drive', 'uncanny-automator' ),
				'value' => 'reader',
			),
			array(
				'text'  => esc_html_x( 'Commenter', 'Google Drive', 'uncanny-automator' ),
				'value' => 'commenter',
			),
			array(
				'text'  => esc_html_x( 'Editor', 'Google Drive', 'uncanny-automator' ),
				'value' => 'writer',
			),
		);
	}

	/**
	 * The kinds of text a created file can hold, as select options.
	 *
	 * @return array
	 */
	public static function content_type_options() {
		return array(
			array(
				'text'  => esc_html_x( 'Plain text', 'Google Drive', 'uncanny-automator' ),
				'value' => 'text/plain',
			),
			array(
				'text'  => esc_html_x( 'HTML', 'Google Drive', 'uncanny-automator' ),
				'value' => 'text/html',
			),
			array(
				'text'  => esc_html_x( 'Markdown', 'Google Drive', 'uncanny-automator' ),
				'value' => 'text/markdown',
			),
			array(
				'text'  => esc_html_x( 'CSV', 'Google Drive', 'uncanny-automator' ),
				'value' => 'text/csv',
			),
		);
	}

	/**
	 * The formats Drive exports to, as select options. Google decides which
	 * source takes which; its refusal is the step's error.
	 *
	 * @return array
	 */
	public static function export_format_options() {
		$formats = array(
			'pdf'  => esc_html_x( 'PDF', 'Google Drive', 'uncanny-automator' ),
			'docx' => esc_html_x( 'Word', 'Google Drive', 'uncanny-automator' ),
			'xlsx' => esc_html_x( 'Excel', 'Google Drive', 'uncanny-automator' ),
			'pptx' => esc_html_x( 'PowerPoint', 'Google Drive', 'uncanny-automator' ),
			'odt'  => esc_html_x( 'OpenDocument text', 'Google Drive', 'uncanny-automator' ),
			'ods'  => esc_html_x( 'OpenDocument spreadsheet', 'Google Drive', 'uncanny-automator' ),
			'odp'  => esc_html_x( 'OpenDocument presentation', 'Google Drive', 'uncanny-automator' ),
			'rtf'  => esc_html_x( 'Rich text', 'Google Drive', 'uncanny-automator' ),
			'txt'  => esc_html_x( 'Plain text', 'Google Drive', 'uncanny-automator' ),
			'md'   => esc_html_x( 'Markdown', 'Google Drive', 'uncanny-automator' ),
			'csv'  => esc_html_x( 'CSV', 'Google Drive', 'uncanny-automator' ),
			'tsv'  => esc_html_x( 'TSV', 'Google Drive', 'uncanny-automator' ),
			'epub' => esc_html_x( 'EPUB', 'Google Drive', 'uncanny-automator' ),
			'png'  => esc_html_x( 'PNG', 'Google Drive', 'uncanny-automator' ),
			'jpeg' => esc_html_x( 'JPEG', 'Google Drive', 'uncanny-automator' ),
			'svg'  => esc_html_x( 'SVG', 'Google Drive', 'uncanny-automator' ),
		);

		$options = array();

		foreach ( $formats as $value => $text ) {
			$options[] = array(
				'text'  => $text,
				'value' => $value,
			);
		}

		return $options;
	}

	//
	// Dropdowns.
	//

	/**
	 * Every file and folder on Drive's list: picked on its settings page or made
	 * by its steps.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_items_strict( $request ): array {
		return $this->remote_data_success( array_merge( $this->google_folder_options(), $this->google_file_options() ) );
	}

	/**
	 * The files on Drive's list, folders left out.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_files_strict( $request ): array {
		return $this->remote_data_success( $this->google_file_options() );
	}

	/**
	 * The Google Docs, Sheets, Slides and Drawings on Drive's list: the files
	 * Drive can export.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_exportable_files_strict( $request ): array {
		$exportable = array_filter(
			$this->google_files(),
			static function ( Google_File $file ): bool {
				return in_array( $file->mime_type(), self::EXPORTABLE_MIME_TYPES, true );
			}
		);

		return $this->remote_data_success( self::google_options( $exportable ) );
	}

	/**
	 * Where something is made, moved or uploaded: My Drive, then the folders
	 * on Drive's list.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_destination_folders_strict( $request ): array {
		return $this->remote_data_success( $this->google_destination_folder_options() );
	}

	/**
	 * Where a copy or an export goes: beside the original, My Drive, then the
	 * folders on Drive's list.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_copy_destinations_strict( $request ): array {
		$originals = array(
			'text'  => esc_html_x( "The original's folder", 'Google Drive', 'uncanny-automator' ),
			'value' => self::ORIGINALS_FOLDER,
		);

		return $this->remote_data_success( array_merge( array( $originals ), $this->google_destination_folder_options() ) );
	}

	/**
	 * The people who can open the file or folder chosen in the parent field,
	 * read from Drive (price 0, the first 100).
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_file_permissions_strict( $request ): array {
		$file_id = self::field_value( $request, 'ITEM_ID' );

		if ( '' === $file_id ) {
			return $this->remote_data_success( array() );
		}

		try {
			$permissions = $this->api->list_permissions( $file_id );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}

		return $this->remote_data_success( self::permission_options( $permissions ) );
	}

	/**
	 * Permissions as select options: "Anyone with the link" for the public
	 * link, else the person, the group or the domain.
	 *
	 * @param array $permissions The permissions as `list-permissions` answers them.
	 *
	 * @return array
	 */
	private static function permission_options( array $permissions ) {
		$options = array();

		foreach ( $permissions as $permission ) {
			if ( ! is_array( $permission ) || '' === (string) ( $permission['permission_id'] ?? '' ) ) {
				continue;
			}

			$options[] = array(
				'text'  => self::permission_label( $permission ),
				'value' => (string) $permission['permission_id'],
			);
		}

		return $options;
	}

	/**
	 * What a permission is called in the person dropdown.
	 *
	 * @param array $permission One permission as `list-permissions` answers it.
	 *
	 * @return string
	 */
	private static function permission_label( array $permission ) {
		if ( 'anyone' === ( $permission['type'] ?? '' ) ) {
			return esc_html_x( 'Anyone with the link', 'Google Drive', 'uncanny-automator' );
		}

		$email = (string) ( $permission['email'] ?? '' );
		$name  = (string) ( $permission['display_name'] ?? '' );

		if ( '' !== $name && '' !== $email ) {
			return $name . ' (' . $email . ')';
		}

		foreach ( array( $email, $name, (string) ( $permission['domain'] ?? '' ) ) as $label ) {
			if ( '' !== $label ) {
				return $label;
			}
		}

		return (string) $permission['permission_id'];
	}

	//
	// Drive's request rules, checked before a call.
	//

	/**
	 * The destination field's value as the route takes it: `root` for My
	 * Drive, a folder's id or link, or null for "The original's folder", which
	 * sends none.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The folder field.
	 *
	 * @return string|null
	 * @throws Action_Error_Exception When the field is empty.
	 */
	public function destination( array $parsed, $code ) {
		$folder = $this->required( $parsed, $code, esc_html_x( 'Folder', 'Google Drive', 'uncanny-automator' ) );

		return self::ORIGINALS_FOLDER === $folder ? null : $folder;
	}

	/**
	 * An email address Drive takes.
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 * @throws Action_Error_Exception When it is not an email address.
	 */
	public function email( $value ) {
		if ( false === is_email( $value ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: the value given */
					esc_html_x( '"%s" is not an email address.', 'Google Drive', 'uncanny-automator' ),
					esc_html( $value )
				)
			);
		}

		return $value;
	}

	/**
	 * Content no larger than Drive takes: 1 MiB, counted in bytes.
	 *
	 * @param string $content The content.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the content is larger.
	 */
	public function content( $content ) {
		if ( strlen( $content ) > self::MAX_CONTENT_BYTES ) {
			throw Action_Error_Exception::validation_failed(
				esc_html_x( 'The content can be at most 1 MB.', 'Google Drive', 'uncanny-automator' )
			);
		}

		return $content;
	}

	/**
	 * Where a person is named: a permission ID, or an email address, which
	 * Drive looks up among the file's permissions.
	 *
	 * @param string $person The permission ID or email address.
	 *
	 * @return array `permission_id` or `email`.
	 */
	public function person( $person ) {
		return false !== is_email( $person )
			? array( 'email' => $person )
			: array( 'permission_id' => $person );
	}
}
