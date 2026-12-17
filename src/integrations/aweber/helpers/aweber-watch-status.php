<?php

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * The line the settings page shows under the watched AWeber account, from the
 * platform's status (Automator-Platform `Triggers/AWeberTargetStatus.php`,
 * `PlatformAWeberTargetStatus`). AWeber's own reason is
 * `aweber_paste_address`: no event of the account has reached the platform,
 * so nothing says the customer pasted the address into AWeber's "Webhook URL"
 * box yet.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Aweber_Watch_Status extends Trigger_Target_Words {

	/** No event of the account has reached the platform yet: the customer pastes the address into AWeber. */
	const PASTE_ADDRESS = 'aweber_paste_address';

	/**
	 * The line for a status: AWeber's own reason, then the shared ones, then the state's.
	 *
	 * @param Trigger_Target_Status $status The status.
	 *
	 * @return string
	 */
	public function line( Trigger_Target_Status $status ) {
		if ( self::PASTE_ADDRESS === $status->reason() ) {
			return $this->paste_address();
		}

		$line = $this->shared_reason( $status->reason() );

		return '' !== $line ? $line : $this->state_line( $status );
	}

	/**
	 * The account waits for AWeber's first delivery.
	 *
	 * @return string
	 */
	public function paste_address() {
		return esc_html_x( "AWeber hasn't sent Automator a subscriber yet. In AWeber, paste the webhook URL below into the Webhook URL box, then add a subscriber to a list to test it.", 'AWeber', 'uncanny-automator' );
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
	 * A target the platform would refuse.
	 *
	 * @return string
	 */
	public function out_of_bounds() {
		return esc_html_x( "This AWeber account can't be watched: it isn't recognized. Connect AWeber again, then save the trigger.", 'AWeber', 'uncanny-automator' );
	}

	/**
	 * Live triggers wait for the connection's AWeber account uuid.
	 *
	 * @return string
	 */
	public function waiting_for_account() {
		return esc_html_x( "AWeber hasn't told Automator which account this is yet. Triggers start once it has: this can take a few minutes.", 'AWeber', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'AWeber';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'AWeber';
	}

	/**
	 * @param string $kind Unused: AWeber watches its account only.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return esc_html_x( 'AWeber account', 'AWeber', 'uncanny-automator' );
	}

	/**
	 * @param string $kind Unused: AWeber watches its account only.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return esc_html_x( 'AWeber accounts', 'AWeber', 'uncanny-automator' );
	}

	/**
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array();
	}

	/**
	 * @param string $kind Unused: AWeber watches its account only.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return esc_html_x( "The connected AWeber login can't reach this account. Connect AWeber again.", 'AWeber', 'uncanny-automator' );
	}

	/**
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return esc_html_x( "Triggers couldn't be turned on. Check that AWeber is still connected, then try again.", 'AWeber', 'uncanny-automator' );
	}
}
