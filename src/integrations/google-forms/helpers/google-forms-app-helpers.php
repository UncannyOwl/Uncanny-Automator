<?php
/**
 * Google Forms App Helpers
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\App_Integrations\Google_App_Helpers;

/**
 * Class Google_Forms_App_Helpers
 *
 * The fields every Google Forms action shares, the dropdowns they read, and
 * the request rules each action checks before it sends. Under `drive.file` the
 * account reaches only forms picked on a settings page or made by a recipe, so
 * a form is chosen from Google Forms' list of the account's files, and a folder
 * from Drive's, or given as an edit link, an id or a token; never from a list
 * of the account's forms.
 *
 * A background run is accepted before the platform reads the request, and its
 * refusal comes later in the completion callback. Each action checks its
 * fields here first, so a plain run and a background run refuse the same input
 * the same way, before anything is sent.
 *
 * @property Google_Forms_Api_Caller $api
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_App_Helpers extends App_Helpers {

	use Google_App_Helpers;

	/**
	 * The trigger intent: its connection is the one the Google Forms response trigger watch, so
	 * an event another connection delivered runs none of them
	 * ({@see App_Helpers::delivered_on_trigger_connection()}).
	 *
	 * @since 8.3.0
	 *
	 * @return Google_Forms_Trigger_Intent
	 */
	protected function new_trigger_intent() {
		return new Google_Forms_Trigger_Intent();
	}

	/**
	 * The Google type of a form.
	 */
	const FORM_MIME_TYPE = 'application/vnd.google-apps.form';

	/**
	 * The most a title, a Drive name, a question or a choice may hold.
	 */
	const MAX_TITLE_LENGTH = 500;

	/**
	 * The most a description may hold.
	 */
	const MAX_DESCRIPTION_LENGTH = 5000;

	/**
	 * The most a form id or link may hold.
	 */
	const MAX_FORM_ID_LENGTH = 500;

	/**
	 * The most a folder id or link may hold.
	 */
	const MAX_FOLDER_ID_LENGTH = 200;

	/**
	 * The most a question id may hold.
	 */
	const MAX_QUESTION_ID_LENGTH = 200;

	/**
	 * The most choices a question may hold.
	 */
	const MAX_CHOICES = 200;

	/**
	 * A form that takes no responses and isn't published.
	 */
	const UNPUBLISHED = 'unpublished';

	/**
	 * The value of a "Leave as it is" choice: the key is left out of the call.
	 */
	const LEAVE = 'leave';

	/**
	 * The question types that hold choices.
	 */
	const CHOICE_TYPES = array( 'multiple_choice', 'checkboxes', 'dropdown' );

	/**
	 * The question types that may hold an "Other" choice.
	 */
	const OTHER_TYPES = array( 'multiple_choice', 'checkboxes' );

	//
	// Fields.
	//

	/**
	 * The form a step works on: the account's forms, or an edit link, an ID or
	 * a token.
	 *
	 * @param string $option_code The option code.
	 * @param string $label       The field's label.
	 *
	 * @return array
	 */
	public function get_form_option_config( $option_code = 'FORM', $label = '' ) {
		return $this->get_google_file_option_config(
			$option_code,
			'' !== $label ? $label : esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ),
			'forms_strict',
			false,
			true,
			esc_html_x( "Choose a form you picked on the Google Forms settings page. Pasted links, IDs and tokens work only for forms picked there or made by a recipe. A responder link (.../viewform) doesn't work.", 'Google Forms', 'uncanny-automator' )
		);
	}

	/**
	 * The folder a new form goes in: My Drive unless a folder is chosen.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_folder_option_config( $option_code = 'FOLDER' ) {
		return $this->get_google_destination_folder_option_config(
			$option_code,
			esc_html_x( 'Folder', 'Google Forms', 'uncanny-automator' ),
			'folders_strict'
		);
	}

	/**
	 * The question of the form chosen in `$parent_code`, or a question ID.
	 *
	 * @param string $option_code The option code.
	 * @param string $parent_code The form field.
	 *
	 * @return array
	 */
	public function get_question_option_config( $option_code = 'QUESTION', $parent_code = 'FORM' ) {
		return array(
			'option_code'              => $option_code,
			'input_type'               => 'select',
			'label'                    => esc_html_x( 'Question', 'Google Forms', 'uncanny-automator' ),
			'placeholder'              => self::google_select_placeholder(),
			'required'                 => true,
			'options'                  => array(),
			'options_show_id'          => false,
			'supports_custom_value'    => true,
			'supports_tokens'          => true,
			'custom_value_description' => esc_html_x( 'A question ID', 'Google Forms', 'uncanny-automator' ),
			'remote_data'              => $this->remote_data_parent_config( 'questions_strict', array( $parent_code ) ),
		);
	}

	/**
	 * The status a form gets.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_publish_state_option_config( $option_code = 'PUBLISH_STATE' ) {
		return array(
			'option_code'   => $option_code,
			'input_type'    => 'select',
			'label'         => esc_html_x( 'Status', 'Google Forms', 'uncanny-automator' ),
			'required'      => true,
			'default_value' => self::UNPUBLISHED,
			'options'       => self::publish_state_options(),
		);
	}

	/**
	 * Whether anyone with the link may respond, as a checkbox.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_anyone_with_link_option_config( $option_code = 'ANYONE_WITH_LINK' ) {
		return array(
			'option_code'   => $option_code,
			'label'         => esc_html_x( 'Anyone with the link can respond', 'Google Forms', 'uncanny-automator' ),
			'input_type'    => 'checkbox',
			'is_toggle'     => true,
			'required'      => false,
			'default_value' => false,
			'description'   => esc_html_x( 'Lets people outside your Google Workspace respond without signing in. The form must be published.', 'Google Forms', 'uncanny-automator' ),
		);
	}

	/**
	 * The three states a form can be given, as select options.
	 *
	 * @return array
	 */
	public static function publish_state_options() {
		return array(
			array(
				'text'  => esc_html_x( 'Unpublished', 'Google Forms', 'uncanny-automator' ),
				'value' => self::UNPUBLISHED,
			),
			array(
				'text'  => esc_html_x( 'Published, accepting responses', 'Google Forms', 'uncanny-automator' ),
				'value' => 'accepting_responses',
			),
			array(
				'text'  => esc_html_x( 'Published, not accepting responses', 'Google Forms', 'uncanny-automator' ),
				'value' => 'closed',
			),
		);
	}

	/**
	 * The question types a recipe can add, as select options.
	 *
	 * @return array
	 */
	public static function question_type_options() {
		return array(
			array(
				'text'  => esc_html_x( 'Short answer', 'Google Forms', 'uncanny-automator' ),
				'value' => 'short_text',
			),
			array(
				'text'  => esc_html_x( 'Paragraph', 'Google Forms', 'uncanny-automator' ),
				'value' => 'paragraph',
			),
			array(
				'text'  => esc_html_x( 'Multiple choice', 'Google Forms', 'uncanny-automator' ),
				'value' => 'multiple_choice',
			),
			array(
				'text'  => esc_html_x( 'Checkboxes', 'Google Forms', 'uncanny-automator' ),
				'value' => 'checkboxes',
			),
			array(
				'text'  => esc_html_x( 'Dropdown', 'Google Forms', 'uncanny-automator' ),
				'value' => 'dropdown',
			),
			array(
				'text'  => esc_html_x( 'Linear scale', 'Google Forms', 'uncanny-automator' ),
				'value' => 'scale',
			),
			array(
				'text'  => esc_html_x( 'Date', 'Google Forms', 'uncanny-automator' ),
				'value' => 'date',
			),
			array(
				'text'  => esc_html_x( 'Time', 'Google Forms', 'uncanny-automator' ),
				'value' => 'time',
			),
		);
	}

	/**
	 * A question type's name, for the question dropdown; the type itself for
	 * one a recipe can't add (a grid, a file upload, a rating).
	 *
	 * @param string $type The question type.
	 *
	 * @return string
	 */
	public static function question_type_label( $type ) {
		foreach ( self::question_type_options() as $option ) {
			if ( $option['value'] === $type ) {
				return $option['text'];
			}
		}

		return (string) $type;
	}

	/**
	 * "Leave as it is", then the given choices, as select options.
	 *
	 * @param array $choices The choices after "Leave as it is", value => label.
	 *
	 * @return array
	 */
	public static function leave_or( array $choices ) {
		$options = array(
			array(
				'text'  => esc_html_x( 'Leave as it is', 'Google Forms', 'uncanny-automator' ),
				'value' => self::LEAVE,
			),
		);

		foreach ( $choices as $value => $label ) {
			$options[] = array(
				'text'  => $label,
				'value' => (string) $value,
			);
		}

		return $options;
	}

	//
	// Dropdowns.
	//

	/**
	 * The forms picked on the Google Forms settings page and the ones Forms'
	 * steps made; no platform call.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_forms_strict( $request ): array {
		return $this->remote_data_success( $this->google_file_options() );
	}

	/**
	 * My Drive, then the folders picked on the Google Drive settings page or
	 * made by Drive's steps; no platform call.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_folders_strict( $request ): array {
		return $this->remote_data_success( $this->google_destination_folder_options() );
	}

	/**
	 * The questions of the form chosen in `FORM`, read with `get-form`
	 * (price 0). A grid row is left out: neither update nor delete takes one.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_questions_strict( $request ): array {
		$form_id = self::field_value( $request, 'FORM' );

		if ( '' === $form_id ) {
			return $this->remote_data_success( array() );
		}

		try {
			$form = $this->api->get_form( $form_id );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}

		return $this->remote_data_success( self::question_options( is_array( $form['questions'] ?? null ) ? $form['questions'] : array() ) );
	}

	/**
	 * Questions as select options: "{title} ({type})", grid rows left out.
	 *
	 * @param array $questions The form's questions as `get-form` answers them.
	 *
	 * @return array
	 */
	public static function question_options( array $questions ) {
		$options = array();

		foreach ( $questions as $question ) {
			if ( ! is_array( $question ) || '' === (string) ( $question['question_id'] ?? '' ) || ! empty( $question['grid_title'] ) ) {
				continue;
			}

			$options[] = array(
				'text'  => sprintf(
					/* translators: 1: the question, 2: its type */
					esc_html_x( '%1$s (%2$s)', 'Google Forms', 'uncanny-automator' ),
					(string) ( $question['title'] ?? '' ),
					self::question_type_label( (string) ( $question['type'] ?? '' ) )
				),
				'value' => (string) $question['question_id'],
			);
		}

		return $options;
	}

	//
	// The request rules, checked before a call.
	//

	/**
	 * The publish state a form gets: one of the three.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 *
	 * @return string
	 * @throws Action_Error_Exception When it is not one of them.
	 */
	public function publish_state( array $parsed, $code = 'PUBLISH_STATE' ) {
		$state = trim( (string) ( $parsed[ $code ] ?? '' ) );

		return $this->one_of( '' === $state ? self::UNPUBLISHED : $state, self::publish_state_options(), esc_html_x( 'Status', 'Google Forms', 'uncanny-automator' ) );
	}

	/**
	 * Anyone with the link can respond only to a published form: refused
	 * before the call, as the platform refuses it.
	 *
	 * @param string $state            The state asked for.
	 * @param bool   $anyone_with_link Whether anyone with the link may respond.
	 *
	 * @return void
	 * @throws Action_Error_Exception When the form would stay unpublished.
	 */
	public function link_needs_a_published_form( $state, $anyone_with_link ) {
		if ( $anyone_with_link && self::UNPUBLISHED === $state ) {
			throw Action_Error_Exception::validation_failed(
				esc_html_x( '“Anyone with the link” needs a published form. Choose a published status, or turn it off.', 'Google Forms', 'uncanny-automator' )
			);
		}
	}

	/**
	 * Choices from a text box, one per line, blank lines dropped; at most 200
	 * of at most 500 characters.
	 *
	 * @param string $text The choices, one per line.
	 *
	 * @return string[]
	 * @throws Action_Error_Exception When there are too many, or one is too long.
	 */
	public function choices( $text ) {
		$label   = esc_html_x( 'A choice', 'Google Forms', 'uncanny-automator' );
		$choices = array();

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );

			if ( '' !== $line ) {
				$choices[] = $this->within( $line, self::MAX_TITLE_LENGTH, $label );
			}
		}

		if ( count( $choices ) > self::MAX_CHOICES ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %d: the most choices a question takes */
					esc_html_x( 'A question can have at most %d choices.', 'Google Forms', 'uncanny-automator' ),
					(int) self::MAX_CHOICES
				)
			);
		}

		return $choices;
	}

	/**
	 * A token value for a yes-or-no answer.
	 *
	 * @param mixed $value The answer's value.
	 *
	 * @return string "Yes" or "No".
	 */
	public static function yes_no( $value ) {
		return true === $value ? 'Yes' : 'No';
	}

	//
	// The response trigger.
	//

	/**
	 * Whether the response trigger runs: the platform takes
	 * configured Forms targets (a trigger intent version above 0), and the site
	 * turned on Enable triggers on the Google Forms settings page. The switch is
	 * stored as 'on'/'off' as well as booleans, as App_Webhooks stores it.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return 0 < ( new Capability_Discovery() )->trigger_intent_version( 'google_forms' )
			&& filter_var( automator_get_option( 'automator_google_forms_triggers_enabled', false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * A trigger's Form field: one of the forms on Google Forms' list of the
	 * account's files. No "Any form" (the platform watches one form per
	 * target) and no custom value: a form is watched only once it is picked.
	 * The description ends with what the trigger doesn't run for: `$note`, or
	 * the response trigger's words when none is given.
	 *
	 * @since 8.3.0
	 *
	 * @param string      $option_code The trigger's meta.
	 * @param string|null $note        What the trigger doesn't run for, translated.
	 *
	 * @return array
	 */
	public function get_form_trigger_option_config( $option_code = 'FORM', $note = null ) {
		// The builder renders a description as Markdown, so the page is a link.
		$description = sprintf(
			/* translators: 1: the opening of the settings page's link, 2: its closing */
			esc_html_x( 'Choose a form you selected on the %1$sGoogle Forms settings page%2$s. Not listed? Select it there first.', 'Google Forms', 'uncanny-automator' ),
			'[',
			'](' . esc_url( $this->get_settings_page_url() ) . ')'
		) . ' ' . ( is_string( $note ) ? $note : esc_html_x( "Responses sent before the form is watched, and edits to a response, don't run this recipe.", 'Google Forms', 'uncanny-automator' ) );

		return array(
			'option_code'           => $option_code,
			'label'                 => esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ),
			'description'           => $description,
			'input_type'            => 'select',
			'placeholder'           => self::google_select_placeholder(),
			'required'              => true,
			'options'               => array(),
			'options_show_id'       => false,
			'supports_custom_value' => false,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_load_config( 'forms_strict' ),
		);
	}

	/**
	 * The forms the response trigger may watch: the ones on Google Forms' list
	 * of the connected Google account's files, picked on its settings page or
	 * made by its steps, by id. The list is the account's, so a form another
	 * account picked is never on it. Empty without a connection.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, true>
	 */
	public function trigger_form_ids() {
		$ids = array();
		foreach ( $this->google_files() as $file ) {
			$ids[ $file->id() ] = true;
		}

		return $ids;
	}

	/**
	 * A form as `get-form` answers it (price 0), for the response trigger's
	 * question tokens.
	 *
	 * @since 8.3.0
	 *
	 * @param string $form_id The form.
	 *
	 * @return array
	 * @throws Exception On a platform refusal.
	 */
	public function read_form( $form_id ) {
		return $this->api->get_form( $form_id );
	}

	/**
	 * A time Google gives (RFC 3339), in the site's date and time format; ''
	 * when there is none, and the value as it is when it can't be read as a
	 * time.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $value The time, or null.
	 *
	 * @return string
	 */
	public function date_time_text( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';

		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );

		if ( false === $timestamp ) {
			return $value;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}
}
