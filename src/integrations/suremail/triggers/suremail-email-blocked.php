<?php

namespace Uncanny_Automator\Integrations\Suremail;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Suremail_Email_Blocked
 *
 * Runs when SureMail stops an email before it is sent: Content Guard is on and
 * flagged the content, or another plugin's suremails_before_send_email filter
 * returned an array. A retried or resent email is checked again.
 *
 * The payload names no WordPress user and a recipient never binds one (R1).
 *
 * @package Uncanny_Automator
 *
 * @property Suremail_Helpers $item_helpers
 */
class Suremail_Email_Blocked extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'SUREMAIL_EMAIL_BLOCKED', 'SUREMAIL' )
			->trigger_meta( 'SUREMAIL_EMAIL' )
			->trigger_type( 'anonymous' )
			->hook( 'suremails_mail_blocked', 10, 1 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_sentence( esc_html_x( 'An email is blocked from sending', 'SureMail', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'An email is blocked from sending', 'SureMail', 'uncanny-automator' ) );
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
			( new Suremail_Tokens( $this->item_helpers ) )->define_email_tokens( array( 'TO', 'SUBJECT', 'BODY' ) ),
			array(
				array(
					'tokenId'   => 'FLAGGED_CATEGORIES',
					'tokenName' => esc_html_x( 'Flagged categories', 'SureMail', 'uncanny-automator' ),
					'tokenType' => 'text',
				),
			)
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

		$mail_data = is_array( $hook_args[0] ?? null ) ? $hook_args[0] : array();

		return array_merge(
			( new Suremail_Tokens( $this->item_helpers ) )->hydrate_email_tokens( $mail_data, array( 'TO', 'SUBJECT', 'BODY' ) ),
			array(
				'FLAGGED_CATEGORIES' => $this->item_helpers->format_flagged_categories( $mail_data['categories'] ?? array() ),
			)
		);
	}
}
