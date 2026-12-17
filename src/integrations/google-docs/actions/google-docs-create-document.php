<?php
/**
 * Create a document in Google Docs
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Docs_Create_Document
 *
 * `POST /v3/google-docs/create-document`: Google converts the content
 * (plain text, HTML or Markdown) into a new Google Doc.
 *
 * @property Google_Docs_App_Helpers $helpers
 * @property Google_Docs_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Create_Document extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DOCS' );
		$this->set_action_code( 'GOOGLE_DOCS_CREATE_DOCUMENT' );
		$this->set_action_meta( 'DOCUMENT_TITLE' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		// Text goes to Google as typed: the runner's paragraph tags would show in the document.
		$this->set_wpautop( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Document title */
				esc_html_x( 'Create {{a document:%1$s}}', 'Google Docs', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Create {{a document}}', 'Google Docs', 'uncanny-automator' ) );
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
				'label'           => esc_html_x( 'Title', 'Google Docs', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
			),
			// Saved as typed: HTML, Markdown and CSV content must reach the platform unchanged.
			array(
				'option_code'       => 'CONTENT',
				'label'             => esc_html_x( 'Content', 'Google Docs', 'uncanny-automator' ),
				'input_type'        => 'textarea',
				'supports_markdown' => true,
				'required'          => false,
				'supports_tokens'   => true,
				'description'       => esc_html_x( 'Leave empty for a blank document.', 'Google Docs', 'uncanny-automator' ),
			),
			array(
				'option_code'   => 'CONTENT_FORMAT',
				'label'         => esc_html_x( 'Content format', 'Google Docs', 'uncanny-automator' ),
				'input_type'    => 'select',
				'required'      => false,
				'default_value' => 'text',
				'options'       => Google_Docs_App_Helpers::content_format_options(),
				'description'   => esc_html_x( 'Google turns HTML and Markdown into headings, lists and links.', 'Google Docs', 'uncanny-automator' ),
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
		$result = $this->api->write( 'create_document', $this->request_body( $parsed ), $action_data );

		if ( $this->deferred( $result ) ) {
			return true;
		}

		return $this->process_job( $result, $parsed, $action_data );
	}

	/**
	 * Finish the step from the platform's answer: the `data` of a plain write, or a background job's completion
	 * envelope, whose answer sits under `data`. The new document joins the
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
		$this->helpers->remember_created( Google_Docs_Document_Tokens::list_entry( $data ), $this->executing_connection_id() );
		$this->log_created(
			array(
				'DOCUMENT_TITLE' => $tokens['DOCUMENT_TITLE'],
				'DOCUMENT_ID'    => $tokens['DOCUMENT_ID'],
				'DOCUMENT_URL'   => $tokens['DOCUMENT_URL'],
			)
		);

		return true;
	}

	/**
	 * The route's fields; no folder for My Drive, no content for a blank document.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When the title is empty or the format is not a choice.
	 */
	protected function request_body( array $parsed ) {
		$body    = array(
			'title' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Title', 'Google Docs', 'uncanny-automator' ) ),
		);
		$content = $this->helpers->text( $parsed, 'CONTENT' );
		$folder  = $this->helpers->destination_folder( $parsed, 'FOLDER' );

		if ( '' !== trim( $content ) ) {
			$format_label           = esc_html_x( 'Content format', 'Google Docs', 'uncanny-automator' );
			$format                 = $this->helpers->optional( $parsed, 'CONTENT_FORMAT' );
			$body['content']        = $content;
			$body['content_format'] = $this->helpers->one_of( '' === $format ? 'text' : $format, Google_Docs_App_Helpers::content_format_options(), $format_label );
		}

		if ( '' !== $folder ) {
			$body['folder_id'] = $folder;
		}

		return $body;
	}

	/**
	 * The token values: the new document.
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
