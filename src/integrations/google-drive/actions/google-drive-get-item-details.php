<?php
/**
 * Get the details of a file or folder in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Drive_Get_Item_Details
 *
 * `POST /v3/google-drive/get-file-metadata`: a read (price 1). It sends no
 * Idempotency-Key and never goes to the background.
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Get_Item_Details extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DRIVE' );
		$this->set_action_code( 'GOOGLE_DRIVE_GET_ITEM_DETAILS' );
		$this->set_action_meta( 'ITEM_ID' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: File or folder */
				esc_html_x( 'Get the details of {{a file or folder:%1$s}}', 'Google Drive', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Get the details of {{a file or folder}}', 'Google Drive', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_google_file_option_config( $this->get_action_meta(), esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' ), 'items_strict' ),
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
				'FILE_SIZE'        => array(
					'name' => esc_html_x( 'File size (bytes)', 'Google Drive', 'uncanny-automator' ),
					'type' => 'int',
				),
				'FILE_DESCRIPTION' => array(
					'name' => esc_html_x( 'File description', 'Google Drive', 'uncanny-automator' ),
					'type' => 'text',
				),
				'FILE_CREATED'     => array(
					'name' => esc_html_x( 'Created time', 'Google Drive', 'uncanny-automator' ),
					'type' => 'text',
				),
				'FILE_MODIFIED'    => array(
					'name' => esc_html_x( 'Modified time', 'Google Drive', 'uncanny-automator' ),
					'type' => 'text',
				),
				'FILE_TRASHED'     => array(
					'name' => esc_html_x( 'In the trash', 'Google Drive', 'uncanny-automator' ),
					'type' => 'text',
				),
			)
		);
	}

	/**
	 * Read the file or folder and fill the tokens.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $action_data Action data.
	 * @param int   $recipe_id   Recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed values.
	 *
	 * @return bool
	 * @throws Action_Error_Exception When the field is empty or the platform refuses.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		$data = $this->api->read( 'get_file_metadata', $this->request_body( $parsed ) );

		$this->hydrate_tokens( $this->token_values( $data, $parsed ) );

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
		return array(
			'file_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' ) ),
		);
	}

	/**
	 * The token values: the file answer, its size (0 for a folder or a Google
	 * file), description, times and whether it is in the trash.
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
				'FILE_SIZE'        => isset( $data['size'] ) && is_numeric( $data['size'] ) ? (int) $data['size'] : 0,
				'FILE_DESCRIPTION' => Google_Drive_File_Tokens::text( $data, 'description' ),
				'FILE_CREATED'     => Google_Drive_File_Tokens::text( $data, 'createdTime' ),
				'FILE_MODIFIED'    => Google_Drive_File_Tokens::text( $data, 'modifiedTime' ),
				'FILE_TRASHED'     => ! empty( $data['trashed'] ) ? 'yes' : 'no',
			)
		);
	}
}
