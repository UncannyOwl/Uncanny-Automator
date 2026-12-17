<?php
/**
 * Delete a question from a form in Google Forms
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Forms_Delete_Question
 *
 * `POST /v3/google-forms/delete-question`. A question that is already gone is
 * a failure: the run deleted nothing, and the log says so.
 *
 * @property Google_Forms_App_Helpers $helpers
 * @property Google_Forms_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Delete_Question extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_FORMS' );
		$this->set_action_code( 'GOOGLE_FORMS_DELETE_QUESTION' );
		$this->set_action_meta( 'QUESTION' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Question 2: Form */
				esc_html_x( 'Delete {{a question:%1$s}} from {{a form:%2$s}}', 'Google Forms', 'uncanny-automator' ),
				$this->get_action_meta(),
				'FORM:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Delete {{a question}} from {{a form}}', 'Google Forms', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_form_option_config( 'FORM' ),
			$this->helpers->get_question_option_config( $this->get_action_meta(), 'FORM' ),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'FORM_ID'     => array(
				'name' => esc_html_x( 'Form ID', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_ID' => array(
				'name' => esc_html_x( 'Question ID', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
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
		$result = $this->api->write( 'delete_question', $this->request_body( $parsed ), $action_data );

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
	 * @throws Action_Error_Exception When a field is empty or too long.
	 */
	protected function request_body( array $parsed ) {
		return array(
			'form_id'     => $this->helpers->within( $this->helpers->required( $parsed, 'FORM', esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ), Google_Forms_App_Helpers::MAX_FORM_ID_LENGTH, esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ),
			'question_id' => $this->helpers->within( $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ) ), Google_Forms_App_Helpers::MAX_QUESTION_ID_LENGTH, esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ) ),
		);
	}

	/**
	 * The token values: the form and the question that was deleted.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'FORM_ID'     => Google_Forms_Form_Tokens::text( $data, 'form_id' ),
			'QUESTION_ID' => Google_Forms_Form_Tokens::text( $data, 'question_id' ),
		);
	}
}
