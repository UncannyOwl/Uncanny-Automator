<?php

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * The line the settings page shows under the watched Brevo account, from the
 * platform's status (`BrevoTargetStatus`; Automator-Platform
 * `app/Integrations/Brevo/README.md`, "What a site is told").
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Brevo_Watch_Status extends Trigger_Target_Words {

	/**
	 * The line for a status: Brevo's own reasons, then the shared ones, then the state's.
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
		return esc_html_x( 'Watching your Brevo account.', 'Brevo', 'uncanny-automator' );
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
		return esc_html_x( 'Automator is still reading your Brevo account. Watching starts shortly.', 'Brevo', 'uncanny-automator' );
	}

	/**
	 * Brevo's own reasons.
	 *
	 * @param string $reason The reason.
	 *
	 * @return string
	 */
	private function reason( $reason ) {
		switch ( $reason ) {
			case 'brevo_hook_pending':
				return $this->connecting();
			case 'brevo_hooks_forbidden':
				return esc_html_x( "Brevo doesn't let this API key set up webhooks. Create a new API key in Brevo and connect again.", 'Brevo', 'uncanny-automator' );
			case 'brevo_ip_blocked':
				return esc_html_x( "Brevo is blocking the platform's IP addresses. Add them to Brevo's authorised IPs, or turn off blocking under Security, then Authorized IPs.", 'Brevo', 'uncanny-automator' );
			case 'brevo_hook_limit':
				return esc_html_x( 'Your Brevo account has reached its limit of 40 webhooks. Delete one in Brevo to start watching.', 'Brevo', 'uncanny-automator' );
			case 'brevo_key_refused':
				return esc_html_x( "Brevo doesn't accept this API key. Create a new API key in Brevo and connect again.", 'Brevo', 'uncanny-automator' );
			case 'brevo_hook_refused':
				return $this->ours();
		}

		return '';
	}

	/**
	 * @return string
	 */
	private function connecting() {
		return esc_html_x( 'Connecting to Brevo.', 'Brevo', 'uncanny-automator' );
	}

	//
	// What the shared lines need from Brevo.
	//

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Brevo';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'Brevo';
	}

	/**
	 * @param string $kind Unused: Brevo watches one account.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return esc_html_x( 'Brevo account', 'Brevo', 'uncanny-automator' );
	}

	/**
	 * @param string $kind Unused: Brevo watches one account.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return esc_html_x( 'Brevo accounts', 'Brevo', 'uncanny-automator' );
	}

	/**
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array();
	}

	/**
	 * @param string $kind Unused: Brevo watches one account.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return esc_html_x( "Automator can't watch your Brevo account right now. Check your API key in Brevo, then connect again.", 'Brevo', 'uncanny-automator' );
	}

	/**
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return esc_html_x( "Triggers couldn't be turned on. Check each recipe's list, then try again.", 'Brevo', 'uncanny-automator' );
	}
}
