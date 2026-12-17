<?php
/**
 * Delete a file or folder permanently in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Drive_Delete_Item
 *
 * `POST /v3/google-drive/delete-item`: past the trash, not recoverable; a
 * folder takes what the account owns in it. `permanent` is never sent (the
 * route answers `false` with a 400).
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Delete_Item extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DRIVE' );
		$this->set_action_code( 'GOOGLE_DRIVE_DELETE_ITEM' );
		$this->set_action_meta( 'ITEM_ID' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: File or folder */
				esc_html_x( 'Delete {{a file or folder:%1$s}} permanently', 'Google Drive', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Delete {{a file or folder}} permanently', 'Google Drive', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		$item                = $this->helpers->get_google_file_option_config( $this->get_action_meta(), esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' ), 'items_strict' );
		$item['description'] = esc_html_x( "Skips the trash and can't be restored. A folder takes your files in it too.", 'Google Drive', 'uncanny-automator' ) . ' ' . $item['description'];

		return array( $item );
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'FILE_ID' => array(
				'name' => esc_html_x( 'File ID', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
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
		$result = $this->api->write( 'delete_item', $this->request_body( $parsed ), $action_data );

		if ( $this->deferred( $result ) ) {
			return true;
		}

		return $this->process_job( $result, $parsed, $action_data );
	}

	/**
	 * Finish the step from the platform's answer: the `data` of a plain write, or a background job's completion
	 * envelope, whose answer sits under `data`. The deleted file leaves the account's list, so no dropdown offers it.
	 *
	 * @param array $response    The answer, or the job's completion envelope.
	 * @param array $parsed      The parsed field values.
	 * @param array $action_data The action data.
	 *
	 * @return bool
	 */
	protected function process_job( array $response, array $parsed, array $action_data ): bool {
		$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;

		$this->hydrate_tokens( $this->token_values( $data, $parsed ) );

		$file_id = Google_Drive_File_Tokens::text( $data, 'id' );
		$this->helpers->forget_remembered( '' !== $file_id ? $file_id : $this->helpers->optional( $parsed, $this->get_action_meta() ), $this->executing_connection_id() );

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
	 * The token values: the deleted id.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'FILE_ID' => Google_Drive_File_Tokens::text( $data, 'id' ),
		);
	}
}
