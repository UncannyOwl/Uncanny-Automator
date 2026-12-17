<?php
/**
 * Google Forms form tokens
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

/**
 * Class Google_Forms_Form_Tokens
 *
 * The tokens of "the form answer" `create-form`, `copy-form` and `update-form`
 * return: the form as Google left it. A value the answer leaves null (after a
 * copy whose final read failed) is '' or 0.
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Form_Tokens {

	/**
	 * The form answer's token definitions.
	 *
	 * @return array
	 */
	public static function define() {
		return array(
			'FORM_ID'             => array(
				'name' => esc_html_x( 'Form ID', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FORM_TITLE'          => array(
				'name' => esc_html_x( 'Form title', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FORM_DESCRIPTION'    => array(
				'name' => esc_html_x( 'Form description', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FORM_DOCUMENT_TITLE' => array(
				'name' => esc_html_x( 'File name in Google Drive', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FORM_EDIT_URL'       => array(
				'name' => esc_html_x( 'Form edit URL', 'Google Forms', 'uncanny-automator' ),
				'type' => 'url',
			),
			'FORM_RESPONDER_URL'  => array(
				'name' => esc_html_x( 'Form responder URL', 'Google Forms', 'uncanny-automator' ),
				'type' => 'url',
			),
			'FORM_PUBLISH_STATE'  => array(
				'name' => esc_html_x( 'Form status', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FORM_QUESTION_COUNT' => array(
				'name' => esc_html_x( 'Number of questions', 'Google Forms', 'uncanny-automator' ),
				'type' => 'int',
			),
		);
	}

	/**
	 * The form answer's token values.
	 *
	 * @param array $form The form answer's `data`.
	 *
	 * @return array
	 */
	public static function hydrate( array $form ) {
		return array(
			'FORM_ID'             => self::text( $form, 'form_id' ),
			'FORM_TITLE'          => self::text( $form, 'title' ),
			'FORM_DESCRIPTION'    => self::text( $form, 'description' ),
			'FORM_DOCUMENT_TITLE' => self::text( $form, 'document_title' ),
			'FORM_EDIT_URL'       => self::text( $form, 'edit_url' ),
			'FORM_RESPONDER_URL'  => self::text( $form, 'responder_url' ),
			'FORM_PUBLISH_STATE'  => self::text( $form, 'publish_state' ),
			'FORM_QUESTION_COUNT' => is_array( $form['questions'] ?? null ) ? count( $form['questions'] ) : 0,
		);
	}

	/**
	 * A new form as the Google account's list keeps it: `id`, `name` (its Drive
	 * name, else its title), `mime_type`, `url` (its edit link).
	 *
	 * @param array $form The form answer's `data`.
	 *
	 * @return array
	 */
	public static function list_entry( array $form ) {
		$name = self::text( $form, 'document_title' );

		return array(
			'id'        => self::text( $form, 'form_id' ),
			'name'      => '' !== $name ? $name : self::text( $form, 'title' ),
			'mime_type' => Google_Forms_App_Helpers::FORM_MIME_TYPE,
			'url'       => self::text( $form, 'edit_url' ),
		);
	}

	/**
	 * A string value of the answer; '' when it is missing, null or not a scalar.
	 *
	 * @param array  $data The answer.
	 * @param string $key  The field.
	 *
	 * @return string
	 */
	public static function text( array $data, $key ) {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';
	}
}
