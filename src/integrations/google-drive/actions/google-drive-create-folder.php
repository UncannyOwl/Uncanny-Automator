<?php
/**
 * Create a folder in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Drive_Create_Folder
 *
 * `POST /v3/google-drive/create-folder`.
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Create_Folder extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DRIVE' );
		$this->set_action_code( 'GOOGLE_DRIVE_CREATE_FOLDER' );
		$this->set_action_meta( 'FOLDER_NAME' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Folder name 2: Parent folder */
				esc_html_x( 'Create {{a folder:%1$s}} in {{a parent folder:%2$s}}', 'Google Drive', 'uncanny-automator' ),
				$this->get_action_meta(),
				'PARENT_FOLDER:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Create {{a folder}} in {{a parent folder}}', 'Google Drive', 'uncanny-automator' ) );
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
				'label'           => esc_html_x( 'Folder name', 'Google Drive', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
			),
			$this->helpers->get_google_destination_folder_option_config( 'PARENT_FOLDER', esc_html_x( 'Parent folder', 'Google Drive', 'uncanny-automator' ), 'destination_folders_strict', true ),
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
		$result = $this->api->write( 'create_folder', $this->request_body( $parsed ), $action_data );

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
		$label = esc_html_x( 'Folder name', 'Google Drive', 'uncanny-automator' );

		return array(
			'name'      => $this->helpers->within( $this->helpers->required( $parsed, $this->get_action_meta(), $label ), Google_Drive_App_Helpers::MAX_NAME_LENGTH, $label ),
			'parent_id' => $this->helpers->required( $parsed, 'PARENT_FOLDER', esc_html_x( 'Parent folder', 'Google Drive', 'uncanny-automator' ) ),
		);
	}

	/**
	 * The token values: the new folder.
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
	 * The new folder joins the account's list.
	 *
	 * @param array $data The answer's `data`.
	 *
	 * @return array
	 */
	protected function created_file( array $data ) {
		return Google_Drive_File_Tokens::list_entry( $data );
	}
}
