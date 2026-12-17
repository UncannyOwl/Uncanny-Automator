<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * The line the settings page shows under a watched ClickUp Workspace, from the
 * platform's status (`ClickUpTriggerTargetStatus`; Automator-Platform
 * `app/Integrations/ClickUp/README.md`, "What a site is told of a watched
 * Workspace").
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class ClickUp_Watch_Status extends Trigger_Target_Words {

	/**
	 * The line for a status: ClickUp's own reasons, then the shared ones, then the state's.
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
	 * A Workspace the platform hasn't reported on.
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
	 * A Workspace the login doesn't reach, left out of the set.
	 *
	 * @return string
	 */
	public function not_reachable() {
		return $this->unreachable();
	}

	/**
	 * A Workspace past the limit of one set.
	 *
	 * @return string
	 */
	public function over_limit() {
		return $this->limit_line( '' );
	}

	/**
	 * A Workspace id the platform would refuse.
	 *
	 * @return string
	 */
	public function out_of_bounds() {
		return esc_html_x( "This ClickUp Workspace can't be watched: it isn't recognized. Choose the Workspace again, then save the trigger.", 'ClickUp', 'uncanny-automator' );
	}

	/**
	 * ClickUp's own reasons.
	 *
	 * @param string $reason The reason.
	 *
	 * @return string
	 */
	private function reason( $reason ) {
		switch ( $reason ) {
			case 'clickup_team_unreachable':
				return $this->unreachable();
			case 'clickup_hook_pending':
				return $this->starting();
			case 'clickup_rate_limited':
				return $this->slow();
			case 'clickup_hook_refused':
			case 'triggers_off':
				return $this->ours();
		}

		return '';
	}

	/**
	 * The connected login can't reach the Workspace.
	 *
	 * @return string
	 */
	private function unreachable() {
		return esc_html_x( "The connected ClickUp login doesn't reach this Workspace. Sign in to ClickUp again and tick the Workspace, or choose another Workspace in the trigger.", 'ClickUp', 'uncanny-automator' );
	}

	//
	// What the shared lines need from ClickUp.
	//

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'ClickUp';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'ClickUp';
	}

	/**
	 * @param string $kind Unused: ClickUp watches Workspaces only.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return esc_html_x( 'ClickUp Workspace', 'ClickUp', 'uncanny-automator' );
	}

	/**
	 * @param string $kind Unused: ClickUp watches Workspaces only.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return esc_html_x( 'ClickUp Workspaces', 'ClickUp', 'uncanny-automator' );
	}

	/**
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array( 'clickup_rate_limited' );
	}

	/**
	 * @param string $kind Unused: ClickUp watches Workspaces only.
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
		return esc_html_x( "Triggers couldn't be turned on. Check that each recipe's Workspace is still one your ClickUp login reaches, then try again.", 'ClickUp', 'uncanny-automator' );
	}
}
