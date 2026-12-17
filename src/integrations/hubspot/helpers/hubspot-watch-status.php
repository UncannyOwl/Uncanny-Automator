<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * The line the settings page shows under a watched HubSpot account, from the
 * platform's status (Automator-Platform `app/Integrations/HubSpot/README.md`,
 * "What a site is told").
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Watch_Status extends Trigger_Target_Words {

	/**
	 * The line for a status: HubSpot's own reasons, then the shared ones, then the state's.
	 *
	 * @param Trigger_Target_Status $status The status.
	 * @param string                $kind   The target's kind: '' for the pushed events', `contact_updates`,
	 *                                      `company_updates`, `deal_updates` or `forms`.
	 *
	 * @return string
	 */
	public function line( Trigger_Target_Status $status, $kind = '' ) {
		if ( 'hubspot_scope_missing' === $status->reason() ) {
			return $this->scope_missing( $kind );
		}

		$line = $this->shared_reason( $status->reason(), $kind );

		return '' !== $line ? $line : $this->state_line( $status, $kind );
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
	 * An account the platform would refuse.
	 *
	 * @return string
	 */
	public function out_of_bounds() {
		return esc_html_x( "This HubSpot account can't be watched: it isn't recognized. Connect HubSpot again, then save the trigger.", 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * A trigger whose HubSpot permission the connection lacks: the platform stops the target (`hubspot_scope_missing`,
	 * fixed by the customer) until HubSpot is connected again with it. A company, deal or product trigger on a
	 * connection made before HubSpot asked for that permission; a form trigger on a connection without HubSpot's
	 * forms permission, which is optional, so a reconnect must allow it. Contact triggers need no new permission.
	 *
	 * @param string $kind The target's kind; `forms` for a form trigger.
	 *
	 * @return string
	 */
	public function scope_missing( $kind = '' ) {
		if ( 'forms' === $kind ) {
			return esc_html_x( "Form triggers need HubSpot's forms permission, and this connection doesn't have it. Reconnect HubSpot and allow access to forms to start these triggers.", 'HubSpot', 'uncanny-automator' );
		}

		return esc_html_x( 'Company, deal and product triggers need new HubSpot permissions. Reconnect HubSpot and allow them to start these triggers.', 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * A timed trigger whose field names no property or form the platform takes.
	 *
	 * @param string $kind The target's kind.
	 *
	 * @return string
	 */
	public function invalid( $kind ) {
		if ( 'forms' === $kind ) {
			return esc_html_x( "A form trigger's Form ID isn't a HubSpot form ID. Copy the ID from the form's address in HubSpot, then save the trigger.", 'HubSpot', 'uncanny-automator' );
		}

		return esc_html_x( "A property trigger names a property that isn't a HubSpot internal name. Use internal names such as dealstage, then save the trigger.", 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * An updated trigger that watches more properties than the platform takes in one target.
	 *
	 * @param int $most The listed `properties_per_target`.
	 *
	 * @return string
	 */
	public function too_many( $most ) {
		/* translators: %d: The most properties one trigger may watch. */
		return sprintf( esc_html_x( 'A property trigger watches more than %d properties. Pick fewer, then save the trigger.', 'HubSpot', 'uncanny-automator' ), (int) $most );
	}

	/**
	 * Updated triggers wait until the platform states how many properties one target may list.
	 *
	 * @return string
	 */
	public function properties_unlisted() {
		return esc_html_x( "Property triggers aren't available yet. They start by themselves once they are: nothing is needed from you.", 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * A target past the trigger limits the platform takes in one set.
	 *
	 * @return string
	 */
	public function past_limits() {
		return esc_html_x( 'This site has more HubSpot triggers than Automator watches at once. Remove a trigger to watch this one.', 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * Live triggers wait for the connection's HubSpot account id.
	 *
	 * @return string
	 */
	public function waiting_for_account() {
		return esc_html_x( "HubSpot hasn't told Automator which account this is yet. Triggers start once it has: this can take a few minutes.", 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'HubSpot';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'HubSpot';
	}

	/**
	 * @param string $kind The target's kind: a form for `forms`, else the account.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return 'forms' === $kind ? esc_html_x( 'HubSpot form', 'HubSpot', 'uncanny-automator' ) : esc_html_x( 'HubSpot account', 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * @param string $kind The target's kind: forms for `forms`, else accounts.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return 'forms' === $kind ? esc_html_x( 'HubSpot forms', 'HubSpot', 'uncanny-automator' ) : esc_html_x( 'HubSpot accounts', 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array();
	}

	/**
	 * @param string $kind Unused: HubSpot watches its account only.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return esc_html_x( "The connected HubSpot login can't reach this account. Connect HubSpot again.", 'HubSpot', 'uncanny-automator' );
	}

	/**
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return esc_html_x( "Triggers couldn't be turned on. Check that HubSpot is still connected, then try again.", 'HubSpot', 'uncanny-automator' );
	}
}
