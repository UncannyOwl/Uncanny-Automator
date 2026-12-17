<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Action: Add {{a file}} to {{a task}}.
 *
 * The plugin signs a short-lived URL to the file and the platform streams it to the task as an attachment
 * (`upload-from-url`); the pre-flight runs in {@see \Uncanny_Automator\Recipe\App_Action::prepare_upload_request()},
 * as for Dropbox's and Google Drive's uploads. A repeat attaches a second copy.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Attachment_Add extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_ATTACHMENT_ADD' );
		$this->set_action_meta( 'FILE' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Add {{a file}} to {{a task}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: File, %2$s: Task
				esc_html_x( 'Add {{a file:%1$s}} to {{a task:%2$s}}', 'ClickUp', 'uncanny-automator' ),
				$this->get_action_meta(),
				'TASK'
			)
		);
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array_merge(
			$this->task_fields(),
			array(
				array(
					'option_code'     => $this->get_action_meta(),
					'label'           => esc_html_x( 'File path, URL, or media ID', 'ClickUp', 'uncanny-automator' ),
					'description'     => esc_html_x( 'A media library ID, a /wp-content/ path or an https:// URL. 32 MB at most.', 'ClickUp', 'uncanny-automator' ),
					'input_type'      => 'text',
					'required'        => true,
					'supports_tokens' => true,
				),
				array(
					'option_code'     => 'FILE_NAME',
					'label'           => esc_html_x( 'File name', 'ClickUp', 'uncanny-automator' ),
					'description'     => esc_html_x( "Optional. Leave blank to use the file's own name.", 'ClickUp', 'uncanny-automator' ),
					'input_type'      => 'text',
					'required'        => false,
					'supports_tokens' => true,
				),
			)
		);
	}

	/**
	 * Define the action's tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'ATTACHMENT_ID'    => array(
				'name' => esc_html_x( 'Attachment ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'TASK_ID'          => array(
				'name' => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'ATTACHMENT_TITLE' => array(
				'name' => esc_html_x( 'Attachment title', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'ATTACHMENT_URL'   => array(
				'name' => esc_html_x( 'Attachment URL', 'ClickUp', 'uncanny-automator' ),
				'type' => 'url',
			),
			'ATTACHMENT_SIZE'  => array(
				'name' => esc_html_x( 'Attachment size (bytes)', 'ClickUp', 'uncanny-automator' ),
				'type' => 'int',
			),
		);
	}

	/**
	 * Process the action: sign the file, then have the platform attach it.
	 *
	 * @param int   $user_id     The user ID.
	 * @param array $action_data The action data.
	 * @param int   $recipe_id   The recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed action data.
	 *
	 * @return bool
	 * @throws \Exception When an input is refused, the pre-flight fails or the platform refuses the upload.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		// A URL's percent-escapes name the file: as typed. The pre-flight checks where it points.
		$source    = self::source( self::required_as_typed( $parsed, $this->get_action_meta(), esc_html_x( 'File', 'ClickUp', 'uncanny-automator' ) ) );
		$file_name = self::optional_text( $parsed, 'FILE_NAME' );
		$file_name = '' !== $file_name ? $file_name : rawurldecode( basename( (string) wp_parse_url( $source, PHP_URL_PATH ) ) );

		if ( '' === $file_name ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'File name is empty. Enter one.', 'ClickUp', 'uncanny-automator' ) );
		}

		$request = $this->prepare_upload_request(
			array(
				'source'      => $source,
				'vendor_body' => array(
					'task_id'  => self::task_id( $parsed, 'TASK', esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' ) ),
					'filename' => self::within( $file_name, 255 ),
				),
			)
		);

		// The toolkit's Dropbox members are no field of ClickUp's route.
		unset( $request['body']['on_conflict'], $request['body']['create_shared_link'] );

		$response = $this->api->upload_from_url( $request['body'], $request['headers'], $action_data );

		if ( $this->deferred( $response ) ) {
			return true;
		}

		return $this->process_job( is_array( $response ) ? $response : array(), $parsed, $action_data );
	}

	/**
	 * Fill the tokens from the attachment the route answers.
	 *
	 * @param array $response    The answer.
	 * @param array $parsed      The parsed fields.
	 * @param array $action_data The action data.
	 *
	 * @return bool
	 */
	protected function process_job( array $response, array $parsed, array $action_data ): bool {
		$data = self::answer( $response );

		$this->hydrate_tokens(
			array(
				'ATTACHMENT_ID'    => is_scalar( $data['attachment_id'] ?? null ) ? (string) $data['attachment_id'] : '',
				'TASK_ID'          => is_scalar( $data['task_id'] ?? null ) ? (string) $data['task_id'] : '',
				'ATTACHMENT_TITLE' => is_scalar( $data['title'] ?? null ) ? (string) $data['title'] : '',
				'ATTACHMENT_URL'   => is_scalar( $data['url'] ?? null ) ? (string) $data['url'] : '',
				'ATTACHMENT_SIZE'  => is_numeric( $data['size'] ?? null ) ? (int) $data['size'] : 0,
			)
		);

		return true;
	}

	/**
	 * The file, as the pre-flight's signer takes it: a media library ID becomes its URL; a /wp-content/ path or an
	 * https:// URL stays as given.
	 *
	 * @param string $raw The file given.
	 *
	 * @return string
	 * @throws Action_Error_Exception When a media library ID names no file.
	 */
	private static function source( string $raw ): string {
		if ( ! is_numeric( $raw ) ) {
			return $raw;
		}

		$url = wp_get_attachment_url( (int) $raw );

		if ( false === $url || '' === (string) $url ) {
			throw Action_Error_Exception::not_found(
				sprintf(
					/* translators: %s: media library ID */
					esc_html_x( 'No media library file has the ID %s.', 'ClickUp', 'uncanny-automator' ),
					esc_html( $raw )
				)
			);
		}

		return (string) $url;
	}
}
