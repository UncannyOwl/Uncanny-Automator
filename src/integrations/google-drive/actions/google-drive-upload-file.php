<?php
/**
 * Upload a file to Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Drive_Upload_File
 *
 * The plugin signs a short-lived URL to the file, and the platform streams it
 * into Drive (`/v3/google-drive/upload-from-url`); the pre-flight runs in
 * {@see \Uncanny_Automator\Recipe\App_Action::prepare_upload_request()}, as for
 * Dropbox's upload. The upload's answer is not the file answer the other writes
 * give: it carries `id`, `path` (the name given), `size`, `mime_type` and
 * `shared_url`.
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Upload_File extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DRIVE' );
		$this->set_action_code( 'GOOGLE_DRIVE_UPLOAD_FILE' );
		$this->set_action_meta( 'FOLDER_ID' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Folder */
				esc_html_x( 'Upload a file to {{a folder:%1$s}}', 'Google Drive', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Upload a file to {{a folder}}', 'Google Drive', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		$hide_when_path_on = array(
			array(
				'operator'             => 'AND',
				'rule_conditions'      => array(
					array(
						'option_code' => 'USE_FILE_PATH',
						'compare'     => '==',
						'value'       => true,
					),
				),
				'resulting_visibility' => 'hide',
			),
		);

		return array(
			$this->helpers->get_google_destination_folder_option_config( $this->get_action_meta(), esc_html_x( 'Folder', 'Google Drive', 'uncanny-automator' ), 'destination_folders_strict', true ),
			array(
				'option_code'   => 'USE_FILE_PATH',
				'label'         => esc_html_x( 'Use file path or URL', 'Google Drive', 'uncanny-automator' ),
				'input_type'    => 'checkbox',
				'is_toggle'     => true,
				'required'      => false,
				'default_value' => false,
				'description'   => esc_html_x( 'Turn on to use a file path or URL instead of the media library.', 'Google Drive', 'uncanny-automator' ),
			),
			array(
				'option_code'              => 'FILE_URL',
				'label'                    => esc_html_x( 'File', 'Google Drive', 'uncanny-automator' ),
				'input_type'               => 'file',
				'required'                 => false,
				'supports_multiple_values' => false,
				'description'              => esc_html_x( 'Choose a file from the media library.', 'Google Drive', 'uncanny-automator' ),
				// Shown by default, hidden once the toggle is on (the evaluator only acts on a matching rule).
				'dynamic_visibility'       => array(
					'default_state'    => 'visible',
					'visibility_rules' => $hide_when_path_on,
				),
			),
			array(
				'option_code'           => 'FILE_PATH',
				'label'                 => esc_html_x( 'File path, URL, or media ID', 'Google Drive', 'uncanny-automator' ),
				'input_type'            => 'text',
				'required'              => false,
				'supports_tokens'       => true,
				'supports_custom_value' => true,
				'description'           => esc_html_x( 'A media library ID, a /wp-content/ path or an https:// URL.', 'Google Drive', 'uncanny-automator' ),
				'dynamic_visibility'    => array(
					'default_state'    => 'hidden',
					'visibility_rules' => array(
						array(
							'operator'             => 'AND',
							'rule_conditions'      => array(
								array(
									'option_code' => 'USE_FILE_PATH',
									'compare'     => '==',
									'value'       => true,
								),
							),
							'resulting_visibility' => 'show',
						),
					),
				),
			),
			array(
				'option_code'     => 'FILE_NAME',
				'label'           => esc_html_x( 'File name (optional)', 'Google Drive', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( "Leave blank to use the file's own name.", 'Google Drive', 'uncanny-automator' ),
			),
			array(
				'option_code'   => 'CREATE_SHARED_LINK',
				'label'         => esc_html_x( 'Create shareable link', 'Google Drive', 'uncanny-automator' ),
				'input_type'    => 'checkbox',
				'is_toggle'     => true,
				'required'      => false,
				'default_value' => true,
				'description'   => esc_html_x( 'Anyone with the link can open the uploaded file.', 'Google Drive', 'uncanny-automator' ),
			),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'UPLOADED_FILE_ID'        => array(
				'name' => esc_html_x( 'Uploaded file ID', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'UPLOADED_FILE_NAME'      => array(
				'name' => esc_html_x( 'Uploaded file name', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'UPLOADED_FILE_SIZE'      => array(
				'name' => esc_html_x( 'Uploaded file size (bytes)', 'Google Drive', 'uncanny-automator' ),
				'type' => 'int',
			),
			'UPLOADED_FILE_MIME_TYPE' => array(
				'name' => esc_html_x( 'Uploaded file MIME type', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'UPLOADED_FILE_URL'       => array(
				'name' => esc_html_x( 'Uploaded file shareable URL', 'Google Drive', 'uncanny-automator' ),
				'type' => 'url',
			),
		);
	}

	/**
	 * Process the action: sign the file, then upload it.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $action_data Action data.
	 * @param int   $recipe_id   Recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed values.
	 *
	 * @return bool
	 * @throws \Exception When the pre-flight or the platform refuses.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		$vendor_body = $this->request_body( $parsed );

		// prepare_upload_request() signs the source URL, checks its size (32 MB at most) and MIME type, renames rather
		// than overwrites on a name clash, and keeps the request with the action log so a retry sends the same upload.
		$request = $this->prepare_upload_request(
			array(
				'source'             => $this->resolve_source( $parsed ),
				'vendor_body'        => $vendor_body,
				'create_shared_link' => isset( $parsed['CREATE_SHARED_LINK'] ) ? filter_var( $parsed['CREATE_SHARED_LINK'], FILTER_VALIDATE_BOOLEAN ) : true,
			)
		);

		$result = $this->api->upload_from_url( $request['body'], $request['headers'], $action_data );

		if ( $this->deferred( $result ) ) {
			return true;
		}

		return $this->process_job( $result, $parsed, $action_data );
	}

	/**
	 * Finish the step from the platform's answer: the `data` of a plain write, or a background job's completion
	 * envelope, whose answer sits under `data`. A file the step made joins the
	 * Google account's list.
	 *
	 * @param array $response    The answer, or the job's completion envelope.
	 * @param array $parsed      The parsed field values.
	 * @param array $action_data The action data.
	 *
	 * @return bool
	 */
	protected function process_job( array $response, array $parsed, array $action_data ): bool {
		$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;

		$tokens = $this->token_values( $data, $parsed );

		$this->hydrate_tokens( $tokens );
		$this->helpers->remember_created( $this->created_file( $data ), $this->executing_connection_id() );
		$this->log_created(
			array(
				'UPLOADED_FILE_NAME' => $tokens['UPLOADED_FILE_NAME'],
				'UPLOADED_FILE_ID'   => $tokens['UPLOADED_FILE_ID'],
				'UPLOADED_FILE_URL'  => $tokens['UPLOADED_FILE_URL'],
			)
		);

		return true;
	}

	/**
	 * The upload's own fields: the folder and the name the file gets.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function request_body( array $parsed ) {
		$file_name = $this->helpers->optional( $parsed, 'FILE_NAME' );
		$file_name = '' !== $file_name ? $file_name : $this->derive_file_name( $parsed );
		$label     = esc_html_x( 'File name', 'Google Drive', 'uncanny-automator' );

		if ( '' === $file_name ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'File name is required.', 'Google Drive', 'uncanny-automator' ) );
		}

		return array(
			'parent_folder_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Folder', 'Google Drive', 'uncanny-automator' ) ),
			'file_name'        => $this->helpers->within( $file_name, Google_Drive_App_Helpers::MAX_NAME_LENGTH, $label ),
		);
	}

	/**
	 * The token values from the upload's answer.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'UPLOADED_FILE_ID'        => Google_Drive_File_Tokens::text( $data, 'id' ),
			'UPLOADED_FILE_NAME'      => Google_Drive_File_Tokens::text( $data, 'path' ),
			'UPLOADED_FILE_SIZE'      => isset( $data['size'] ) && is_numeric( $data['size'] ) ? (int) $data['size'] : 0,
			'UPLOADED_FILE_MIME_TYPE' => Google_Drive_File_Tokens::text( $data, 'mime_type' ),
			'UPLOADED_FILE_URL'       => Google_Drive_File_Tokens::text( $data, 'shared_url' ),
		);
	}

	/**
	 * The uploaded file joins the account's list: its id, the name given, its
	 * type and the shared link when there is one.
	 *
	 * @param array $data The answer's `data`.
	 *
	 * @return array
	 */
	protected function created_file( array $data ) {
		return array(
			'id'        => Google_Drive_File_Tokens::text( $data, 'id' ),
			'name'      => Google_Drive_File_Tokens::text( $data, 'path' ),
			'mime_type' => Google_Drive_File_Tokens::text( $data, 'mime_type' ),
			'url'       => Google_Drive_File_Tokens::text( $data, 'shared_url' ),
		);
	}

	/**
	 * The file to upload, as the pre-flight's signer takes it: a media
	 * library ID, the media picker's choice, a /wp-content/ path, an https://
	 * URL or a file under the uploads folder.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the file can't be resolved.
	 */
	protected function resolve_source( array $parsed ) {
		$raw = $this->raw_source( $parsed );

		if ( '' === $raw ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'File is required.', 'Google Drive', 'uncanny-automator' ) );
		}

		if ( is_numeric( $raw ) ) {
			$url = wp_get_attachment_url( (int) $raw );

			if ( false === $url || '' === (string) $url ) {
				throw Action_Error_Exception::validation_failed(
					sprintf(
						/* translators: %s: media library ID */
						esc_html_x( 'No media library file has the ID %s.', 'Google Drive', 'uncanny-automator' ),
						esc_html( $raw )
					)
				);
			}

			return (string) $url;
		}

		if ( '[' === substr( $raw, 0, 1 ) ) {
			$decoded = json_decode( $raw, true );

			if ( is_array( $decoded ) && isset( $decoded[0]['url'] ) && '' !== (string) $decoded[0]['url'] ) {
				return (string) $decoded[0]['url'];
			}

			throw Action_Error_Exception::validation_failed( esc_html_x( 'The chosen media file could not be read.', 'Google Drive', 'uncanny-automator' ) );
		}

		if ( 0 === strpos( $raw, '/wp-content/' ) || 0 === stripos( $raw, 'https://' ) ) {
			return $raw;
		}

		if ( '/' === substr( $raw, 0, 1 ) && file_exists( $raw ) ) {
			return $raw;
		}

		throw Action_Error_Exception::validation_failed(
			sprintf(
				/* translators: %s: the file given */
				esc_html_x( 'The file to upload could not be found: %s', 'Google Drive', 'uncanny-automator' ),
				esc_html( $raw )
			)
		);
	}

	/**
	 * The name of the file to upload, from what was given; '' when there is none.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return string
	 */
	private function derive_file_name( array $parsed ) {
		$raw = $this->raw_source( $parsed );

		if ( '[' === substr( $raw, 0, 1 ) ) {
			$decoded = json_decode( $raw, true );

			if ( is_array( $decoded ) && ! empty( $decoded[0]['filename'] ) ) {
				return (string) $decoded[0]['filename'];
			}

			$raw = is_array( $decoded ) && ! empty( $decoded[0]['url'] ) ? (string) $decoded[0]['url'] : '';
		} elseif ( is_numeric( $raw ) ) {
			$raw = (string) wp_get_attachment_url( (int) $raw );
		}

		if ( 0 === stripos( $raw, 'https://' ) || 0 === stripos( $raw, 'http://' ) ) {
			$raw = (string) wp_parse_url( $raw, PHP_URL_PATH );
		}

		return basename( $raw );
	}

	/**
	 * What the recipe gave as the file: the path or URL field when the toggle
	 * is on, else the media picker's choice.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return string
	 */
	private function raw_source( array $parsed ) {
		$use_file_path = isset( $parsed['USE_FILE_PATH'] ) && filter_var( $parsed['USE_FILE_PATH'], FILTER_VALIDATE_BOOLEAN );

		return trim( (string) ( $use_file_path ? ( $parsed['FILE_PATH'] ?? '' ) : ( $parsed['FILE_URL'] ?? '' ) ) );
	}
}
