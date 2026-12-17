<?php
/**
 * Update a question in a form in Google Forms
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Forms_Update_Question
 *
 * `POST /v3/google-forms/update-question`: a question's title, description,
 * whether it is required, its choices and its "Other" choice; whatever is
 * left as it is stays. New choices replace the old ones, and a choice whose
 * label is kept keeps its section and image. The route is idempotent.
 *
 * @property Google_Forms_App_Helpers $helpers
 * @property Google_Forms_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Update_Question extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_FORMS' );
		$this->set_action_code( 'GOOGLE_FORMS_UPDATE_QUESTION' );
		$this->set_action_meta( 'QUESTION' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		// Text goes to Google as typed: the runner's paragraph tags would show in the form.
		$this->set_wpautop( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Question 2: Form */
				esc_html_x( 'Update {{a question:%1$s}} in {{a form:%2$s}}', 'Google Forms', 'uncanny-automator' ),
				$this->get_action_meta(),
				'FORM:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Update {{a question}} in {{a form}}', 'Google Forms', 'uncanny-automator' ) );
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
			array(
				'option_code'     => 'QUESTION_TITLE',
				'label'           => esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Leave empty to keep the question.', 'Google Forms', 'uncanny-automator' ),
			),
			array(
				'option_code'     => 'QUESTION_DESCRIPTION',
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
			array(
				'option_code'   => 'QUESTION_REQUIRED',
				'label'         => esc_html_x( 'Required', 'Google Forms', 'uncanny-automator' ),
				'input_type'    => 'select',
				'required'      => true,
				'default_value' => Google_Forms_App_Helpers::LEAVE,
				'options'       => Google_Forms_App_Helpers::leave_or(
					array(
						'required' => esc_html_x( 'Required', 'Google Forms', 'uncanny-automator' ),
						'optional' => esc_html_x( 'Optional', 'Google Forms', 'uncanny-automator' ),
					)
				),
			),
			array(
				'option_code'     => 'QUESTION_CHOICES',
				'label'           => esc_html_x( 'Choices', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'textarea',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( "One choice per line. Leave empty to keep them. Keeping a choice's label keeps its section and image.", 'Google Forms', 'uncanny-automator' ),
			),
			array(
				'option_code'   => 'ALLOWS_OTHER',
				'label'         => esc_html_x( 'Other choice', 'Google Forms', 'uncanny-automator' ),
				'input_type'    => 'select',
				'required'      => true,
				'default_value' => Google_Forms_App_Helpers::LEAVE,
				'options'       => Google_Forms_App_Helpers::leave_or(
					array(
						'add'    => esc_html_x( 'Add', 'Google Forms', 'uncanny-automator' ),
						'remove' => esc_html_x( 'Remove', 'Google Forms', 'uncanny-automator' ),
					)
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
		return array(
			'FORM_ID'               => array(
				'name' => esc_html_x( 'Form ID', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_ID'           => array(
				'name' => esc_html_x( 'Question ID', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_TITLE'        => array(
				'name' => esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_TYPE'         => array(
				'name' => esc_html_x( 'Question type', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_REQUIRED'     => array(
				'name' => esc_html_x( 'Question is required', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_CHOICES'      => array(
				'name' => esc_html_x( 'Question choices', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_ALLOWS_OTHER' => array(
				'name' => esc_html_x( 'Question has an "Other" choice', 'Google Forms', 'uncanny-automator' ),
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
		$result = $this->api->write( 'update_question', $this->request_body( $parsed ), $action_data );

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
	 * The route's fields: only what changes.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When nothing changes, or a field breaks a rule.
	 */
	protected function request_body( array $parsed ) {
		$body = array(
			'form_id'     => $this->helpers->within( $this->helpers->required( $parsed, 'FORM', esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ), Google_Forms_App_Helpers::MAX_FORM_ID_LENGTH, esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ),
			'question_id' => $this->helpers->within( $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ) ), Google_Forms_App_Helpers::MAX_QUESTION_ID_LENGTH, esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ) ),
		);

		$changes = $this->changes( $parsed );

		if ( array() === $changes ) {
			throw Action_Error_Exception::validation_failed(
				esc_html_x( 'Choose at least one thing to change.', 'Google Forms', 'uncanny-automator' )
			);
		}

		return array_merge( $body, $changes );
	}

	/**
	 * What the step changes: each field not left as it is.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a field breaks a rule.
	 */
	private function changes( array $parsed ) {
		$changes = array();

		$title = $this->helpers->within( $this->helpers->optional( $parsed, 'QUESTION_TITLE' ), Google_Forms_App_Helpers::MAX_TITLE_LENGTH, esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ) );

		if ( '' !== $title ) {
			$changes['title'] = $title;
		}

		$description = $this->helpers->within( $this->helpers->optional( $parsed, 'QUESTION_DESCRIPTION' ), Google_Forms_App_Helpers::MAX_DESCRIPTION_LENGTH, esc_html_x( 'Description', 'Google Forms', 'uncanny-automator' ) );

		if ( $this->helpers->checked( $parsed, 'CLEAR_DESCRIPTION' ) ) {
			$changes['description'] = '';
		} elseif ( '' !== $description ) {
			$changes['description'] = $description;
		}

		$required = $this->choice( $parsed, 'QUESTION_REQUIRED', array( 'required', 'optional' ), esc_html_x( 'Required', 'Google Forms', 'uncanny-automator' ) );

		if ( Google_Forms_App_Helpers::LEAVE !== $required ) {
			$changes['required'] = 'required' === $required;
		}

		$choices = $this->helpers->choices( (string) ( $parsed['QUESTION_CHOICES'] ?? '' ) );

		if ( array() !== $choices ) {
			$changes['choices'] = $choices;
		}

		$other = $this->choice( $parsed, 'ALLOWS_OTHER', array( 'add', 'remove' ), esc_html_x( 'Other choice', 'Google Forms', 'uncanny-automator' ) );

		if ( Google_Forms_App_Helpers::LEAVE !== $other ) {
			$changes['allows_other'] = 'add' === $other;
		}

		return $changes;
	}

	/**
	 * A "Leave as it is" select's value: leave, or one of `$values`.
	 *
	 * @param array    $parsed The parsed field values.
	 * @param string   $code   The option code.
	 * @param string[] $values The values after "Leave as it is".
	 * @param string   $label  The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When it is none of them.
	 */
	private function choice( array $parsed, $code, array $values, $label ) {
		$value = trim( (string) ( $parsed[ $code ] ?? '' ) );

		return $this->helpers->one_of( '' === $value ? Google_Forms_App_Helpers::LEAVE : $value, Google_Forms_App_Helpers::leave_or( array_fill_keys( $values, '' ) ), $label );
	}

	/**
	 * The token values: the question after the change; '' when the answer
	 * carries no question.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		$question = is_array( $data['question'] ?? null ) ? $data['question'] : null;
		$choices  = is_array( $question['choices'] ?? null ) ? array_filter( $question['choices'], 'is_scalar' ) : array();

		return array(
			'FORM_ID'               => Google_Forms_Form_Tokens::text( $data, 'form_id' ),
			'QUESTION_ID'           => null === $question ? '' : Google_Forms_Form_Tokens::text( $question, 'question_id' ),
			'QUESTION_TITLE'        => null === $question ? '' : Google_Forms_Form_Tokens::text( $question, 'title' ),
			'QUESTION_TYPE'         => null === $question ? '' : Google_Forms_Form_Tokens::text( $question, 'type' ),
			'QUESTION_REQUIRED'     => null === $question ? '' : Google_Forms_App_Helpers::yes_no( $question['required'] ?? false ),
			'QUESTION_CHOICES'      => implode( ', ', array_map( 'strval', $choices ) ),
			'QUESTION_ALLOWS_OTHER' => null === $question ? '' : Google_Forms_App_Helpers::yes_no( $question['allows_other'] ?? false ),
		);
	}
}
