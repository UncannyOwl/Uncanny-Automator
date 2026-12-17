<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * The line the settings page shows under the watched Constant Contact account,
 * from the platform's status (`ConstantContactTargetStatus`; Automator-Platform
 * `app/Integrations/ConstantContact/README.md`, "What a site is told").
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Constant_Contact_Watch_Status extends Trigger_Target_Words {

	/**
	 * The line for a status: Constant Contact's own reasons, then the shared ones, then the state's.
	 *
	 * @param Trigger_Target_Status $status The status.
	 *
	 * @return string
	 */
	public function line( Trigger_Target_Status $status ) {
		$line = $this->reason( $status->reason() );
		if ( '' === $line ) {
			$line = $this->shared_reason( $status->reason() );
		}

		return '' !== $line ? $line : $this->state_line( $status );
	}

	/**
	 * What the page says while the account is watched.
	 *
	 * @return string
	 */
	public function watching() {
		return esc_html_x( 'Watching this Constant Contact account.', 'Constant Contact', 'uncanny-automator' );
	}

	/**
	 * An account the platform hasn't reported on.
	 *
	 * @param string $outcome    The last outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	public function unreported( $outcome, $error_type ) {
		$refusal = $this->sync_refusal( $outcome, $error_type );

		return '' !== $refusal ? $refusal : $this->connecting();
	}

	/**
	 * The account's id isn't known yet: the connection sync brings it.
	 *
	 * @return string
	 */
	public function account_unknown() {
		return esc_html_x( 'Automator is still reading your Constant Contact account. Watching starts shortly.', 'Constant Contact', 'uncanny-automator' );
	}

	/**
	 * Constant Contact's own reasons.
	 *
	 * @param string $reason The reason.
	 *
	 * @return string
	 */
	private function reason( $reason ) {
		switch ( $reason ) {
			case 'constant_contact_rate_limited':
				return esc_html_x( 'Constant Contact is busy. Automator will check this account again shortly.', 'Constant Contact', 'uncanny-automator' );
			case 'constant_contact_daily_limit':
				return esc_html_x( "Constant Contact's daily limit is reached. Automator checks this account again after midnight UTC.", 'Constant Contact', 'uncanny-automator' );
			case 'constant_contact_forbidden':
				return esc_html_x( "Constant Contact doesn't let Automator read this account. Connect Constant Contact again.", 'Constant Contact', 'uncanny-automator' );
		}

		return '';
	}

	/**
	 * @return string
	 */
	private function connecting() {
		return esc_html_x( 'Connecting to Constant Contact.', 'Constant Contact', 'uncanny-automator' );
	}

	//
	// What the shared lines need from Constant Contact.
	//

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Constant Contact';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'Constant Contact';
	}

	/**
	 * @param string $kind Unused: Constant Contact watches one account.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return esc_html_x( 'Constant Contact account', 'Constant Contact', 'uncanny-automator' );
	}

	/**
	 * @param string $kind Unused: Constant Contact watches one account.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return esc_html_x( 'Constant Contact accounts', 'Constant Contact', 'uncanny-automator' );
	}

	/**
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array();
	}

	/**
	 * @param string $kind Unused: Constant Contact watches one account.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return esc_html_x( "Automator can't watch your Constant Contact account right now. Connect Constant Contact again.", 'Constant Contact', 'uncanny-automator' );
	}

	/**
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return esc_html_x( "Triggers couldn't be turned on. Check each recipe's list, then try again.", 'Constant Contact', 'uncanny-automator' );
	}
}
