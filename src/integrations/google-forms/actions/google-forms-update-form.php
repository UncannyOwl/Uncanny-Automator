<?php
/**
 * Update the title or description of a form in Google Forms
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Forms_Update_Form
 *
 * `POST /v3/google-forms/update-form`: the title responders see, the
 * description, or both; a field left empty is kept. The route is idempotent.
 *
 * @property Google_Forms_App_Helpers $helpers
 * @property Google_Forms_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Update_Form extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_FORMS' );
		$this->set_action_code( 'GOOGLE_FORMS_UPDATE_FORM' );
		$this->set_action_meta( 'FORM' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		// Text goes to Google as typed: the runner's paragraph tags would show in the form.
		$this->set_wpautop( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Form */
				esc_html_x( 'Update the title or description of {{a form:%1$s}}', 'Google Forms', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Update the title or description of {{a form}}', 'Google Forms', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_form_option_config( $this->get_action_meta() ),
			array(
				'option_code'     => 'FORM_TITLE',
				'label'           => esc_html_x( 'Title', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Leave empty to keep the title.', 'Google Forms', 'uncanny-automator' ),
			),
			array(
				'option_code'     => 'FORM_DESCRIPTION',
				'label'           => esc_html_x( 'Description', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'textarea',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Leave empty to keep the description.', 'Google Forms', 'uncanny-automator' ),
			),
			array(
				'option_code'   => 'CLEAR_DESCRIPTION',
				'label'         => esc_html_x( 'Clear the description', 'Google Forms', 'uncanny-automator' ),
				'input_type'    => 'checkbox',
				'is_toggle'     => true,
				'required'      => false,
				'default_value' => false,
			),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return Google_Forms_Form_Tokens::define();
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
		$result = $this->api->write( 'update_form', $this->request_body( $parsed ), $action_data );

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
	 * The route's fields: only what changes. "Clear the description" sends an
	 * empty one, which clears it.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When nothing changes, or a field breaks a rule.
	 */
	protected function request_body( array $parsed ) {
		$title       = $this->helpers->within( $this->helpers->optional( $parsed, 'FORM_TITLE' ), Google_Forms_App_Helpers::MAX_TITLE_LENGTH, esc_html_x( 'Title', 'Google Forms', 'uncanny-automator' ) );
		$description = $this->helpers->within( $this->helpers->optional( $parsed, 'FORM_DESCRIPTION' ), Google_Forms_App_Helpers::MAX_DESCRIPTION_LENGTH, esc_html_x( 'Description', 'Google Forms', 'uncanny-automator' ) );
		$clear       = $this->helpers->checked( $parsed, 'CLEAR_DESCRIPTION' );

		$body = array(
			'form_id' => $this->helpers->within( $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ), Google_Forms_App_Helpers::MAX_FORM_ID_LENGTH, esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ),
		);

		if ( '' !== $title ) {
			$body['title'] = $title;
		}

		if ( $clear ) {
			$body['description'] = '';
		} elseif ( '' !== $description ) {
			$body['description'] = $description;
		}

		if ( 1 === count( $body ) ) {
			throw Action_Error_Exception::validation_failed(
				esc_html_x( 'Give a title or a description, or turn on "Clear the description".', 'Google Forms', 'uncanny-automator' )
			);
		}

		return $body;
	}

	/**
	 * The token values: the form after the change.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return Google_Forms_Form_Tokens::hydrate( $data );
	}
}
