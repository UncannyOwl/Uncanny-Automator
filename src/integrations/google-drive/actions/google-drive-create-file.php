<?php
/**
 * Create a file in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Drive_Create_File
 *
 * `POST /v3/google-drive/create-file`: a file from text, HTML, Markdown or
 * CSV, which Google can turn into a Google Doc or Sheet.
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Create_File extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DRIVE' );
		$this->set_action_code( 'GOOGLE_DRIVE_CREATE_FILE' );
		$this->set_action_meta( 'FILE_NAME' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		// Content goes to Google as typed: the runner's paragraph tags would stay in the file.
		$this->set_wpautop( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: File name 2: Folder */
				esc_html_x( 'Create {{a file:%1$s}} in {{a folder:%2$s}}', 'Google Drive', 'uncanny-automator' ),
				$this->get_action_meta(),
				'FOLDER_ID:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Create {{a file}} in {{a folder}}', 'Google Drive', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_action_meta(),
				'label'           => esc_html_x( 'File name', 'Google Drive', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
			),
			$this->helpers->get_google_destination_folder_option_config( 'FOLDER_ID', esc_html_x( 'Folder', 'Google Drive', 'uncanny-automator' ), 'destination_folders_strict', true ),
			// Saved as typed: HTML, Markdown and CSV content must reach the platform unchanged.
			array(
				'option_code'       => 'CONTENT',
				'label'             => esc_html_x( 'Content', 'Google Drive', 'uncanny-automator' ),
				'input_type'        => 'textarea',
				'supports_markdown' => true,
				'required'          => true,
				'supports_tokens'   => true,
				'description'       => esc_html_x( 'At most 1 MB.', 'Google Drive', 'uncanny-automator' ),
			),
			array(
				'option_code'   => 'CONTENT_TYPE',
				'label'         => esc_html_x( 'Content type', 'Google Drive', 'uncanny-automator' ),
				'input_type'    => 'select',
				'required'      => true,
				'default_value' => 'text/plain',
				'options'       => Google_Drive_App_Helpers::content_type_options(),
			),
			array(
				'option_code'   => 'CONVERT',
				'label'         => esc_html_x( 'Convert to a Google Doc or Sheet', 'Google Drive', 'uncanny-automator' ),
				'input_type'    => 'checkbox',
				'is_toggle'     => true,
				'required'      => false,
				'default_value' => false,
				'description'   => esc_html_x( 'Text, HTML and Markdown become a Google Doc; CSV becomes a Google Sheet.', 'Google Drive', 'uncanny-automator' ),
			),
			array(
				'option_code'     => 'DESCRIPTION',
				'label'           => esc_html_x( 'Description (optional)', 'Google Drive', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
			),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return Google_Drive_File_Tokens::define();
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
		$result = $this->api->write( 'create_file', $this->request_body( $parsed ), $action_data );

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
	 * The route's fields.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function request_body( array $parsed ) {
		$name_label  = esc_html_x( 'File name', 'Google Drive', 'uncanny-automator' );
		$description = $this->helpers->optional( $parsed, 'DESCRIPTION' );

		// Content is sent as written: only an empty one is refused.
		$this->helpers->required( $parsed, 'CONTENT', esc_html_x( 'Content', 'Google Drive', 'uncanny-automator' ) );

		$body = array(
			'name'         => $this->helpers->within( $this->helpers->required( $parsed, $this->get_action_meta(), $name_label ), Google_Drive_App_Helpers::MAX_NAME_LENGTH, $name_label ),
			'parent_id'    => $this->helpers->required( $parsed, 'FOLDER_ID', esc_html_x( 'Folder', 'Google Drive', 'uncanny-automator' ) ),
			'content'      => $this->helpers->content( (string) $parsed['CONTENT'] ),
			'content_type' => $this->helpers->one_of(
				'' !== $this->helpers->optional( $parsed, 'CONTENT_TYPE' ) ? $this->helpers->optional( $parsed, 'CONTENT_TYPE' ) : 'text/plain',
				Google_Drive_App_Helpers::content_type_options(),
				esc_html_x( 'Content type', 'Google Drive', 'uncanny-automator' )
			),
			'convert'      => isset( $parsed['CONVERT'] ) && filter_var( $parsed['CONVERT'], FILTER_VALIDATE_BOOLEAN ),
		);

		if ( '' !== $description ) {
			$body['description'] = $this->helpers->within( $description, Google_Drive_App_Helpers::MAX_DESCRIPTION_LENGTH, esc_html_x( 'Description', 'Google Drive', 'uncanny-automator' ) );
		}

		return $body;
	}

	/**
	 * The token values: the new file.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return Google_Drive_File_Tokens::hydrate( $data );
	}

	/**
	 * The new file joins the account's list.
	 *
	 * @param array $data The answer's `data`.
	 *
	 * @return array
	 */
	protected function created_file( array $data ) {
		return Google_Drive_File_Tokens::list_entry( $data );
	}
}
