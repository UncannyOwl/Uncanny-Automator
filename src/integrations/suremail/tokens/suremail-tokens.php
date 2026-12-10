<?php

namespace Uncanny_Automator\Integrations\Suremail;

/**
 * Class Suremail_Tokens
 *
 * The email tokens the SureMail triggers share, as a define/hydrate pair. A
 * trigger asks for the ids its item lists; the hydrate returns the full keyset
 * of what it defines, '' when the email has no such part.
 *
 * @package Uncanny_Automator
 */
class Suremail_Tokens {

	/**
	 * The helper (Free's, or Pro's wrapper of it).
	 *
	 * @var Suremail_Helpers
	 */
	private $helpers;

	/**
	 * @param Suremail_Helpers $helpers The integration helper.
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * Email token definitions, limited to the ids asked for, in the order asked.
	 *
	 * @param string[] $ids TO, SUBJECT, BODY, HEADERS, ATTACHMENTS.
	 *
	 * @return array
	 */
	public function define_email_tokens( $ids ) {

		$all = array(
			'TO'          => esc_html_x( 'To', 'SureMail', 'uncanny-automator' ),
			'SUBJECT'     => esc_html_x( 'Subject', 'SureMail', 'uncanny-automator' ),
			'BODY'        => esc_html_x( 'Body', 'SureMail', 'uncanny-automator' ),
			'HEADERS'     => esc_html_x( 'Headers', 'SureMail', 'uncanny-automator' ),
			'ATTACHMENTS' => esc_html_x( 'Attachments', 'SureMail', 'uncanny-automator' ),
		);

		$tokens = array();

		foreach ( $ids as $id ) {
			if ( isset( $all[ $id ] ) ) {
				$tokens[] = array(
					'tokenId'   => $id,
					'tokenName' => $all[ $id ],
					'tokenType' => 'text',
				);
			}
		}

		return $tokens;
	}

	/**
	 * Email token values from the wp_mail() arguments.
	 *
	 * @param mixed    $mail_data The wp_mail() arguments.
	 * @param string[] $ids       The ids defined.
	 *
	 * @return array
	 */
	public function hydrate_email_tokens( $mail_data, $ids ) {

		$mail_data = is_array( $mail_data ) ? $mail_data : array();

		$values = array(
			'TO'          => $this->helpers->format_recipients( $mail_data['to'] ?? '' ),
			'SUBJECT'     => $this->helpers->to_text( $mail_data['subject'] ?? '' ),
			'BODY'        => $this->helpers->to_text( $mail_data['message'] ?? '' ),
			'HEADERS'     => $this->helpers->format_headers( $mail_data['headers'] ?? '' ),
			'ATTACHMENTS' => $this->helpers->format_attachments( $mail_data['attachments'] ?? '' ),
		);

		return array_intersect_key( $values, array_flip( $ids ) );
	}
}
