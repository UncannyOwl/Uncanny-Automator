<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * The line the settings page shows under a watched Drip account, from the
 * platform's status (`DripTargetStatus`; Automator-Platform `b4bd63d38`,
 * `app/Integrations/Drip/Triggers/README.md`, "What a site is told").
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Drip_Watch_Status extends Trigger_Target_Words {

	/**
	 * The line for a status: Drip's own reasons, then the shared ones, then the state's.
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
	 * An account the platform hasn't reported on.
	 *
	 * @param string $outcome    The last outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	public function unreported( $outcome, $error_type ) {
		$refusal = $this->sync_refusal( $outcome, $error_type );

		return '' !== $refusal ? $refusal : $this->starting();
	}

	/**
	 * An account the sign-in doesn't reach, left out of the set.
	 *
	 * @return string
	 */
	public function not_reachable() {
		return $this->unreachable();
	}

	/**
	 * An account past the limit of one set.
	 *
	 * @return string
	 */
	public function over_limit() {
		return $this->limit_line( '' );
	}

	/**
	 * An account id the platform would refuse.
	 *
	 * @return string
	 */
	public function out_of_bounds() {
		return esc_html_x( "This Drip account can't be watched: it isn't recognized. Choose the account again, then save the trigger.", 'Drip', 'uncanny-automator' );
	}

	/**
	 * Drip's own reasons.
	 *
	 * @param string $reason The reason.
	 *
	 * @return string
	 */
	private function reason( $reason ) {
		switch ( $reason ) {
			case 'drip_account_unreachable':
				return $this->unreachable();
			case 'drip_hook_pending':
				return $this->starting();
			case 'drip_hook_refused':
			case 'triggers_off':
				return $this->ours();
		}

		return '';
	}

	/**
	 * The connected sign-in can't reach the account.
	 *
	 * @return string
	 */
	private function unreachable() {
		return esc_html_x( "The connected Drip login can't reach this account. Sign in to Drip again, or choose another account in the trigger.", 'Drip', 'uncanny-automator' );
	}

	//
	// What the shared lines need from Drip.
	//

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Drip';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'Drip';
	}

	/**
	 * @param string $kind Unused: Drip watches accounts only.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return esc_html_x( 'Drip account', 'Drip', 'uncanny-automator' );
	}

	/**
	 * @param string $kind Unused: Drip watches accounts only.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return esc_html_x( 'Drip accounts', 'Drip', 'uncanny-automator' );
	}

	/**
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array();
	}

	/**
	 * @param string $kind Unused: Drip watches accounts only.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return $this->unreachable();
	}

	/**
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return esc_html_x( "Triggers couldn't be turned on. Check that each recipe's Drip account is still one your Drip login reaches, then try again.", 'Drip', 'uncanny-automator' );
	}
}
