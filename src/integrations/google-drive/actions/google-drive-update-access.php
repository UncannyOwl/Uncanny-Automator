<?php
/**
 * Update a person's access to a file or folder in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Drive_Update_Access
 *
 * `POST /v3/google-drive/update-permission`. The person is a permission
 * chosen from the file's permissions, or a custom value: an email address,
 * which Drive looks up among the first 1,000 permissions, or a permission ID.
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Update_Access extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DRIVE' );
		$this->set_action_code( 'GOOGLE_DRIVE_UPDATE_ACCESS' );
		$this->set_action_meta( 'PERSON' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Person 2: File or folder */
				esc_html_x( "Update {{a person's:%1\$s}} access to {{a file or folder:%2\$s}}", 'Google Drive', 'uncanny-automator' ),
				$this->get_action_meta(),
				'ITEM_ID:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( "Update {{a person's}} access to {{a file or folder}}", 'Google Drive', 'uncanny-automator' ) );
	}

	/**
	 * Define options. The file or folder comes first: the person list is read from it.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_google_file_option_config( 'ITEM_ID', esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' ), 'items_strict' ),
			$this->helpers->get_person_option_config( $this->get_action_meta(), 'ITEM_ID' ),
			$this->helpers->get_role_option_config(),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'PERMISSION_ID'    => array(
				'name' => esc_html_x( 'Permission ID', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'PERMISSION_TYPE'  => array(
				'name' => esc_html_x( 'Permission type', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'PERMISSION_ROLE'  => array(
				'name' => esc_html_x( 'Access', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'PERMISSION_EMAIL' => array(
				'name' => esc_html_x( 'Email address', 'Google Drive', 'uncanny-automator' ),
				'type' => 'email',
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
		$result = $this->api->write( 'update_permission', $this->request_body( $parsed ), $action_data );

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
	 * The route's fields: the person as a permission ID or an email address.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function request_body( array $parsed ) {
		$role_label = esc_html_x( 'Access', 'Google Drive', 'uncanny-automator' );

		return array_merge(
			array(
				'file_id' => $this->helpers->required( $parsed, 'ITEM_ID', esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' ) ),
				'role'    => $this->helpers->one_of( $this->helpers->required( $parsed, 'ROLE', $role_label ), Google_Drive_App_Helpers::role_options(), $role_label ),
			),
			$this->helpers->person( $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Person', 'Google Drive', 'uncanny-automator' ) ) )
		);
	}

	/**
	 * The token values: the permission as Drive left it.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'PERMISSION_ID'    => Google_Drive_File_Tokens::text( $data, 'permission_id' ),
			'PERMISSION_TYPE'  => Google_Drive_File_Tokens::text( $data, 'type' ),
			'PERMISSION_ROLE'  => Google_Drive_File_Tokens::text( $data, 'role' ),
			'PERMISSION_EMAIL' => Google_Drive_File_Tokens::text( $data, 'email' ),
		);
	}
}
