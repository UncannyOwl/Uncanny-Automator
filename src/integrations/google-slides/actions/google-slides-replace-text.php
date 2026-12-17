<?php
/**
 * Replace text in a Google Slides presentation
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Literal_Placeholders;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Slides_Replace_Text
 *
 * `POST /v3/google-slides/replace-text`: every pair in one batch, on every
 * slide or on one. A repeat of a run that landed finds nothing left to replace.
 *
 * @property Google_Slides_App_Helpers $helpers
 * @property Google_Slides_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Replace_Text extends App_Action {

	use Google_Literal_Placeholders;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_SLIDES' );
		$this->set_action_code( 'GOOGLE_SLIDES_REPLACE_TEXT' );
		$this->set_action_meta( 'PRESENTATION' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Presentation */
				esc_html_x( 'Replace text in {{a presentation:%1$s}}', 'Google Slides', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Replace text in {{a presentation}}', 'Google Slides', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		$replacements                       = $this->helpers->get_placeholders_option_config( 'REPLACEMENTS', esc_html_x( 'Text to replace', 'Google Slides', 'uncanny-automator' ), $this->get_action_meta(), false, true );
		$replacements['fields'][0]['label'] = esc_html_x( 'Find', 'Google Slides', 'uncanny-automator' );
		$replacements['add_row_button']     = esc_html_x( 'Add text to replace', 'Google Slides', 'uncanny-automator' );
		$replacements['description']        = esc_html_x( 'An empty value removes the text it finds.', 'Google Slides', 'uncanny-automator' );

		return array(
			$this->helpers->get_presentation_option_config( $this->get_action_meta(), esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ) ),
			$replacements,
			$this->helpers->get_match_case_option_config(),
			$this->helpers->get_slide_option_config( false ),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'PRESENTATION_ID'     => array(
				'name' => esc_html_x( 'Presentation ID', 'Google Slides', 'uncanny-automator' ),
				'type' => 'text',
			),
			'OCCURRENCES_CHANGED' => array(
				'name' => esc_html_x( 'Occurrences replaced', 'Google Slides', 'uncanny-automator' ),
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
	 * The route's fields.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a field breaks a rule.
	 */
	protected function request_body( array $parsed ) {
		$label        = esc_html_x( 'Text to replace', 'Google Slides', 'uncanny-automator' );
		$presentation = $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ) );
		$replacements = $this->helpers->placeholder_pairs( $parsed, 'REPLACEMENTS', 'REPLACE', 'replace', Google_Slides_App_Helpers::MAX_TEXT_REPLACEMENTS, $label );

		if ( empty( $replacements ) ) {
			throw Action_Error_Exception::validation_failed(
				esc_html_x( 'Add at least one text to find.', 'Google Slides', 'uncanny-automator' )
			);
		}

		$body  = array(
			'presentation_id' => $presentation,
			'replacements'    => $replacements,
			'match_case'      => $this->helpers->checked( $parsed, 'MATCH_CASE', true ),
		);
		$slide = $this->helpers->optional( $parsed, 'SLIDE' );

		if ( '' !== $slide ) {
			$body['slide_id'] = $slide;
		}

		return $body;
	}

	/**
	 * The token values: the presentation, and how many times the text was
	 * replaced.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'PRESENTATION_ID'     => (string) ( $data['presentation_id'] ?? '' ),
			'OCCURRENCES_CHANGED' => (int) ( $data['occurrences_changed'] ?? 0 ),
		);
	}
}
