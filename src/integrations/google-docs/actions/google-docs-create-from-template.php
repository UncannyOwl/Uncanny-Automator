<?php
/**
 * Create a document from a template in Google Docs
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Docs_Create_From_Template
 *
 * `POST /v3/google-docs/create-from-template`: Drive copies the template, then
 * every `{{placeholder}}` in every tab, header and footer is replaced with its
 * value. A placeholder the template doesn't have is not a failure: its name
 * goes to the `PLACEHOLDERS_NOT_FOUND` token.
 *
 * @property Google_Docs_App_Helpers $helpers
 * @property Google_Docs_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Create_From_Template extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DOCS' );
		$this->set_action_code( 'GOOGLE_DOCS_CREATE_FROM_TEMPLATE' );
		$this->set_action_meta( 'TEMPLATE' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Template */
				esc_html_x( 'Create a document from {{a template:%1$s}}', 'Google Docs', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Create a document from {{a template}}', 'Google Docs', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_document_option_config( $this->get_action_meta(), esc_html_x( 'Template', 'Google Docs', 'uncanny-automator' ) ),
			array(
				'option_code'     => 'DOCUMENT_TITLE',
				'label'           => esc_html_x( 'Title', 'Google Docs', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Leave empty for Google\'s "Copy of" title.', 'Google Docs', 'uncanny-automator' ),
			),
			$this->helpers->get_folder_option_config(),
			array(
				'option_code'       => 'PLACEHOLDERS',
				'input_type'        => 'repeater',
				'relevant_tokens'   => array(),
				'label'             => esc_html_x( 'Placeholders', 'Google Docs', 'uncanny-automator' ),
				'description'       => esc_html_x( 'Each {{placeholder}} in the template and its text. An empty value removes it.', 'Google Docs', 'uncanny-automator' ),
				'required'          => false,
				'add_row_button'    => esc_html_x( 'Add placeholder', 'Google Docs', 'uncanny-automator' ),
				'remove_row_button' => esc_html_x( 'Remove placeholder', 'Google Docs', 'uncanny-automator' ),
				'fields'            => array(
					array(
						'option_code' => 'PLACEHOLDER_NAME',
						'label'       => esc_html_x( 'Placeholder', 'Google Docs', 'uncanny-automator' ),
						'input_type'  => 'text',
						'required'    => true,
						'options'     => array(),
					),
					array(
						'option_code'     => 'PLACEHOLDER_VALUE',
						'label'           => esc_html_x( 'Value', 'Google Docs', 'uncanny-automator' ),
						'input_type'      => 'text',
						'supports_tokens' => true,
						'options'         => array(),
					),
				),
				'remote_data'       => $this->helpers->remote_data_with_mapping_column(
					$this->helpers->remote_data_parent_config( 'placeholders_strict', array( $this->get_action_meta() ) ),
					'PLACEHOLDER_NAME'
				),
			),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array_merge(
			Google_Docs_Document_Tokens::define_document(),
			array(
				'PLACEHOLDERS_NOT_FOUND' => array(
					'name' => esc_html_x( 'Placeholders not found', 'Google Docs', 'uncanny-automator' ),
					'type' => 'text',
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
		$result = $this->api->write( 'create_from_template', $this->request_body( $parsed ), $action_data );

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
	 * The route's fields: the template, its title and folder when given, and
	 * each placeholder's value.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When the template is empty or there are too many placeholders.
	 */
	protected function request_body( array $parsed ) {
		$body         = array(
			'template_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Template', 'Google Docs', 'uncanny-automator' ) ),
		);
		$title        = $this->helpers->optional( $parsed, 'DOCUMENT_TITLE' );
		$folder       = $this->helpers->destination_folder( $parsed, 'FOLDER' );
		$replacements = $this->replacements( $parsed );

		if ( '' !== $title ) {
			$body['title'] = $title;
		}

		if ( '' !== $folder ) {
			$body['folder_id'] = $folder;
		}

		if ( array() !== $replacements ) {
			$body['replacements'] = $replacements;
		}

		return $body;
	}

	/**
	 * The repeater's rows as `name => value`; a row with no name is skipped.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array<string, string>
	 * @throws Action_Error_Exception When there are more placeholders than one fill takes.
	 */
	private function replacements( array $parsed ) {
		$rows = $parsed['PLACEHOLDERS'] ?? array();
		$rows = is_string( $rows ) ? json_decode( $rows, true ) : $rows;

		$replacements = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$name = is_array( $row ) && is_scalar( $row['PLACEHOLDER_NAME'] ?? null ) ? trim( (string) $row['PLACEHOLDER_NAME'] ) : '';

			if ( '' === $name ) {
				continue;
			}

			$replacements[ $name ] = is_scalar( $row['PLACEHOLDER_VALUE'] ?? null ) ? (string) $row['PLACEHOLDER_VALUE'] : '';
		}

		if ( count( $replacements ) > Google_Docs_App_Helpers::MAX_PLACEHOLDERS ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %d: the most placeholders one template takes */
					esc_html_x( 'A template can fill at most %d placeholders.', 'Google Docs', 'uncanny-automator' ),
					(int) Google_Docs_App_Helpers::MAX_PLACEHOLDERS
				)
			);
		}

		return $replacements;
	}

	/**
	 * The token values: the new document, and the placeholders the template
	 * didn't have, comma-separated.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		$not_found = array();

		foreach ( (array) ( $data['replaced'] ?? array() ) as $replaced ) {
			if ( is_array( $replaced ) && 0 === (int) ( $replaced['occurrences'] ?? 0 ) && is_scalar( $replaced['placeholder'] ?? null ) ) {
				$not_found[] = (string) $replaced['placeholder'];
			}
		}

		return array_merge(
			Google_Docs_Document_Tokens::hydrate_document( $data ),
			array(
				'PLACEHOLDERS_NOT_FOUND' => implode( ', ', $not_found ),
			)
		);
	}
}
