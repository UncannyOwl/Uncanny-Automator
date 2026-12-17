<?php
/**
 * Get a shareable link to a file or folder in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Drive_Get_Share_Link
 *
 * `POST /v3/google-drive/get-share-link` with `access_type: anyone`: the file
 * or folder becomes readable by anyone who has the link, at the chosen access,
 * as Dropbox's shareable link does.
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Get_Share_Link extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DRIVE' );
		$this->set_action_code( 'GOOGLE_DRIVE_GET_SHARE_LINK' );
		$this->set_action_meta( 'ITEM_ID' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: File or folder */
				esc_html_x( 'Get a shareable link to {{a file or folder:%1$s}}', 'Google Drive', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Get a shareable link to {{a file or folder}}', 'Google Drive', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		$role                = $this->helpers->get_role_option_config();
		$role['description'] = esc_html_x( 'Anyone with the link can open the file or folder with this access.', 'Google Drive', 'uncanny-automator' );

		return array(
			$this->helpers->get_google_file_option_config( $this->get_action_meta(), esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' ), 'items_strict' ),
			$role,
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'SHARE_LINK' => array(
				'name' => esc_html_x( 'Shareable link', 'Google Drive', 'uncanny-automator' ),
				'type' => 'url',
			),
			'FILE_ID'    => array(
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
		$result = $this->api->write( 'get_share_link', $this->request_body( $parsed ), $action_data );

		if ( $this->deferred( $result ) ) {
			return true;
		}

		return $this->process_job( $result, $parsed, $action_data );
	}

	/**
	 * Finish the step from the platform's answer: the `data` of a plain write, or a background job's completion
	 * envelope, whose answer sits under `data`.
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

		return true;
	}

	/**
	 * The route's fields. Only `anyone` shares; the other access types answer
	 * the link as it stands, so they are never sent.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function request_body( array $parsed ) {
		$role_label = esc_html_x( 'Access', 'Google Drive', 'uncanny-automator' );

		return array(
			'file_id'     => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' ) ),
			'access_type' => 'anyone',
			'role'        => $this->helpers->one_of( $this->helpers->required( $parsed, 'ROLE', $role_label ), Google_Drive_App_Helpers::role_options(), $role_label ),
		);
	}

	/**
	 * The token values: the link, and the file or folder as the step gave it
	 * (the answer carries no id).
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'SHARE_LINK' => Google_Drive_File_Tokens::text( $data, 'link' ),
			'FILE_ID'    => $this->helpers->optional( $parsed, $this->get_action_meta() ),
		);
	}
}
