<?php
/**
 * Create a Google Slides presentation
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Slides_Create_Presentation
 *
 * `POST /v3/google-slides/create-presentation`: a new presentation with one
 * title slide, as Google makes it.
 *
 * @property Google_Slides_App_Helpers $helpers
 * @property Google_Slides_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Create_Presentation extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_SLIDES' );
		$this->set_action_code( 'GOOGLE_SLIDES_CREATE_PRESENTATION' );
		$this->set_action_meta( 'TITLE' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Presentation title */
				esc_html_x( 'Create {{a presentation:%1$s}}', 'Google Slides', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Create {{a presentation}}', 'Google Slides', 'uncanny-automator' ) );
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
				'label'           => esc_html_x( 'Presentation title', 'Google Slides', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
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
		return Google_Slides_Presentation_Tokens::define();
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
		$result = $this->api->write( 'create_presentation', $this->request_body( $parsed ), $action_data );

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
		$label  = esc_html_x( 'Presentation title', 'Google Slides', 'uncanny-automator' );
		$body   = array(
			'title' => $this->helpers->within( $this->helpers->required( $parsed, $this->get_action_meta(), $label ), Google_Slides_App_Helpers::MAX_NAME_LENGTH, $label ),
		);
		$folder = $this->helpers->destination_folder( $parsed, 'FOLDER' );

		if ( '' !== $folder ) {
			$body['folder_id'] = $folder;
		}

		return $body;
	}

	/**
	 * The token values: the new presentation.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return Google_Slides_Presentation_Tokens::hydrate( $data );
	}
}
