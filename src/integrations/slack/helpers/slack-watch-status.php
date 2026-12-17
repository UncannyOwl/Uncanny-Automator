<?php
/**
 * Slack Watch Status
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * What a site owner is told about a watched Slack channel or the workspace:
 * the shared lines of every app with platform triggers
 * ({@see Trigger_Target_Words}) with the nouns "channel" and "workspace",
 * the license's limit of Slack workspaces worded for Slack, the lines of what
 * the site leaves out (a switch that is off, a channel the bot isn't in, an
 * id the platform refuses, the set's limit, a workspace not read yet), and
 * the sentence of a refused sync. Every reason the platform's
 * `PlatformSlackTargetStatus` names is a shared one.
 *
 * Placeholder words until the lead's clean-up; no numbers and no timings.
 *
 * @since 8.3.0
 */
final class Slack_Watch_Status extends Trigger_Target_Words {

	/**
	 * The line of one target's status.
	 *
	 * @param Trigger_Target_Status $status The platform's status.
	 * @param string                $kind   `channel` or `workspace`.
	 *
	 * @return string
	 */
	public function line( Trigger_Target_Status $status, $kind = 'channel' ) {
		$line = $this->shared_reason( $status->reason(), $kind );

		return '' !== $line ? $line : $this->state_line( $status, $kind );
	}

	/**
	 * The line of a target a live recipe names that the platform reports no
	 * status for: the last sync's refusal, or that it is being set up.
	 *
	 * @param string $outcome    The last sync's outcome, '' before the first.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	public function unreported( $outcome, $error_type ) {
		$refusal = $this->sync_refusal( $outcome, $error_type );

		return '' !== $refusal ? $refusal : $this->starting();
	}

	/**
	 * Which switch to turn on, for a need the site leaves out while it is off.
	 *
	 * @param string[] $needs  The switches, keys of Slack_Listening::OPTIONS.
	 * @param string   $kind   `channel` or `workspace`.
	 *
	 * @return string
	 */
	public function needs( array $needs, $kind = 'channel' ) {
		$labels = Slack_Listening::labels();
		$named  = array();
		foreach ( $needs as $need ) {
			if ( isset( $labels[ $need ] ) ) {
				$named[] = '“' . $labels[ $need ] . '”';
			}
		}

		if ( array() === $named ) {
			return '';
		}

		if ( 'workspace' === $kind ) {
			if ( 1 < count( $named ) ) {
				/* translators: %s: Switches on the Slack settings page, as a list, e.g. “New people joining” and “New channels” */
				return sprintf( esc_html_x( 'Turn on %s above to watch this workspace.', 'Slack', 'uncanny-automator' ), wp_sprintf( '%l', $named ) );
			}

			if ( 'new_channels' === $needs[0] ) {
				/* translators: %s: A switch on the Slack settings page, e.g. “New channels” */
				return sprintf( esc_html_x( 'Turn on %s above to watch for new channels.', 'Slack', 'uncanny-automator' ), $named[0] );
			}

			/* translators: %s: A switch on the Slack settings page, e.g. “New people joining” */
			return sprintf( esc_html_x( 'Turn on %s above to watch for new people.', 'Slack', 'uncanny-automator' ), $named[0] );
		}

		if ( array( 'public_messages', 'private_messages' ) === $needs ) {
			/* translators: 1: A switch on the Slack settings page, 2: another */
			return sprintf( esc_html_x( "Turn on %1\$s or %2\$s above to watch this channel's messages.", 'Slack', 'uncanny-automator' ), $named[0], $named[1] );
		}

		if ( 1 < count( $named ) ) {
			/* translators: %s: Switches on the Slack settings page, as a list, e.g. “Reactions” and “Files shared” */
			return sprintf( esc_html_x( 'Turn on %s above to watch this channel.', 'Slack', 'uncanny-automator' ), wp_sprintf( '%l', $named ) );
		}

		/* translators: %s: A switch on the Slack settings page, e.g. “Reactions” */
		return sprintf( esc_html_x( 'Turn on %s above to watch this channel.', 'Slack', 'uncanny-automator' ), $named[0] );
	}

	/**
	 * The line of a channel the bot isn't in: Slack sends nothing of it.
	 *
	 * @return string
	 */
	public function not_member() {
		return esc_html_x( "Automator's bot isn't in this channel, so Slack sends nothing from it. Click Join.", 'Slack', 'uncanny-automator' );
	}

	/**
	 * The line of a channel the platform's bounds refuse.
	 *
	 * @return string
	 */
	public function out_of_bounds() {
		return esc_html_x( "This channel can't be watched: it isn't recognized. Choose the channel again in the trigger, then save it.", 'Slack', 'uncanny-automator' );
	}

	/**
	 * The line of a target past the set's limit.
	 *
	 * @return string
	 */
	public function over_limit() {
		return esc_html_x( "This site has reached its limit of watched channels. Remove another channel's trigger to watch this one.", 'Slack', 'uncanny-automator' );
	}

	/**
	 * The line of the workspace target while the site has not read its workspace yet.
	 *
	 * @return string
	 */
	public function no_workspace() {
		return esc_html_x( 'Automator is still reading your Slack workspace. Reload this page in a moment.', 'Slack', 'uncanny-automator' );
	}

	/**
	 * What the switches' changes take: placeholder words, no number.
	 *
	 * @return string
	 */
	public function takes_a_while() {
		return esc_html_x( 'Changes can take a few minutes to start.', 'Slack', 'uncanny-automator' );
	}

	//
	// What the shared lines need from Slack.
	//

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Slack';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'Slack';
	}

	/**
	 * @param string $kind `channel` or `workspace`.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return 'workspace' === $kind ? esc_html_x( 'workspace', 'Slack', 'uncanny-automator' ) : esc_html_x( 'channel', 'Slack', 'uncanny-automator' );
	}

	/**
	 * @param string $kind `channel` or `workspace`.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return 'workspace' === $kind ? esc_html_x( 'workspaces', 'Slack', 'uncanny-automator' ) : esc_html_x( 'channels', 'Slack', 'uncanny-automator' );
	}

	/**
	 * Slack's slow reasons are the shared ones.
	 *
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array();
	}

	/**
	 * The license's limit is of Slack workspaces, not of channels.
	 *
	 * @param string $kind Unused: the limit is the workspace's.
	 *
	 * @return string
	 */
	protected function limit_line( $kind ) {
		unset( $kind );

		return esc_html_x( "Your license has reached its limit of watched Slack workspaces, so this one isn't watched. Turn off Slack triggers on another site of your license to watch this one.", 'Slack', 'uncanny-automator' );
	}

	/**
	 * A stop the customer fixes.
	 *
	 * @param string $kind `channel` or `workspace`.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		if ( 'workspace' === $kind ) {
			return esc_html_x( "Automator can't watch this workspace. Sign in to Slack again from this page.", 'Slack', 'uncanny-automator' );
		}

		return esc_html_x( "Automator can't watch this channel. Check that the channel still exists and the bot is in it, then save the trigger again.", 'Slack', 'uncanny-automator' );
	}

	/**
	 * Every refused list reads the same, whatever its type.
	 *
	 * @param string $error_type Unused.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		unset( $error_type );

		return esc_html_x( "Slack triggers couldn't be turned on. Check that each recipe's channel still exists, then try again.", 'Slack', 'uncanny-automator' );
	}
}
