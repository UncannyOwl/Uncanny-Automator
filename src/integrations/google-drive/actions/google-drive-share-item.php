<?php
/**
 * Share a file or folder with an email address in Google Drive
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Drive_Share_Item
 *
 * `POST /v3/google-drive/share-item`.
 *
 * @property Google_Drive_App_Helpers $helpers
 * @property Google_Drive_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Share_Item extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DRIVE' );
		$this->set_action_code( 'GOOGLE_DRIVE_SHARE_ITEM' );
		$this->set_action_meta( 'ITEM_ID' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: File or folder 2: Email address */
				esc_html_x( 'Share {{a file or folder:%1$s}} with {{an email address:%2$s}}', 'Google Drive', 'uncanny-automator' ),
				$this->get_action_meta(),
				'EMAIL:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Share {{a file or folder}} with {{an email address}}', 'Google Drive', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_google_file_option_config( $this->get_action_meta(), esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' ), 'items_strict' ),
			array(
				'option_code'     => 'EMAIL',
				'label'           => esc_html_x( 'Email address', 'Google Drive', 'uncanny-automator' ),
				'input_type'      => 'email',
				'required'        => true,
				'supports_tokens' => true,
			),
			$this->helpers->get_role_option_config(),
			array(
				'option_code'   => 'SEND_NOTIFICATION',
				'label'         => esc_html_x( 'Email the person', 'Google Drive', 'uncanny-automator' ),
				'input_type'    => 'checkbox',
				'is_toggle'     => true,
				'required'      => false,
				'default_value' => true,
				'description'   => esc_html_x( 'Google emails the person a link to the file or folder.', 'Google Drive', 'uncanny-automator' ),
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
			'PERMISSION_ID' => array(
				'name' => esc_html_x( 'Permission ID', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FILE_ID'       => array(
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
		$result = $this->api->write( 'share_item', $this->request_body( $parsed ), $action_data );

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
	 * The route's fields.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function request_body( array $parsed ) {
		$role_label = esc_html_x( 'Access', 'Google Drive', 'uncanny-automator' );

		return array(
			'file_id'           => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' ) ),
			'email'             => $this->helpers->email( $this->helpers->required( $parsed, 'EMAIL', esc_html_x( 'Email address', 'Google Drive', 'uncanny-automator' ) ) ),
			'role'              => $this->helpers->one_of( $this->helpers->required( $parsed, 'ROLE', $role_label ), Google_Drive_App_Helpers::role_options(), $role_label ),
			'send_notification' => ! isset( $parsed['SEND_NOTIFICATION'] ) || filter_var( $parsed['SEND_NOTIFICATION'], FILTER_VALIDATE_BOOLEAN ),
		);
	}

	/**
	 * The token values: the new permission, and the file or folder as the step
	 * gave it (the answer carries no id).
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'PERMISSION_ID' => Google_Drive_File_Tokens::text( $data, 'permission_id' ),
			'FILE_ID'       => $this->helpers->optional( $parsed, $this->get_action_meta() ),
		);
	}
}
