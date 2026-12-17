<?php
/**
 * What the Google Forms response triggers share
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

/**
 * What "{{A form}} receives a response" and "A response to {{a form}} is
 * updated" share: the event is a response to the recipe's form
 * (`{ event_type, form_id, response }`, the response in get-response's shape),
 * so both carry the same tokens: the response's, then one for each question of
 * the chosen form, as the trigger's save read them (Google_Forms_Form_Questions).
 * Each trigger's own hook carries only its own event type
 * (Google_Forms_Event_Fanout), so neither reads `event_type` again.
 *
 * @since 8.3.0
 *
 * @property Google_Forms_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 */
trait Google_Forms_Response_Trigger {

	/**
	 * The response's tokens, then one for each question of the chosen form, as
	 * the trigger's save read them; a file upload question adds its files' IDs.
	 *
	 * @param array $trigger Trigger data.
	 * @param array $tokens  Existing tokens.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		$defined = array(
			$this->token( 'RESPONSE_ID', esc_html_x( 'Response ID', 'Google Forms', 'uncanny-automator' ) ),
			$this->token( 'RESPONSE_CREATED_AT', esc_html_x( 'Submitted at', 'Google Forms', 'uncanny-automator' ) ),
			$this->token( 'RESPONSE_LAST_SUBMITTED_AT', esc_html_x( 'Last submitted at', 'Google Forms', 'uncanny-automator' ) ),
			$this->token( 'RESPONDENT_EMAIL', esc_html_x( 'Respondent email', 'Google Forms', 'uncanny-automator' ), 'email' ),
			$this->token( 'RESPONSE_TOTAL_SCORE', esc_html_x( 'Total score', 'Google Forms', 'uncanny-automator' ), 'float' ),
			$this->token( 'FORM_ID', esc_html_x( 'Form ID', 'Google Forms', 'uncanny-automator' ) ),
		);

		foreach ( $this->questions( $trigger ) as $question ) {
			$defined[] = $this->token( 'ANSWER_' . $question['question_id'], $this->question_name( $question ) );

			if ( 'file_upload' === $question['type'] ) {
				$defined[] = $this->token(
					'ANSWER_' . $question['question_id'] . '_FILE_IDS',
					sprintf(
						/* translators: %s: a file upload question */
						esc_html_x( '%s (file IDs)', 'Google Forms', 'uncanny-automator' ),
						$this->question_name( $question )
					)
				);
			}
		}

		return array_merge( $defined, $tokens );
	}

	/**
	 * A response to the recipe's form, delivered on the connection the trigger
	 * watches. An event without its response, or a
	 * recipe without a form, is no match.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event   = $hook_args[0] ?? null;
		$meta    = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$form_id = is_string( $meta[ $this->get_trigger_meta() ] ?? null ) ? $meta[ $this->get_trigger_meta() ] : '';

		return '' !== $form_id
			&& is_array( $event )
			&& is_string( $event['form_id'] ?? null )
			&& $form_id === $event['form_id']
			&& is_array( $event['response'] ?? null )
			&& is_string( $event['response']['response_id'] ?? null )
			&& '' !== $event['response']['response_id']
			&& $this->helpers->delivered_on_trigger_connection( $hook_args[2] ?? null );
	}

	/**
	 * Every token define_tokens() names, '' when the response does not carry
	 * it, and the answer of each question the response holds; times in the
	 * site's date and time format.
	 *
	 * @param array $completed_trigger Completed trigger data.
	 * @param array $hook_args         ( $event, $event_id, $connection_id ).
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event    = is_array( $hook_args[0] ?? null ) ? $hook_args[0] : array();
		$response = is_array( $event['response'] ?? null ) ? $event['response'] : array();
		$answers  = is_array( $response['answers'] ?? null ) ? $response['answers'] : array();

		$tokens = array(
			'RESPONSE_ID'                => $this->text( $response['response_id'] ?? null ),
			'RESPONSE_CREATED_AT'        => $this->helpers->date_time_text( $response['created_at'] ?? null ),
			'RESPONSE_LAST_SUBMITTED_AT' => $this->helpers->date_time_text( $response['last_submitted_at'] ?? null ),
			'RESPONDENT_EMAIL'           => $this->text( $response['respondent_email'] ?? null ),
			'RESPONSE_TOTAL_SCORE'       => $this->score( $response['total_score'] ?? null ),
			'FORM_ID'                    => $this->text( $event['form_id'] ?? null ),
		);

		foreach ( $this->questions( $completed_trigger ) as $question ) {
			$tokens[ 'ANSWER_' . $question['question_id'] ] = '';

			if ( 'file_upload' === $question['type'] ) {
				$tokens[ 'ANSWER_' . $question['question_id'] . '_FILE_IDS' ] = '';
			}
		}

		foreach ( $answers as $question_id => $answer ) {
			if ( ! is_array( $answer ) || ! self::is_token_part( (string) $question_id ) ) {
				continue;
			}

			$tokens[ 'ANSWER_' . $question_id ] = $this->answer_text( $answer );

			$file_ids = $this->file_ids( $answer );
			if ( '' !== $file_ids || isset( $tokens[ 'ANSWER_' . $question_id . '_FILE_IDS' ] ) ) {
				$tokens[ 'ANSWER_' . $question_id . '_FILE_IDS' ] = $file_ids;
			}
		}

		return $this->with_field_tokens( $completed_trigger, $tokens );
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered response
	 * is charged once.
	 *
	 * @param array $trigger   The trigger that is completing.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}

	/**
	 * The questions the trigger's save read for its form, each with a question
	 * id a token can carry.
	 *
	 * @param array $trigger Trigger data.
	 *
	 * @return array<int, array{question_id: string, title: string, type: string, grid_title: string}>
	 */
	private function questions( $trigger ) {
		$meta      = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$questions = array();

		foreach ( ( new Google_Forms_Form_Questions( $this->helpers ) )->stored( $meta ) as $question ) {
			$id = is_string( $question['question_id'] ?? null ) ? $question['question_id'] : '';

			if ( ! self::is_token_part( $id ) ) {
				continue;
			}

			$questions[] = array(
				'question_id' => $id,
				'title'       => is_string( $question['title'] ?? null ) ? $question['title'] : '',
				'type'        => is_string( $question['type'] ?? null ) ? $question['type'] : '',
				'grid_title'  => is_string( $question['grid_title'] ?? null ) ? $question['grid_title'] : '',
			);
		}

		return $questions;
	}

	/**
	 * A question's token name: its title, a grid row's after its grid's, or its
	 * id when it has no title; tags and line breaks taken out.
	 *
	 * @param array $question One question.
	 *
	 * @return string
	 */
	private function question_name( array $question ) {
		$title = sanitize_text_field( $question['title'] );
		$grid  = sanitize_text_field( $question['grid_title'] );

		if ( '' === $title ) {
			return sprintf(
				/* translators: %s: a question's ID */
				esc_html_x( 'Question %s', 'Google Forms', 'uncanny-automator' ),
				$question['question_id']
			);
		}

		if ( '' !== $grid ) {
			return sprintf(
				/* translators: 1: a grid question, 2: one of its rows */
				esc_html_x( '%1$s: %2$s', 'Google Forms', 'uncanny-automator' ),
				$grid,
				$title
			);
		}

		return $title;
	}

	/**
	 * Whether a question id can be part of a token id: a token is parsed by its
	 * colons, so only letters, digits, `_` and `-` are taken.
	 *
	 * @param string $value A question id.
	 *
	 * @return bool
	 */
	private static function is_token_part( $value ) {
		return 1 === preg_match( '/\A[A-Za-z0-9_-]{1,128}\z/', $value );
	}

	/**
	 * One token definition.
	 *
	 * @param string $id   The token id.
	 * @param string $name The token's name.
	 * @param string $type The token's type.
	 *
	 * @return array
	 */
	private function token( $id, $name, $type = 'text' ) {
		return array(
			'tokenId'   => $id,
			'tokenName' => $name,
			'tokenType' => $type,
		);
	}

	/**
	 * An answer as text: its values joined with ", " (a file upload's file
	 * names), as the platform joins them.
	 *
	 * @param array $answer One answer.
	 *
	 * @return string
	 */
	private function answer_text( array $answer ) {
		if ( is_string( $answer['value'] ?? null ) ) {
			return $answer['value'];
		}

		$values = is_array( $answer['values'] ?? null ) ? array_filter( $answer['values'], 'is_string' ) : array();

		return implode( ', ', $values );
	}

	/**
	 * A file upload answer's Drive file IDs, joined with ", "; '' for any other answer.
	 *
	 * @param array $answer One answer.
	 *
	 * @return string
	 */
	private function file_ids( array $answer ) {
		$ids = array();

		foreach ( is_array( $answer['files'] ?? null ) ? $answer['files'] : array() as $file ) {
			if ( is_array( $file ) && is_string( $file['file_id'] ?? null ) && '' !== $file['file_id'] ) {
				$ids[] = $file['file_id'];
			}
		}

		return implode( ', ', $ids );
	}

	/**
	 * A text field of the response; '' when it is not text (null when the form
	 * does not collect it).
	 *
	 * @param mixed $value The field.
	 *
	 * @return string
	 */
	private function text( $value ) {
		return is_string( $value ) ? $value : '';
	}

	/**
	 * A quiz's total score as text, a whole score without decimals; '' when the
	 * form is not a quiz.
	 *
	 * @param mixed $value The score.
	 *
	 * @return string
	 */
	private function score( $value ) {
		if ( ! is_int( $value ) && ! is_float( $value ) ) {
			return '';
		}

		return floor( $value ) === (float) $value ? (string) (int) $value : (string) $value;
	}
}
