<?php
/**
 * Replace text in a document in Google Docs
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Literal_Placeholders;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Docs_Replace_Text
 *
 * `POST /v3/google-docs/replace-text`: every match of the literal text (not a
 * pattern) in every tab, or in the chosen one. Nothing found is not a
 * failure: the step answers 0 changed.
 *
 * @property Google_Docs_App_Helpers $helpers
 * @property Google_Docs_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Replace_Text extends App_Action {

	use Google_Literal_Placeholders;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DOCS' );
		$this->set_action_code( 'GOOGLE_DOCS_REPLACE_TEXT' );
		$this->set_action_meta( 'DOCUMENT' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Document */
				esc_html_x( 'Replace text in {{a document:%1$s}}', 'Google Docs', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Replace text in {{a document}}', 'Google Docs', 'uncanny-automator' ) );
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
				'option_code'     => 'FIND',
				'label'           => esc_html_x( 'Find', 'Google Docs', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'The exact text to find, not a pattern.', 'Google Docs', 'uncanny-automator' ),
			),
			array(
				'option_code'     => 'REPLACE',
				'label'           => esc_html_x( 'Replace with', 'Google Docs', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Leave empty to delete what is found.', 'Google Docs', 'uncanny-automator' ),
			),
			array(
				'option_code'   => 'MATCH_CASE',
				'label'         => esc_html_x( 'Match case', 'Google Docs', 'uncanny-automator' ),
				'input_type'    => 'checkbox',
				'is_toggle'     => true,
				'required'      => false,
				'default_value' => true,
			),
			$this->helpers->get_tab_option_config( true ),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array_merge(
			Google_Docs_Document_Tokens::define_document( false ),
			array(
				'OCCURRENCES_CHANGED' => array(
					'name' => esc_html_x( 'Occurrences changed', 'Google Docs', 'uncanny-automator' ),
					'type' => 'int',
				),
			)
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
		$result = $this->api->write( 'replace_text', $this->request_body( $parsed ), $action_data );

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
	 * The route's fields: `replace` is always sent, '' to delete, and no tab
	 * for "All tabs".
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When the document or the text to find is empty.
	 */
	protected function request_body( array $parsed ) {
		$body = array(
			'document_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Document', 'Google Docs', 'uncanny-automator' ) ),
			'find'        => $this->helpers->required_text( $parsed, 'FIND', esc_html_x( 'Find', 'Google Docs', 'uncanny-automator' ) ),
			'replace'     => $this->helpers->text( $parsed, 'REPLACE' ),
			'match_case'  => $this->helpers->checked( $parsed, 'MATCH_CASE', true ),
		);
		$tab  = $this->helpers->tab( $parsed );

		if ( null !== $tab ) {
			$body['tab_id'] = $tab;
		}

		return $body;
	}

	/**
	 * The token values: the document and how many matches changed.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array_merge(
			Google_Docs_Document_Tokens::hydrate_document( $data, false ),
			array(
				'OCCURRENCES_CHANGED' => (int) ( $data['occurrences_changed'] ?? 0 ),
			)
		);
	}
}
