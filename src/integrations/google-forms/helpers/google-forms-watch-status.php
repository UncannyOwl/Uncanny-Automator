<?php
/**
 * Google Forms Watch Status
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * What a site owner is told about a watched form (the lead's G31 lines,
 * 2026-11-20): the shared lines of every app with platform triggers
 * ({@see Trigger_Target_Words}) with the noun "form", and the lines of the
 * Forms reasons, for a form the site does not send, and for a sync the
 * platform refused.
 *
 * The platform words each reason in a sentence group (FormsTargetStatus,
 * F1 to F8). Forms words the first read itself (F4: "Responses sent from now
 * on"), and says a form is watched whatever else its status holds.
 *
 * @since 8.3.0
 */
final class Google_Forms_Watch_Status extends Trigger_Target_Words {

	/** F7: the push watch at Google is down; the form is still read at the plan's interval. */
	private const PUSH_OFF = array( 'forms_watch_suspended', 'forms_watch_conflict' );

	/**
	 * The line of one form's status.
	 *
	 * @param Trigger_Target_Status $status The platform's status.
	 *
	 * @return string
	 */
	public function sentence( Trigger_Target_Status $status ) {
		$reason = $status->reason();

		if ( in_array( $reason, self::PUSH_OFF, true ) ) {
			return esc_html_x( 'Automator is watching this form. New responses can take a while to arrive.', 'Google Forms', 'uncanny-automator' );
		}

		if ( Trigger_Target_Status::STATE_WATCHING === $status->state() ) {
			return '';
		}

		$sentence = $this->reason( $reason );
		if ( '' === $sentence ) {
			$sentence = $this->shared_reason( $reason );
		}

		if ( '' === $sentence && $status->is_temporary() ) {
			$sentence = $this->slow();
		}

		return '' !== $sentence ? $sentence : $this->state_line( $status );
	}

	/**
	 * The line of a form a live recipe names that the platform reports no
	 * status for: the last sync's refusal, or that the form is being set up.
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
	 * The line of a form the list leaves out because the site already watches
	 * as many as the platform takes in one set.
	 *
	 * @return string
	 */
	public function over_limit() {
		return esc_html_x( "This site has reached its limit of watched forms. Remove another form's trigger to watch this one.", 'Google Forms', 'uncanny-automator' );
	}

	/**
	 * The line of a form the list leaves out because the platform does not
	 * take its id.
	 *
	 * @return string
	 */
	public function refused() {
		return esc_html_x( "This form can't be watched: it isn't recognized. Choose the form again, then save the trigger.", 'Google Forms', 'uncanny-automator' );
	}

	/**
	 * The line of a form the connected account can't open: the platform's
	 * `forms_forbidden`, and a form a live recipe names that the connected
	 * account has not picked, which the list leaves out.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function not_picked() {
		return esc_html_x( "The connected Google account can't open this form. Pick it again on this page, or connect the account that owns it.", 'Google Forms', 'uncanny-automator' );
	}

	/**
	 * The line of a Forms reason, '' for a code with none.
	 *
	 * @param string $reason The platform's code.
	 *
	 * @return string
	 */
	private function reason( $reason ) {
		switch ( $reason ) {
			case 'forms_not_found':
				return $this->stopped( '' );
			case 'forms_forbidden':
				return $this->not_picked();
		}

		return '';
	}

	//
	// What the shared lines need from Forms.
	//

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Google Forms';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'Google';
	}

	/**
	 * @param string $kind Unused: Forms watches forms.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return esc_html_x( 'form', 'Google Forms', 'uncanny-automator' );
	}

	/**
	 * @param string $kind Unused: Forms watches forms.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return esc_html_x( 'forms', 'Google Forms', 'uncanny-automator' );
	}

	/**
	 * F6: Google slow or limited; the platform tries again.
	 *
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array( 'forms_unavailable', 'forms_rate_limited' );
	}

	/**
	 * F8: the platform's to fix, and it alerts its operators.
	 *
	 * @return string[]
	 */
	protected function our_reasons() {
		return array( 'forms_bad_request', 'forms_answer_too_large' );
	}

	/**
	 * F1: the form is gone.
	 *
	 * @param string $kind Unused.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return esc_html_x( "Automator can't find this form. Check that it still exists, then pick it again on this page.", 'Google Forms', 'uncanny-automator' );
	}

	/**
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return 'TARGET_CONFLICT' === $error_type
			? esc_html_x( 'Another trigger on this site already watches one of these forms. Please try again shortly.', 'Google Forms', 'uncanny-automator' )
			: esc_html_x( "Triggers couldn't be turned on. Check that each recipe's form still exists, then try again.", 'Google Forms', 'uncanny-automator' );
	}
}
