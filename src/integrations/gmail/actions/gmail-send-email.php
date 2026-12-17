<?php
/**
 * Send an email with Gmail
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Gmail;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Gmail_Send_Email
 *
 * Sends one email from the connected Gmail account. The platform builds the
 * message and sends it in the request; its answer carries the message's ids,
 * the sending address and the time, never the subject or the recipients, so
 * those tokens come from what this action sent.
 *
 * @property Gmail_App_Helpers $helpers
 * @property Gmail_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Gmail
 *
 * @since 8.3.0
 */
class Gmail_Send_Email extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GMAIL' );
		$this->set_action_code( 'GMAIL_SEND_EMAIL' );
		$this->set_action_meta( 'EMAIL_TO' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the To field */
				esc_html_x( 'Send an email to {{an email address:%1$s}}', 'Gmail', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Send an email to {{an email address}}', 'Gmail', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code' => $this->get_action_meta(),
				'label'       => esc_html_x( 'To', 'Gmail', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => true,
				'description' => esc_html_x( 'Separate multiple email addresses with a comma or semicolon', 'Gmail', 'uncanny-automator' ),
			),
			array(
				'option_code' => 'EMAIL_CC',
				'label'       => esc_html_x( 'CC', 'Gmail', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => false,
				'description' => esc_html_x( 'Separate multiple email addresses with a comma or semicolon', 'Gmail', 'uncanny-automator' ),
			),
			array(
				'option_code' => 'EMAIL_BCC',
				'label'       => esc_html_x( 'BCC', 'Gmail', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => false,
				'description' => esc_html_x( 'Separate multiple email addresses with a comma or semicolon', 'Gmail', 'uncanny-automator' ),
			),
			array(
				'option_code' => 'FROM_NAME',
				'label'       => esc_html_x( 'From name', 'Gmail', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => false,
				'description' => esc_html_x( 'The name shown beside your Gmail address. Emails are always sent from that address.', 'Gmail', 'uncanny-automator' ),
			),
			array(
				'option_code' => 'EMAIL_SUBJECT',
				'label'       => esc_html_x( 'Subject', 'Gmail', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => true,
			),
			array(
				'option_code'           => 'BODY_FORMAT',
				'label'                 => esc_html_x( 'Content type', 'Gmail', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => true,
				'default_value'         => 'html',
				'supports_custom_value' => false,
				'options'               => array(
					array(
						'value' => 'html',
						'text'  => esc_html_x( 'HTML', 'Gmail', 'uncanny-automator' ),
					),
					array(
						'value' => 'text',
						'text'  => esc_html_x( 'Plain text', 'Gmail', 'uncanny-automator' ),
					),
				),
			),
			array(
				'option_code'               => 'EMAIL_BODY',
				'label'                     => esc_html_x( 'Body', 'Gmail', 'uncanny-automator' ),
				'input_type'                => 'textarea',
				'required'                  => true,
				'supports_tinymce'          => true,
				'supports_fullpage_editing' => true,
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
			'GMAIL_MESSAGE_ID' => array(
				'name' => esc_html_x( 'Message ID', 'Gmail', 'uncanny-automator' ),
				'type' => 'text',
			),
			'GMAIL_THREAD_ID'  => array(
				'name' => esc_html_x( 'Thread ID', 'Gmail', 'uncanny-automator' ),
				'type' => 'text',
			),
			'GMAIL_SUBJECT'    => array(
				'name' => esc_html_x( 'Subject', 'Gmail', 'uncanny-automator' ),
				'type' => 'text',
			),
			'GMAIL_TO'         => array(
				'name' => esc_html_x( 'To', 'Gmail', 'uncanny-automator' ),
				'type' => 'text',
			),
			'GMAIL_FROM'       => array(
				'name' => esc_html_x( 'From', 'Gmail', 'uncanny-automator' ),
				'type' => 'email',
			),
			'GMAIL_SENT_AT'    => array(
				'name' => esc_html_x( 'Sent date/time', 'Gmail', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * Send the email.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $action_data Action data.
	 * @param int   $recipe_id   Recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed values.
	 *
	 * @return bool
	 * @throws Action_Error_Exception When a field breaks a rule or the platform refuses the send.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		$fields = $this->request_fields( $parsed );
		$result = $this->api->send_email( $fields, $action_data );

		$this->hydrate_tokens(
			array(
				'GMAIL_MESSAGE_ID' => (string) ( $result['message_id'] ?? '' ),
				'GMAIL_THREAD_ID'  => (string) ( $result['thread_id'] ?? '' ),
				'GMAIL_SUBJECT'    => $fields['email_subject'],
				'GMAIL_TO'         => implode( ', ', $fields['to'] ),
				'GMAIL_FROM'       => (string) ( $result['from'] ?? '' ),
				'GMAIL_SENT_AT'    => $this->sent_at_text( (string) ( $result['sent_at'] ?? '' ) ),
			)
		);

		return true;
	}

	/**
	 * The send's fields, as the platform takes them, or a refusal naming the
	 * field that breaks a rule. The platform checks every bound again; these
	 * are the ones a site owner meets, told in their words.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array{to: string[], cc: string[], bcc: string[], from_name: string, email_subject: string, email_body: string, body_format: string}
	 *
	 * @throws Action_Error_Exception When a field breaks a rule.
	 */
	private function request_fields( array $parsed ) {
		$to  = $this->addresses( $parsed[ $this->get_action_meta() ] ?? '', esc_html_x( 'To', 'Gmail', 'uncanny-automator' ) );
		$cc  = $this->addresses( $parsed['EMAIL_CC'] ?? '', esc_html_x( 'CC', 'Gmail', 'uncanny-automator' ) );
		$bcc = $this->addresses( $parsed['EMAIL_BCC'] ?? '', esc_html_x( 'BCC', 'Gmail', 'uncanny-automator' ) );

		if ( array() === $to ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Enter at least one email address in To.', 'Gmail', 'uncanny-automator' ) );
		}

		$from_name = $this->one_line( $parsed['FROM_NAME'] ?? '', esc_html_x( 'From name', 'Gmail', 'uncanny-automator' ) );
		$subject   = $this->one_line( $parsed['EMAIL_SUBJECT'] ?? '', esc_html_x( 'Subject', 'Gmail', 'uncanny-automator' ) );

		if ( '' === $subject ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Enter a subject.', 'Gmail', 'uncanny-automator' ) );
		}

		$format = 'text' === (string) ( $parsed['BODY_FORMAT'] ?? '' ) ? 'text' : 'html';
		$body   = (string) ( $parsed['EMAIL_BODY'] ?? '' );

		if ( 'text' === $format ) {
			$body = $this->plain_text( $body );
		}

		if ( '' === trim( html_entity_decode( wp_strip_all_tags( $body ), ENT_QUOTES, 'UTF-8' ), " \t\n\r\0\x0B\u{00A0}" ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Enter the body of the email.', 'Gmail', 'uncanny-automator' ) );
		}

		$fields = array(
			'to'            => $to,
			'cc'            => $cc,
			'bcc'           => $bcc,
			'from_name'     => $from_name,
			'email_subject' => $subject,
			'email_body'    => $body,
			'body_format'   => $format,
		);

		return $fields;
	}

	/**
	 * The valid addresses of a field, or a refusal naming the first invalid one.
	 *
	 * @param mixed  $value The field's parsed value.
	 * @param string $label The field's label, escaped.
	 *
	 * @return string[]
	 *
	 * @throws Action_Error_Exception When an address is not valid.
	 */
	private function addresses( $value, $label ) {
		$addresses = $this->helpers->address_list( $value );

		foreach ( $addresses as $address ) {
			if ( false === is_email( $address ) ) {
				throw Action_Error_Exception::validation_failed(
					sprintf(
						/* translators: 1: an email address; 2: the field, e.g. "CC" */
						esc_html_x( '"%1$s" in %2$s is not a valid email address.', 'Gmail', 'uncanny-automator' ),
						esc_html( $address ),
						esc_html( $label )
					)
				);
			}
		}

		return $addresses;
	}

	/**
	 * A one-line field's value, trimmed; a line break in it is refused, since
	 * a header can't hold one and the platform never folds one in.
	 *
	 * @param mixed  $value The field's parsed value.
	 * @param string $label The field's label, escaped.
	 *
	 * @return string
	 *
	 * @throws Action_Error_Exception When the value has a line break.
	 */
	private function one_line( $value, $label ) {
		$value = trim( is_scalar( $value ) ? (string) $value : '' );

		if ( 1 === preg_match( '/[\r\n\0]/', $value ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: the field, e.g. "Subject" */
					esc_html_x( '%s must be one line. Remove the line breaks from it, or from the token it uses.', 'Gmail', 'uncanny-automator' ),
					esc_html( $label )
				)
			);
		}

		return $value;
	}

	/**
	 * The body as plain text: line and paragraph breaks kept as new lines,
	 * every other tag removed and entities decoded, as the editor stores HTML.
	 *
	 * @param string $body The body as the editor stored it.
	 *
	 * @return string
	 */
	private function plain_text( $body ) {
		$body = preg_replace( '#<br\s*/?>|</p>#i', "\n", $body );

		return trim( html_entity_decode( wp_strip_all_tags( (string) $body ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * The time Gmail gives the message, in the site's date and time format;
	 * the platform's value as it is when it can't be read as a time.
	 *
	 * @param string $sent_at The message's Date (ISO 8601).
	 *
	 * @return string
	 */
	private function sent_at_text( $sent_at ) {
		$timestamp = strtotime( $sent_at );

		if ( false === $timestamp ) {
			return $sent_at;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}
}
