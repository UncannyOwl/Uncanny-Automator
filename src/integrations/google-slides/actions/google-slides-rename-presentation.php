<?php
/**
 * Update the title of a Google Slides presentation
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Slides_Rename_Presentation
 *
 * `POST /v3/google-slides/rename-presentation`: the presentation's title in
 * Drive. Running it twice leaves the same title.
 *
 * @property Google_Slides_App_Helpers $helpers
 * @property Google_Slides_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Rename_Presentation extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_SLIDES' );
		$this->set_action_code( 'GOOGLE_SLIDES_RENAME_PRESENTATION' );
		$this->set_action_meta( 'PRESENTATION' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Presentation */
				esc_html_x( 'Update the title of {{a presentation:%1$s}}', 'Google Slides', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Update the title of {{a presentation}}', 'Google Slides', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_presentation_option_config( $this->get_action_meta(), esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ) ),
			array(
				'option_code'     => 'TITLE',
				'label'           => esc_html_x( 'New title', 'Google Slides', 'uncanny-automator' ),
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
		$tokens = Google_Slides_Presentation_Tokens::define();

		return array(
			'PRESENTATION_TITLE' => $tokens['PRESENTATION_TITLE'],
			'PRESENTATION_URL'   => $tokens['PRESENTATION_URL'],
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
		$result = $this->api->write( 'rename_presentation', $this->request_body( $parsed ), $action_data );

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
		$this->helpers->rename_remembered( (string) ( $data['presentation_id'] ?? '' ), (string) ( $data['title'] ?? '' ), $this->executing_connection_id() );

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
		$label = esc_html_x( 'New title', 'Google Slides', 'uncanny-automator' );

		return array(
			'presentation_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ) ),
			'title'           => $this->helpers->within( $this->helpers->required( $parsed, 'TITLE', $label ), Google_Slides_App_Helpers::MAX_NAME_LENGTH, $label ),
		);
	}

	/**
	 * The token values: the presentation's new title and its link.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		$values = Google_Slides_Presentation_Tokens::hydrate( $data );

		return array(
			'PRESENTATION_TITLE' => $values['PRESENTATION_TITLE'],
			'PRESENTATION_URL'   => $values['PRESENTATION_URL'],
		);
	}
}
