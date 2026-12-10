<?php

namespace Uncanny_Automator\Integrations\Suremail;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Suremail_Email_Sent
 *
 * Runs for every email SureMail sends, on the first try, a fallback connection,
 * the retry or a resend, including the sends Email Simulation only pretends to
 * make. An Automator action that sends an email runs it too, so a recipe pairing
 * the two repeats until the run limit.
 *
 * The payload names no WordPress user and a recipient never binds one (R1): the
 * run belongs to whoever was logged in when the email went out.
 *
 * @package Uncanny_Automator
 *
 * @property Suremail_Helpers $item_helpers
 */
class Suremail_Email_Sent extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SUREMAIL_EMAIL_SENT', 'SUREMAIL' )
			->trigger_meta( 'SUREMAIL_EMAIL' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_suremail_email_sent', 10, 2 )
			->dispatcher( Suremail_Email_Dispatcher::class );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_sentence( esc_html_x( 'An email is sent', 'SureMail', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'An email is sent', 'SureMail', 'uncanny-automator' ) );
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
		return ( new Suremail_Tokens( $this->item_helpers ) )->define_email_tokens( array( 'TO', 'SUBJECT', 'BODY', 'HEADERS', 'ATTACHMENTS' ) );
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
		return is_array( $hook_args[0] ?? null );
	}

	/**
	 * Hydrate tokens.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The hook arguments.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {
		return ( new Suremail_Tokens( $this->item_helpers ) )->hydrate_email_tokens( $hook_args[0] ?? array(), array( 'TO', 'SUBJECT', 'BODY', 'HEADERS', 'ATTACHMENTS' ) );
	}
}
