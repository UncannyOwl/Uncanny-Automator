<?php

namespace Uncanny_Automator\Integrations\Fluent_Smtp;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Fluent_Smtp_Email_Failed
 *
 * "An email fails to send": FluentSMTP could not send an email, and its fallback
 * connection did not rescue it, because none is set, the one set no longer
 * exists, or it failed too. An email the fallback delivered counts as sent and
 * never reaches this hook.
 *
 * Fluent_Smtp_Email_Failed_Dispatcher fires the hook with seven plain values
 * from FluentSMTP's failure hook, so the trigger reads no object and the
 * connection's handler never reaches the queue.
 *
 * The payload names no WordPress user, and a recipient's address never binds one
 * (R1): the run belongs to whoever was logged in when the email went out.
 *
 * @package Uncanny_Automator\Integrations\Fluent_Smtp
 */
class Fluent_Smtp_Email_Failed extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'FLUENT_SMTP_EMAIL_FAILED', 'FLUENT_SMTP' )
			->trigger_meta( 'FLUENT_SMTP_EMAIL' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_fluent_smtp_email_failed', 10, 7 )
			->dispatcher( Fluent_Smtp_Email_Failed_Dispatcher::class );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_sentence( esc_html_x( 'An email fails to send', 'FluentSMTP', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'An email fails to send', 'FluentSMTP', 'uncanny-automator' ) );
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
	 * @param array $trigger
	 * @param array $tokens
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {

		return array(
			array(
				'tokenId'   => 'LOG_ID',
				'tokenName' => esc_html_x( 'Log ID', 'FluentSMTP', 'uncanny-automator' ),
				'tokenType' => 'int',
			),
			array(
				'tokenId'   => 'EMAIL_SERVICE',
				'tokenName' => esc_html_x( 'Email service', 'FluentSMTP', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'SENDER_EMAIL',
				'tokenName' => esc_html_x( 'Sender email', 'FluentSMTP', 'uncanny-automator' ),
				'tokenType' => 'email',
			),
			array(
				'tokenId'   => 'RECIPIENTS',
				'tokenName' => esc_html_x( 'Recipients', 'FluentSMTP', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'SUBJECT',
				'tokenName' => esc_html_x( 'Subject', 'FluentSMTP', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'BODY',
				'tokenName' => esc_html_x( 'Body', 'FluentSMTP', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
			array(
				'tokenId'   => 'ERROR_MESSAGE',
				'tokenName' => esc_html_x( 'Error message', 'FluentSMTP', 'uncanny-automator' ),
				'tokenType' => 'text',
			),
		);
	}

	/**
	 * Validate.
	 *
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return isset( $hook_args[6] );
	}

	/**
	 * Hydrate tokens.
	 *
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		$log_id = $hook_args[0] ?? '';

		return array(
			'LOG_ID'        => is_int( $log_id ) || ( is_string( $log_id ) && '' !== $log_id && ctype_digit( $log_id ) ) ? (int) $log_id : '',
			'EMAIL_SERVICE' => $this->text( $hook_args[1] ?? '' ),
			'SENDER_EMAIL'  => $this->text( $hook_args[2] ?? '' ),
			'RECIPIENTS'    => $this->text( $hook_args[3] ?? '' ),
			'SUBJECT'       => $this->text( $hook_args[4] ?? '' ),
			'BODY'          => $this->text( $hook_args[5] ?? '' ),
			'ERROR_MESSAGE' => $this->text( $hook_args[6] ?? '' ),
		);
	}

	/**
	 * A dispatched value as a string, '' for anything that is not scalar.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	private function text( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}
}
