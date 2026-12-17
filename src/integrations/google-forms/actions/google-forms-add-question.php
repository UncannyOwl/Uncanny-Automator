<?php
/**
 * Add a question to a form in Google Forms
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Forms_Add_Question
 *
 * `POST /v3/google-forms/add-question`: one question of one of the eight types
 * a recipe can add, at a position or at the end. Each run adds a question, so
 * a re-run adds a second one.
 *
 * @property Google_Forms_App_Helpers $helpers
 * @property Google_Forms_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Add_Question extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_FORMS' );
		$this->set_action_code( 'GOOGLE_FORMS_ADD_QUESTION' );
		$this->set_action_meta( 'FORM' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		// Text goes to Google as typed: the runner's paragraph tags would show in the form.
		$this->set_wpautop( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Form */
				esc_html_x( 'Add a question to {{a form:%1$s}}', 'Google Forms', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Add a question to {{a form}}', 'Google Forms', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		$scale_highs = array();

		foreach ( range( 2, 10 ) as $high ) {
			$scale_highs[] = array(
				'text'  => (string) $high,
				'value' => (string) $high,
			);
		}

		return array(
			$this->helpers->get_form_option_config( $this->get_action_meta() ),
			array(
				'option_code'     => 'QUESTION_TITLE',
				'label'           => esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
			),
			array(
				'option_code'           => 'QUESTION_TYPE',
				'label'                 => esc_html_x( 'Question type', 'Google Forms', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => true,
				'options'               => Google_Forms_App_Helpers::question_type_options(),
				'supports_custom_value' => true,
				'supports_tokens'       => true,
			),
			array(
				'option_code'     => 'QUESTION_DESCRIPTION',
				'label'           => esc_html_x( 'Description', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'textarea',
				'required'        => false,
				'supports_tokens' => true,
			),
			self::checkbox( 'QUESTION_REQUIRED', esc_html_x( 'Required', 'Google Forms', 'uncanny-automator' ) ),
			array(
				'option_code'        => 'QUESTION_CHOICES',
				'label'              => esc_html_x( 'Choices', 'Google Forms', 'uncanny-automator' ),
				'input_type'         => 'textarea',
				'required'           => false,
				'supports_tokens'    => true,
				'description'        => esc_html_x( 'One choice per line. Required for Multiple choice, Checkboxes and Dropdown.', 'Google Forms', 'uncanny-automator' ),
				'dynamic_visibility' => self::shown_for( Google_Forms_App_Helpers::CHOICE_TYPES ),
			),
			array_merge(
				self::checkbox( 'ALLOWS_OTHER', esc_html_x( 'Add an "Other" choice', 'Google Forms', 'uncanny-automator' ) ),
				array( 'dynamic_visibility' => self::shown_for( Google_Forms_App_Helpers::OTHER_TYPES ) )
			),
			array(
				'option_code'        => 'SCALE_LOW',
				'label'              => esc_html_x( 'Scale starts at', 'Google Forms', 'uncanny-automator' ),
				'input_type'         => 'select',
				'required'           => false,
				'default_value'      => '1',
				'options'            => array(
					array(
						'text'  => '0',
						'value' => '0',
					),
					array(
						'text'  => '1',
						'value' => '1',
					),
				),
				'dynamic_visibility' => self::shown_for( array( 'scale' ) ),
			),
			array(
				'option_code'        => 'SCALE_HIGH',
				'label'              => esc_html_x( 'Scale ends at', 'Google Forms', 'uncanny-automator' ),
				'input_type'         => 'select',
				'required'           => false,
				'default_value'      => '5',
				'options'            => $scale_highs,
				'dynamic_visibility' => self::shown_for( array( 'scale' ) ),
			),
			array(
				'option_code'        => 'SCALE_LOW_LABEL',
				'label'              => esc_html_x( 'Label for the low end', 'Google Forms', 'uncanny-automator' ),
				'input_type'         => 'text',
				'required'           => false,
				'supports_tokens'    => true,
				'dynamic_visibility' => self::shown_for( array( 'scale' ) ),
			),
			array(
				'option_code'        => 'SCALE_HIGH_LABEL',
				'label'              => esc_html_x( 'Label for the high end', 'Google Forms', 'uncanny-automator' ),
				'input_type'         => 'text',
				'required'           => false,
				'supports_tokens'    => true,
				'dynamic_visibility' => self::shown_for( array( 'scale' ) ),
			),
			array_merge(
				self::checkbox( 'INCLUDE_YEAR', esc_html_x( 'Include the year', 'Google Forms', 'uncanny-automator' ) ),
				array( 'dynamic_visibility' => self::shown_for( array( 'date' ) ) )
			),
			array_merge(
				self::checkbox( 'INCLUDE_TIME', esc_html_x( 'Include the time', 'Google Forms', 'uncanny-automator' ) ),
				array( 'dynamic_visibility' => self::shown_for( array( 'date' ) ) )
			),
			array_merge(
				self::checkbox( 'DURATION', esc_html_x( 'Elapsed time instead of a time of day', 'Google Forms', 'uncanny-automator' ) ),
				array( 'dynamic_visibility' => self::shown_for( array( 'time' ) ) )
			),
			array(
				'option_code'     => 'POSITION',
				'label'           => esc_html_x( 'Position', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'int',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( '0 is the first item. Leave empty to add the question at the end.', 'Google Forms', 'uncanny-automator' ),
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
			'FORM_ID'           => array(
				'name' => esc_html_x( 'Form ID', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_ID'       => array(
				'name' => esc_html_x( 'Question ID', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_ITEM_ID'  => array(
				'name' => esc_html_x( 'Question item ID', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_TITLE'    => array(
				'name' => esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_TYPE'     => array(
				'name' => esc_html_x( 'Question type', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'QUESTION_POSITION' => array(
				'name' => esc_html_x( 'Question position', 'Google Forms', 'uncanny-automator' ),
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
		$result = $this->api->write( 'add_question', $this->request_body( $parsed ), $action_data );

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
	 * The route's fields: each type's own settings, and only those.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a field breaks a rule.
	 */
	protected function request_body( array $parsed ) {
		$type = $this->helpers->one_of(
			trim( (string) ( $parsed['QUESTION_TYPE'] ?? '' ) ),
			Google_Forms_App_Helpers::question_type_options(),
			esc_html_x( 'Question type', 'Google Forms', 'uncanny-automator' )
		);

		$body = array(
			'form_id' => $this->helpers->within( $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ), Google_Forms_App_Helpers::MAX_FORM_ID_LENGTH, esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ),
			'title'   => $this->helpers->within( $this->helpers->required( $parsed, 'QUESTION_TITLE', esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ) ), Google_Forms_App_Helpers::MAX_TITLE_LENGTH, esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ) ),
			'type'    => $type,
		);

		$description = $this->helpers->within( $this->helpers->optional( $parsed, 'QUESTION_DESCRIPTION' ), Google_Forms_App_Helpers::MAX_DESCRIPTION_LENGTH, esc_html_x( 'Description', 'Google Forms', 'uncanny-automator' ) );

		if ( '' !== $description ) {
			$body['description'] = $description;
		}

		if ( $this->helpers->checked( $parsed, 'QUESTION_REQUIRED' ) ) {
			$body['required'] = true;
		}

		$position = $this->position( $parsed );

		if ( null !== $position ) {
			$body['position'] = $position;
		}

		return array_merge( $body, $this->type_settings( $type, $parsed ) );
	}

	/**
	 * The settings only one type takes: choices, "Other", the scale, the date
	 * and the time.
	 *
	 * @param string $type   The question type.
	 * @param array  $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a choice question has no choices, or a choice breaks a rule.
	 */
	private function type_settings( $type, array $parsed ) {
		$settings = array();

		if ( in_array( $type, Google_Forms_App_Helpers::CHOICE_TYPES, true ) ) {
			$settings['choices'] = $this->helpers->choices( (string) ( $parsed['QUESTION_CHOICES'] ?? '' ) );

			if ( array() === $settings['choices'] ) {
				throw Action_Error_Exception::validation_failed(
					esc_html_x( 'A Multiple choice, Checkboxes or Dropdown question needs at least one choice.', 'Google Forms', 'uncanny-automator' )
				);
			}
		}

		if ( in_array( $type, Google_Forms_App_Helpers::OTHER_TYPES, true ) && $this->helpers->checked( $parsed, 'ALLOWS_OTHER' ) ) {
			$settings['allows_other'] = true;
		}

		if ( 'scale' === $type ) {
			$settings = array_merge( $settings, $this->scale( $parsed ) );
		}

		if ( 'date' === $type ) {
			$settings = array_merge(
				$settings,
				$this->flags(
					$parsed,
					array(
						'INCLUDE_YEAR' => 'include_year',
						'INCLUDE_TIME' => 'include_time',
					)
				)
			);
		}

		if ( 'time' === $type ) {
			$settings = array_merge( $settings, $this->flags( $parsed, array( 'DURATION' => 'duration' ) ) );
		}

		return $settings;
	}

	/**
	 * A linear scale's ends and labels: it starts at 0 or 1 and ends at 2 to 10.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When an end is out of bounds, or a label is too long.
	 */
	private function scale( array $parsed ) {
		$low  = trim( (string) ( $parsed['SCALE_LOW'] ?? '' ) );
		$high = trim( (string) ( $parsed['SCALE_HIGH'] ?? '' ) );
		$low  = '' === $low ? '1' : $low;
		$high = '' === $high ? '5' : $high;

		if ( ! in_array( $low, array( '0', '1' ), true ) || ! ctype_digit( $high ) || (int) $high < 2 || (int) $high > 10 ) {
			throw Action_Error_Exception::validation_failed(
				esc_html_x( 'A linear scale starts at 0 or 1 and ends at 2 to 10.', 'Google Forms', 'uncanny-automator' )
			);
		}

		$scale = array(
			'scale_low'  => (int) $low,
			'scale_high' => (int) $high,
		);

		$labels = array(
			'scale_low_label'  => $this->helpers->within( $this->helpers->optional( $parsed, 'SCALE_LOW_LABEL' ), Google_Forms_App_Helpers::MAX_TITLE_LENGTH, esc_html_x( 'Label for the low end', 'Google Forms', 'uncanny-automator' ) ),
			'scale_high_label' => $this->helpers->within( $this->helpers->optional( $parsed, 'SCALE_HIGH_LABEL' ), Google_Forms_App_Helpers::MAX_TITLE_LENGTH, esc_html_x( 'Label for the high end', 'Google Forms', 'uncanny-automator' ) ),
		);

		return array_merge( $scale, array_filter( $labels, 'strlen' ) );
	}

	/**
	 * The checkboxes that are on, as the route's `true` flags.
	 *
	 * @param array $parsed The parsed field values.
	 * @param array $flags  Option code => request field.
	 *
	 * @return array
	 */
	private function flags( array $parsed, array $flags ) {
		$on = array();

		foreach ( $flags as $code => $field ) {
			if ( $this->helpers->checked( $parsed, $code ) ) {
				$on[ $field ] = true;
			}
		}

		return $on;
	}

	/**
	 * The item index to insert at, or null for the end.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return int|null
	 * @throws Action_Error_Exception When it is not a whole number of 0 or more.
	 */
	private function position( array $parsed ) {
		$position = trim( (string) ( $parsed['POSITION'] ?? '' ) );

		if ( '' === $position ) {
			return null;
		}

		if ( ! ctype_digit( $position ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: the value given */
					esc_html_x( 'Position must be a whole number of 0 or more; "%s" is not.', 'Google Forms', 'uncanny-automator' ),
					esc_html( $position )
				)
			);
		}

		return (int) $position;
	}

	/**
	 * A checkbox field, off unless turned on.
	 *
	 * @param string $code  The option code.
	 * @param string $label The label.
	 *
	 * @return array
	 */
	private static function checkbox( $code, $label ) {
		return array(
			'option_code'   => $code,
			'label'         => $label,
			'input_type'    => 'checkbox',
			'is_toggle'     => true,
			'required'      => false,
			'default_value' => false,
		);
	}

	/**
	 * A field shown only when the question type is one of `$types`.
	 *
	 * @param string[] $types The question types.
	 *
	 * @return array
	 */
	private static function shown_for( array $types ) {
		$conditions = array();

		foreach ( $types as $type ) {
			$conditions[] = array(
				'option_code' => 'QUESTION_TYPE',
				'compare'     => '==',
				'value'       => $type,
			);
		}

		return array(
			'default_state'    => 'hidden',
			'visibility_rules' => array(
				array(
					'operator'             => 'OR',
					'rule_conditions'      => $conditions,
					'resulting_visibility' => 'show',
				),
			),
		);
	}

	/**
	 * The token values: the new question.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'FORM_ID'           => Google_Forms_Form_Tokens::text( $data, 'form_id' ),
			'QUESTION_ID'       => Google_Forms_Form_Tokens::text( $data, 'question_id' ),
			'QUESTION_ITEM_ID'  => Google_Forms_Form_Tokens::text( $data, 'item_id' ),
			'QUESTION_TITLE'    => Google_Forms_Form_Tokens::text( $data, 'title' ),
			'QUESTION_TYPE'     => Google_Forms_Form_Tokens::text( $data, 'type' ),
			'QUESTION_POSITION' => isset( $data['position'] ) && is_numeric( $data['position'] ) ? (int) $data['position'] : 0,
		);
	}
}
