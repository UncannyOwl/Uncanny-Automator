<?php
namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App\Infrastructure\Connections\Adopt_Result;
use Uncanny_Automator\App_Integrations\App_Account_Adoption;

/**
 * The take-over of an existing Brevo key: the site hands the platform the API
 * key it pasted on `/v2`, and the platform keeps it and binds the site to that
 * Brevo account as a `brevo` connection. An existing customer never pastes the
 * key again. The `/v2` key stays where it is until `/v3` is proven
 * ({@see Brevo_Local_Token}).
 *
 * The answer rules every app shares ({@see App_Account_Adoption}): Brevo not
 * knowing the key is a refusal that needs a new key; Brevo's "API Key is not
 * enabled" or an IP block is a wait, never a request for a new key.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Brevo_Account_Adoption extends App_Account_Adoption {

	/**
	 * @return string
	 */
	protected function slug() {
		return 'brevo';
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Brevo';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'brevo_adoption';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_brevo_adoption';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_brevo_adoption_status';
	}

	/**
	 * @return string
	 */
	protected function wait_option() {
		return 'automator_brevo_adoption_wait';
	}

	/**
	 * @return string
	 */
	protected function sign_in_option() {
		return 'automator_brevo_adoption_sign_in';
	}

	/**
	 * @return Brevo_Adoption_Context
	 */
	protected function new_context() {
		return new Brevo_Adoption_Context();
	}

	/**
	 * The take-over landed: one Brevo login per site, so every other one is disconnected, and the triggers' targets
	 * are sent. The id comes from the take-over, whose connection row the sync stores later.
	 *
	 * @return void
	 */
	protected function announce_adopted() {
		try {
			// One Brevo login per site: the platform added the take-over's connection beside any other.
			Brevo_One_Login::keeper()->keep(
				$this->confirmed_connection_id(),
				static function () {
					// The take-over's connection row is stored by the connection sync that ran before this.
				}
			);
		} catch ( \RuntimeException $error ) {
			automator_log( 'Brevo could not keep one login yet: ' . $error->getMessage(), 'Brevo', true );
		}

		do_action( 'automator_brevo_adopted' );
	}

	/**
	 * A withdrawn connection, a key Brevo refuses, a retry naming another
	 * account, and a revoked identity: only a new key gets past them.
	 *
	 * @return string[]
	 */
	protected function sign_in_needed() {
		return array(
			Adopt_Result::OUTCOME_WITHDRAWN,
			Adopt_Result::OUTCOME_INVALID,
			Adopt_Result::OUTCOME_NOT_PERMITTED,
			Adopt_Result::OUTCOME_RECONNECT_REQUIRED,
		);
	}

	/**
	 * @return string
	 */
	protected function sign_in_again() {
		return esc_html_x( 'Create a new API key in Brevo and connect again to use triggers. If this keeps happening, contact support.', 'Brevo', 'uncanny-automator' );
	}

	/**
	 * A license the platform has not switched on answers 424 for weeks, and
	 * the hourly retry goes on.
	 *
	 * @return string
	 */
	protected function still_preparing() {
		return esc_html_x( "Brevo triggers aren't available right now. Please try again shortly.", 'Brevo', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function disconnect_unfinished() {
		return esc_html_x( 'Brevo could not finish disconnecting. Please try again.', 'Brevo', 'uncanny-automator' );
	}
}
