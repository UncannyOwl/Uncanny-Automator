<?php
/**
 * Create a Google Slides presentation from a template
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\App_Integrations\Google_Literal_Placeholders;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Slides_Create_From_Template
 *
 * `POST /v3/google-slides/create-from-template`: a copy of the template, its
 * `{{tags}}` filled with text and images. The template itself is never
 * changed, and every run makes another presentation.
 *
 * @property Google_Slides_App_Helpers $helpers
 * @property Google_Slides_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Create_From_Template extends App_Action {

	use Google_Literal_Placeholders;

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_SLIDES' );
		$this->set_action_code( 'GOOGLE_SLIDES_CREATE_FROM_TEMPLATE' );
		$this->set_action_meta( 'TEMPLATE' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Template */
				esc_html_x( 'Create a presentation from {{a template:%1$s}}', 'Google Slides', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Create a presentation from {{a template}}', 'Google Slides', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_presentation_option_config( $this->get_action_meta(), esc_html_x( 'Template', 'Google Slides', 'uncanny-automator' ) ),
			array(
				'option_code'     => 'TITLE',
				'label'           => esc_html_x( 'Presentation title', 'Google Slides', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Leave empty to use Google\'s "Copy of" name.', 'Google Slides', 'uncanny-automator' ),
			),
			$this->helpers->get_folder_option_config(),
			$this->helpers->get_placeholders_option_config( 'TEXT_PLACEHOLDERS', esc_html_x( 'Text placeholders', 'Google Slides', 'uncanny-automator' ), $this->get_action_meta(), false, false ),
			$this->helpers->get_placeholders_option_config( 'IMAGE_PLACEHOLDERS', esc_html_x( 'Image placeholders', 'Google Slides', 'uncanny-automator' ), $this->get_action_meta(), true, false ),
			$this->helpers->get_match_case_option_config(),
			$this->helpers->get_replace_method_option_config(),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array_merge(
			Google_Slides_Presentation_Tokens::define(),
			array(
				'OCCURRENCES_CHANGED' => array(
					'name' => esc_html_x( 'Placeholders replaced', 'Google Slides', 'uncanny-automator' ),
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
		$result = $this->api->write( 'create_from_template', $this->request_body( $parsed ), $action_data );

		if ( $this->deferred( $result ) ) {
			return true;
		}

		return $this->process_job( $result, $parsed, $action_data );
	}

	/**
	 * Finish the step from the platform's answer: the `data` of a plain write, or a background job's completion
	 * envelope, whose answer sits under `data`. The new presentation joins the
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
		$this->helpers->remember_created( Google_Slides_App_Helpers::presentation_entry( $data ), $this->executing_connection_id() );
		$this->log_created(
			array(
				'PRESENTATION_TITLE' => $tokens['PRESENTATION_TITLE'],
				'PRESENTATION_ID'    => $tokens['PRESENTATION_ID'],
				'PRESENTATION_URL'   => $tokens['PRESENTATION_URL'],
			)
		);

		return true;
	}

	/**
	 * The route's fields.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a field breaks a rule.
	 */
	protected function request_body( array $parsed ) {
		$body = array(
			'template_id'    => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Template', 'Google Slides', 'uncanny-automator' ) ),
			'match_case'     => $this->helpers->checked( $parsed, 'MATCH_CASE', true ),
			'replace_method' => $this->helpers->one_of(
				'' !== $this->helpers->optional( $parsed, 'REPLACE_METHOD' ) ? $this->helpers->optional( $parsed, 'REPLACE_METHOD' ) : 'CENTER_INSIDE',
				Google_Slides_App_Helpers::replace_method_options(),
				esc_html_x( 'Image fit', 'Google Slides', 'uncanny-automator' )
			),
		);

		$title  = $this->helpers->optional( $parsed, 'TITLE' );
		$folder = $this->helpers->destination_folder( $parsed, 'FOLDER' );
		$text   = $this->helpers->placeholder_pairs( $parsed, 'TEXT_PLACEHOLDERS', 'REPLACE', 'replace', Google_Slides_App_Helpers::MAX_TEXT_REPLACEMENTS, esc_html_x( 'Text placeholders', 'Google Slides', 'uncanny-automator' ) );
		$images = $this->helpers->placeholder_pairs( $parsed, 'IMAGE_PLACEHOLDERS', 'IMAGE_URL', 'image_url', Google_Slides_App_Helpers::MAX_IMAGE_REPLACEMENTS, esc_html_x( 'Image placeholders', 'Google Slides', 'uncanny-automator' ), true );

		if ( '' !== $title ) {
			$body['title'] = $this->helpers->within( $title, Google_Slides_App_Helpers::MAX_NAME_LENGTH, esc_html_x( 'Presentation title', 'Google Slides', 'uncanny-automator' ) );
		}

		if ( '' !== $folder ) {
			$body['folder_id'] = $folder;
		}

		if ( ! empty( $text ) ) {
			$body['text_replacements'] = $text;
		}

		foreach ( $images as $pair ) {
			$this->helpers->within( $pair['image_url'], Google_Slides_App_Helpers::MAX_IMAGE_URL_LENGTH, esc_html_x( 'Image URL', 'Google Slides', 'uncanny-automator' ) );
		}

		if ( ! empty( $images ) ) {
			$body['image_replacements'] = $images;
		}

		return $body;
	}

	/**
	 * The token values: the new presentation, and how many tags were replaced.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array_merge(
			Google_Slides_Presentation_Tokens::hydrate( $data ),
			array( 'OCCURRENCES_CHANGED' => (int) ( $data['occurrences_changed'] ?? 0 ) )
		);
	}
}
