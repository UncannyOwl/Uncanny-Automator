<?php
/**
 * Export a document from Google Docs
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Docs_Export_Document
 *
 * `POST /v3/google-docs/export-document`: the export is saved as a new Drive
 * file (PDF, Word and the rest); the step answers its id and link, never its
 * bytes. Google exports up to 10 MB.
 *
 * @property Google_Docs_App_Helpers $helpers
 * @property Google_Docs_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Export_Document extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DOCS' );
		$this->set_action_code( 'GOOGLE_DOCS_EXPORT_DOCUMENT' );
		$this->set_action_meta( 'DOCUMENT' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Document 2: Format */
				esc_html_x( 'Export {{a document:%1$s}} as {{a format:%2$s}}', 'Google Docs', 'uncanny-automator' ),
				$this->get_action_meta(),
				'FORMAT:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Export {{a document}} as {{a format}}', 'Google Docs', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_document_option_config( $this->get_action_meta() ),
			array(
				'option_code'   => 'FORMAT',
				'label'         => esc_html_x( 'Format', 'Google Docs', 'uncanny-automator' ),
				'input_type'    => 'select',
				'required'      => true,
				'default_value' => 'pdf',
				'options'       => Google_Docs_App_Helpers::export_format_options(),
			),
			array(
				'option_code'     => 'FILE_NAME',
				'label'           => esc_html_x( 'File name', 'Google Docs', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( "Leave empty to use the document's name with the format's extension.", 'Google Docs', 'uncanny-automator' ),
			),
			$this->helpers->get_folder_option_config(),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'FILE_ID'        => array(
				'name' => esc_html_x( 'File ID', 'Google Docs', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FILE_NAME'      => array(
				'name' => esc_html_x( 'File name', 'Google Docs', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FILE_MIME_TYPE' => array(
				'name' => esc_html_x( 'File MIME type', 'Google Docs', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FILE_URL'       => array(
				'name' => esc_html_x( 'File URL', 'Google Docs', 'uncanny-automator' ),
				'type' => 'url',
			),
			'FILE_SIZE'      => array(
				'name' => esc_html_x( 'File size (bytes)', 'Google Docs', 'uncanny-automator' ),
				'type' => 'int',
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
		$result = $this->api->write( 'export_document', $this->request_body( $parsed ), $action_data );

		if ( $this->deferred( $result ) ) {
			return true;
		}

		return $this->process_job( $result, $parsed, $action_data );
	}

	/**
	 * Finish the step from the platform's answer: the `data` of a plain write, or a background job's completion
	 * envelope, whose answer sits under `data`. The exported file is no Google
	 * document, so it joins Drive's list of the account's files.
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
		$this->helpers->remember_created(
			array(
				'id'        => Google_Docs_Document_Tokens::text( $data, 'file_id' ),
				'name'      => Google_Docs_Document_Tokens::text( $data, 'name' ),
				'mime_type' => Google_Docs_Document_Tokens::text( $data, 'mime_type' ),
				'url'       => Google_Docs_Document_Tokens::text( $data, 'url' ),
			),
			$this->executing_connection_id()
		);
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
	 * The route's fields; no name or folder when they are empty.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When the document is empty or the format is not a choice.
	 */
	protected function request_body( array $parsed ) {
		$format_label = esc_html_x( 'Format', 'Google Docs', 'uncanny-automator' );
		$body         = array(
			'document_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Document', 'Google Docs', 'uncanny-automator' ) ),
			'format'      => $this->helpers->one_of( $this->helpers->required( $parsed, 'FORMAT', $format_label ), Google_Docs_App_Helpers::export_format_options(), $format_label ),
		);
		$file_name    = $this->helpers->optional( $parsed, 'FILE_NAME' );
		$folder       = $this->helpers->destination_folder( $parsed, 'FOLDER' );

		if ( '' !== $file_name ) {
			$body['file_name'] = $file_name;
		}

		if ( '' !== $folder ) {
			$body['folder_id'] = $folder;
		}

		return $body;
	}

	/**
	 * The token values: the exported file.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'FILE_ID'        => Google_Docs_Document_Tokens::text( $data, 'file_id' ),
			'FILE_NAME'      => Google_Docs_Document_Tokens::text( $data, 'name' ),
			'FILE_MIME_TYPE' => Google_Docs_Document_Tokens::text( $data, 'mime_type' ),
			'FILE_URL'       => Google_Docs_Document_Tokens::text( $data, 'url' ),
			'FILE_SIZE'      => (int) ( $data['size'] ?? 0 ),
		);
	}
}
