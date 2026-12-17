<?php
/**
 * Update the title of a document in Google Docs
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Docs_Update_Title
 *
 * `POST /v3/google-docs/rename-document`: the document's name in Drive, which
 * is its title. A repeat sets the same title again.
 *
 * @property Google_Docs_App_Helpers $helpers
 * @property Google_Docs_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Update_Title extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DOCS' );
		$this->set_action_code( 'GOOGLE_DOCS_UPDATE_TITLE' );
		$this->set_action_meta( 'DOCUMENT' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Document */
				esc_html_x( 'Update the title of {{a document:%1$s}}', 'Google Docs', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Update the title of {{a document}}', 'Google Docs', 'uncanny-automator' ) );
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
				'option_code'     => 'DOCUMENT_TITLE',
				'label'           => esc_html_x( 'New title', 'Google Docs', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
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
		return Google_Docs_Document_Tokens::define_document();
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
		$result = $this->api->write( 'rename_document', $this->request_body( $parsed ), $action_data );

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
		$this->helpers->rename_remembered( (string) ( $data['document_id'] ?? '' ), (string) ( $data['title'] ?? '' ), $this->executing_connection_id() );

		return true;
	}

	/**
	 * The route's fields.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When the document or the title is empty.
	 */
	protected function request_body( array $parsed ) {
		return array(
			'document_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Document', 'Google Docs', 'uncanny-automator' ) ),
			'title'       => $this->helpers->required( $parsed, 'DOCUMENT_TITLE', esc_html_x( 'New title', 'Google Docs', 'uncanny-automator' ) ),
		);
	}

	/**
	 * The token values: the document, with its new title.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return Google_Docs_Document_Tokens::hydrate_document( $data );
	}
}
