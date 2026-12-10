<?php

namespace Uncanny_Automator\Integrations\Suremail;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Suremail_Email_Failed
 *
 * Runs when SureMail gives up on an email. With a connection set, the first
 * failure only schedules SureMail's retry, so the run comes with the retry about
 * 30 minutes later; a failed resend, a failed test email and a send with no
 * connection run it at once.
 *
 * The payload names no WordPress user and a recipient never binds one (R1).
 *
 * @package Uncanny_Automator
 *
 * @property Suremail_Helpers $item_helpers
 */
class Suremail_Email_Failed extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SUREMAIL_EMAIL_FAILED', 'SUREMAIL' )
			->trigger_meta( 'SUREMAIL_EMAIL' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_suremail_email_failed', 10, 3 )
			->dispatcher( Suremail_Email_Dispatcher::class );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_sentence( esc_html_x( 'An email fails to send', 'SureMail', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'An email fails to send', 'SureMail', 'uncanny-automator' ) );
	}

	/**
	 * Options.
	 *
	 * @return array
	 */
	public function options() {
		return array();
	}

	/**
	 * Define tokens.
	 *
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {

		return array_merge(
			array(
				array(
					'tokenId'   => 'LOG_ID',
					'tokenName' => esc_html_x( 'Log ID', 'SureMail', 'uncanny-automator' ),
					'tokenType' => 'int',
				),
				array(
					'tokenId'   => 'ERROR_MESSAGE',
					'tokenName' => esc_html_x( 'Error message', 'SureMail', 'uncanny-automator' ),
					'tokenType' => 'text',
				),
			),
			( new Suremail_Tokens( $this->item_helpers ) )->define_email_tokens( array( 'TO', 'SUBJECT', 'BODY', 'HEADERS' ) )
		);
	}

	/**
	 * Validate.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The hook arguments.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return is_array( $hook_args[1] ?? null );
	}

	/**
	 * Hydrate tokens. The log ID is empty when SureMail kept no row to update:
	 * a send with no connection, or a test email.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The hook arguments.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		list( $error_message, $mail_data, $log_id ) = array_pad( (array) $hook_args, 3, null );

		return array_merge(
			array(
				'LOG_ID'        => is_numeric( $log_id ) && 0 < (int) $log_id ? (int) $log_id : '',
				'ERROR_MESSAGE' => $this->item_helpers->to_text( $error_message ),
			),
			( new Suremail_Tokens( $this->item_helpers ) )->hydrate_email_tokens( $mail_data, array( 'TO', 'SUBJECT', 'BODY', 'HEADERS' ) )
		);
	}
}
