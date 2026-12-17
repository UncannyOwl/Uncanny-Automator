<?php
/**
 * A form is updated
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Google_Forms_Form_Changed
 *
 * The questions or settings of the recipe's form change. The platform reads
 * each watched form at intervals and delivers `form.changed` when Google's
 * revision and the form's content both moved since its last read
 * (Google_Forms_Event_Fanout); several changes between two reads are one, and
 * a change made before the form was watched never fires. The event carries
 * the form as it is now, in get-form's shape: its tokens are the form answer's
 * (Google_Forms_Form_Tokens) and the questions' titles. An anonymous run: no
 * person is named.
 *
 * @since 8.3.0
 *
 * @property Google_Forms_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 */
class Google_Forms_Form_Changed extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_FORMS_FORM_CHANGED', 'GOOGLE_FORMS' )
			->trigger_meta( 'FORM' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_forms_form_changed', 10, 3 );
	}

	/**
	 * Setup the trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Form field */
				esc_html_x( '{{A form:%1$s}} is updated', 'Google Forms', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( '{{A form}} is updated', 'Google Forms', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_form_trigger_option_config(
				$this->get_trigger_meta(),
				esc_html_x( "Runs when the form's questions or settings change. Changes made before the form is watched don't run this recipe, and several changes between two checks run it once.", 'Google Forms', 'uncanny-automator' )
			),
		);
	}

	/**
	 * The form's tokens: the form answer's, then whether it is a quiz, how it
	 * collects emails, its linked spreadsheet and its questions.
	 *
	 * @param array $trigger Trigger data.
	 * @param array $tokens  Existing tokens.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		$defined = array();

		foreach ( Google_Forms_Form_Tokens::define() as $id => $token ) {
			$defined[] = $this->token( $id, $token['name'], $token['type'] );
		}

		$defined[] = $this->token( 'FORM_IS_QUIZ', esc_html_x( 'Is a quiz', 'Google Forms', 'uncanny-automator' ) );
		$defined[] = $this->token( 'FORM_EMAIL_COLLECTION', esc_html_x( 'Email collection', 'Google Forms', 'uncanny-automator' ) );
		$defined[] = $this->token( 'FORM_LINKED_SHEET_ID', esc_html_x( 'Linked spreadsheet ID', 'Google Forms', 'uncanny-automator' ) );
		$defined[] = $this->token( 'FORM_QUESTIONS', esc_html_x( 'Questions', 'Google Forms', 'uncanny-automator' ) );

		return array_merge( $defined, $tokens );
	}

	/**
	 * A change of the recipe's form, delivered on the connection the trigger
	 * watches, that carries the form.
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
			&& is_array( $event['form'] ?? null )
			&& $this->helpers->delivered_on_trigger_connection( $hook_args[2] ?? null );
	}

	/**
	 * Every token define_tokens() names, '' or 0 when the form does not carry it.
	 *
	 * @param array $completed_trigger Completed trigger data.
	 * @param array $hook_args         ( $event, $event_id, $connection_id ).
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event = is_array( $hook_args[0] ?? null ) ? $hook_args[0] : array();
		$form  = is_array( $event['form'] ?? null ) ? $event['form'] : array();

		if ( '' === Google_Forms_Form_Tokens::text( $form, 'form_id' ) ) {
			$form['form_id'] = Google_Forms_Form_Tokens::text( $event, 'form_id' );
		}

		$quiz = $form['is_quiz'] ?? null;

		$tokens = array_merge(
			Google_Forms_Form_Tokens::hydrate( $form ),
			array(
				'FORM_IS_QUIZ'          => is_bool( $quiz ) ? ( $quiz ? esc_html_x( 'Yes', 'Google Forms', 'uncanny-automator' ) : esc_html_x( 'No', 'Google Forms', 'uncanny-automator' ) ) : '',
				'FORM_EMAIL_COLLECTION' => Google_Forms_Form_Tokens::text( $form, 'email_collection' ),
				'FORM_LINKED_SHEET_ID'  => Google_Forms_Form_Tokens::text( $form, 'linked_sheet_id' ),
				'FORM_QUESTIONS'        => $this->question_titles( $form ),
			)
		);

		return $this->with_field_tokens( $completed_trigger, $tokens );
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered change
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
	 * The questions' titles joined with ", ", a grid row's after its grid's.
	 *
	 * @param array $form The form.
	 *
	 * @return string
	 */
	private function question_titles( array $form ) {
		$titles = array();

		foreach ( is_array( $form['questions'] ?? null ) ? $form['questions'] : array() as $question ) {
			$title = is_array( $question ) ? Google_Forms_Form_Tokens::text( $question, 'title' ) : '';
			$grid  = is_array( $question ) ? Google_Forms_Form_Tokens::text( $question, 'grid_title' ) : '';

			if ( '' === $title ) {
				continue;
			}

			$titles[] = '' !== $grid
				? sprintf(
					/* translators: 1: a grid question, 2: one of its rows */
					esc_html_x( '%1$s: %2$s', 'Google Forms', 'uncanny-automator' ),
					$grid,
					$title
				)
				: $title;
		}

		return implode( ', ', $titles );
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
}
