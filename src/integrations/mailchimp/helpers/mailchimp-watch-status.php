<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * The line the settings page shows under a watched Mailchimp audience, from the
 * platform's status (the contract's section 5). Customer wording is a
 * placeholder until the lead signs it off.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Mailchimp_Watch_Status extends Trigger_Target_Words {

	/**
	 * The line for a status: Mailchimp's own reasons, then the shared ones, then the state's.
	 *
	 * @param Trigger_Target_Status $status The status.
	 *
	 * @return string
	 */
	public function line( Trigger_Target_Status $status ) {
		if ( Trigger_Target_Status::STATE_WATCHING === $status->state() ) {
			return $this->watching();
		}

		$line = $this->reason( $status->reason() );
		if ( '' === $line ) {
			$line = $this->shared_reason( $status->reason() );
		}

		return '' !== $line ? $line : $this->state_line( $status );
	}

	/**
	 * What the page says while the audience is watched.
	 *
	 * @return string
	 */
	public function watching() {
		return esc_html_x( 'Watching this audience.', 'Mailchimp', 'uncanny-automator' );
	}

	/**
	 * An audience the platform hasn't reported on.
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
	 * An audience past the license's limit.
	 *
	 * @return string
	 */
	public function over_limit() {
		return $this->limit_line( '' );
	}

	/**
	 * An audience the account's last list doesn't hold.
	 *
	 * @return string
	 */
	public function unlisted() {
		return esc_html_x( "This audience isn't in your Mailchimp account's audience list. Choose another audience, or refresh the list in the trigger.", 'Mailchimp', 'uncanny-automator' );
	}

	/**
	 * Mailchimp's own reasons.
	 *
	 * @param string $reason The reason.
	 *
	 * @return string
	 */
	private function reason( $reason ) {
		switch ( $reason ) {
			case 'mailchimp_hook_pending':
				return esc_html_x( 'Automator is setting up this audience in Mailchimp. Watching starts shortly.', 'Mailchimp', 'uncanny-automator' );
			case 'mailchimp_audience_unreachable':
				return esc_html_x( "Your Mailchimp account can't reach this audience anymore. Choose another audience in the trigger.", 'Mailchimp', 'uncanny-automator' );
			case 'mailchimp_hooks_forbidden':
				return esc_html_x( "Mailchimp doesn't let this account manage webhooks. Check the account's plan and your user role in Mailchimp.", 'Mailchimp', 'uncanny-automator' );
			case 'mailchimp_hook_refused':
				return esc_html_x( "Mailchimp refused to watch this audience. We're looking into it.", 'Mailchimp', 'uncanny-automator' );
		}

		return '';
	}

	//
	// What the shared lines need from Mailchimp.
	//

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Mailchimp';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'Mailchimp';
	}

	/**
	 * @param string $kind Unused: Mailchimp watches audiences.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return esc_html_x( 'audience', 'Mailchimp', 'uncanny-automator' );
	}

	/**
	 * @param string $kind Unused: Mailchimp watches audiences.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return esc_html_x( 'audiences', 'Mailchimp', 'uncanny-automator' );
	}

	/**
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array( 'mailchimp_hook_pending' );
	}

	/**
	 * @param string $kind Unused: Mailchimp watches audiences.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return esc_html_x( "Automator can't watch this audience right now. Connect Mailchimp again.", 'Mailchimp', 'uncanny-automator' );
	}

	/**
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return esc_html_x( "Triggers couldn't be turned on. Check each recipe's audience, then try again.", 'Mailchimp', 'uncanny-automator' );
	}
}
