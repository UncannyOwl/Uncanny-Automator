<?php
/**
 * Export a file in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Drive_Export_File
 *
 * `POST /v3/google-drive/export-file`: a Google Doc, Sheet, Slides deck or
 * Drawing saved as a new file in another format. Google decides which source
 * takes which format; its refusal is the step's error.
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Export_File extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DRIVE' );
		$this->set_action_code( 'GOOGLE_DRIVE_EXPORT_FILE' );
		$this->set_action_meta( 'FORMAT' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: File 2: Format */
				esc_html_x( 'Export {{a file:%1$s}} as {{a format:%2$s}}', 'Google Drive', 'uncanny-automator' ),
				'FILE_ID:' . $this->get_action_meta(),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Export {{a file}} as {{a format}}', 'Google Drive', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		$folder                  = $this->helpers->get_google_destination_folder_option_config( 'FOLDER_ID', esc_html_x( 'Folder', 'Google Drive', 'uncanny-automator' ), 'copy_destinations_strict', true );
		$folder['default_value'] = Google_Drive_App_Helpers::ORIGINALS_FOLDER;

		return array(
			$this->helpers->get_google_file_option_config( 'FILE_ID', esc_html_x( 'File', 'Google Drive', 'uncanny-automator' ), 'exportable_files_strict' ),
			array(
				'option_code'   => $this->get_action_meta(),
				'label'         => esc_html_x( 'Format', 'Google Drive', 'uncanny-automator' ),
				'input_type'    => 'select',
				'required'      => true,
				'default_value' => 'pdf',
				'options'       => Google_Drive_App_Helpers::export_format_options(),
				'description'   => esc_html_x( "The formats offered depend on the file's type.", 'Google Drive', 'uncanny-automator' ),
			),
			$folder,
			array(
				'option_code'     => 'NEW_NAME',
				'label'           => esc_html_x( 'File name (optional)', 'Google Drive', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( "Leave blank to use the original's name with the format's extension.", 'Google Drive', 'uncanny-automator' ),
			),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array_merge(
			Google_Drive_File_Tokens::define(),
			array(
				'SOURCE_FILE_ID' => array(
					'name' => esc_html_x( 'Original file ID', 'Google Drive', 'uncanny-automator' ),
					'type' => 'text',
				),
			)
		);
	}

	/**
	 * Process the action: one write with the action's data, or a wait for the background job the platform accepted.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $action_data Action data.
	 * @param int   $recipe_id   Recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed values.
	 *
	 * @return bool
	 * @throws Action_Error_Exception When a field breaks a rule or the platform refuses.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		$result = $this->api->write( 'export_file', $this->request_body( $parsed ), $action_data );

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
				'FILE_NAME' => $tokens['FILE_NAME'],
				'FILE_ID'   => $tokens['FILE_ID'],
				'FILE_URL'  => $tokens['FILE_URL'],
			)
		);

		return true;
	}

	/**
	 * The route's fields; no folder for "The original's folder".
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function request_body( array $parsed ) {
		$format_label = esc_html_x( 'Format', 'Google Drive', 'uncanny-automator' );
		$body         = array(
			'file_id' => $this->helpers->required( $parsed, 'FILE_ID', esc_html_x( 'File', 'Google Drive', 'uncanny-automator' ) ),
			'format'  => $this->helpers->one_of( $this->helpers->required( $parsed, $this->get_action_meta(), $format_label ), Google_Drive_App_Helpers::export_format_options(), $format_label ),
		);
		$folder       = $this->helpers->destination( $parsed, 'FOLDER_ID' );
		$file_name    = $this->helpers->optional( $parsed, 'NEW_NAME' );

		if ( null !== $folder ) {
			$body['parent_id'] = $folder;
		}

		if ( '' !== $file_name ) {
			$body['file_name'] = $this->helpers->within( $file_name, Google_Drive_App_Helpers::MAX_NAME_LENGTH, esc_html_x( 'File name', 'Google Drive', 'uncanny-automator' ) );
		}

		return $body;
	}

	/**
	 * The token values: the exported file, and the file it came from.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array_merge(
			Google_Drive_File_Tokens::hydrate( $data ),
			array(
				'SOURCE_FILE_ID' => Google_Drive_File_Tokens::text( $data, 'source_id' ),
			)
		);
	}

	/**
	 * The exported file joins the account's list.
	 *
	 * @param array $data The answer's `data`.
	 *
	 * @return array
	 */
	protected function created_file( array $data ) {
		return Google_Drive_File_Tokens::list_entry( $data );
	}
}
