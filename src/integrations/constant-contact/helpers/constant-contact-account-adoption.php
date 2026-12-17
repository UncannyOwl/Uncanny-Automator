<?php
namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App\Infrastructure\Connections\Adopt_Result;
use Uncanny_Automator\App_Integrations\App_Account_Adoption;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;

/**
 * The take-over of an existing Constant Contact sign-in: the site hands the
 * platform the tokens its `/v2` sign-in stored, and the platform refreshes them
 * once through its own client and binds the site to that Constant Contact account
 * as a `constant-contact` connection. Nobody signs in again. The platform keeps the
 * take-over closed (`adoption: closed` in its integration listing) until it is
 * switched on for the license, and the shared take-over asks nothing while it is.
 *
 * After a 200 the `/v2` tokens are spent: the platform's refresh rotated them, so
 * they are deleted at once and every call moves to `/v3` ({@see Constant_Contact_Route}).
 * The take-over and the site's own `/v2` refresh share one lock
 * ({@see Constant_Contact_Token_Lock}).
 *
 * The answer rules every app shares ({@see App_Account_Adoption}): Constant Contact
 * refusing the refresh token is a refusal that needs a new sign-in; Constant Contact
 * busy is a wait, and the site's tokens are untouched.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Constant_Contact_Account_Adoption extends App_Account_Adoption {

	/** How long an owed attempt waits for a `/v2` refresh in flight; it stays owed when that is not enough. */
	const RUN_WAIT = 2;

	/** How long an owner's attempt waits for a `/v2` refresh in flight. */
	const NOW_WAIT = 5;

	/**
	 * The lock the take-over shares with the `/v2` refresh; built on first use.
	 *
	 * @var Constant_Contact_Token_Lock|null
	 */
	private $token_lock = null;

	/**
	 * Use another lock (a test's, with a shorter wait).
	 *
	 * @param Constant_Contact_Token_Lock $lock The lock.
	 *
	 * @return void
	 */
	public function use_token_lock( Constant_Contact_Token_Lock $lock ): void {
		$this->token_lock = $lock;
	}

	/**
	 * One owed attempt, never while the site's own `/v2` refresh is in flight: both spend the refresh token. An
	 * attempt that can't take the lock stays owed. Then the spent tokens of a take-over already confirmed are retired,
	 * also when the request that confirmed it died before it could ({@see retire_spent_tokens()}). With no `/v2`
	 * tokens there is nothing to race (an owed cancellation runs as for every app), so the lock isn't taken.
	 *
	 * @return void
	 */
	public function run(): void {
		if ( ! ( new Constant_Contact_Route() )->has_local_token() ) {
			parent::run();
			return;
		}

		$this->token_lock()->hold(
			function () {
				parent::run();
				$this->retire_spent_tokens();
			},
			self::RUN_WAIT
		);
	}

	/**
	 * An owner's attempt, under the same lock as {@see run()}.
	 *
	 * @return void
	 */
	public function attempt_now(): void {
		if ( ! ( new Constant_Contact_Route() )->has_local_token() ) {
			parent::attempt_now();
			return;
		}

		$this->token_lock()->hold(
			function () {
				parent::attempt_now();
				$this->retire_spent_tokens();
			},
			self::NOW_WAIT
		);
	}

	/**
	 * Delete the `/v2` tokens a confirmed take-over spent, once its connection is the site's default `constant-contact`
	 * row: made the default first, so a replaced login still marked default (a revoked one) never stays the row the
	 * site resolves once the tokens are gone. Idempotent: nothing to do without a confirmed take-over, and nothing yet
	 * while the connection sync has not stored its row (the next run retries).
	 *
	 * The platform's README ("Constant Contact's answers and what the site is told") says of a 200: "the plugin moves
	 * its Constant Contact calls to `/v3` (the tokens it held are spent)". They go straight from the option, not
	 * through the helpers' delete_credentials(), which fences the take-over as a disconnect would.
	 *
	 * @return bool Whether the tokens were deleted.
	 */
	public function retire_spent_tokens(): bool {
		$id       = $this->confirmed_connection_id();
		$registry = automator_connection_registry();
		$row      = '' === $id || null === $registry ? null : $registry->get_by_connection_id( $id );

		if ( null === $row || 'constant-contact' !== $row->integration() || ! $row->is_active() ) {
			return false;
		}

		if ( ! $row->is_default() ) {
			$registry->set_default( 'constant-contact', $row->id() );
			$row = $registry->get_by_connection_id( $id );
		}

		if ( null === $row || ! $row->is_default() ) {
			return false;
		}

		automator_delete_option( Constant_Contact_Route::LOCAL_TOKEN_OPTION );

		return true;
	}

	/**
	 * @return string
	 */
	protected function slug() {
		return 'constant-contact';
	}

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Constant Contact';
	}

	/**
	 * @return string
	 */
	protected function owed_work_name() {
		return 'constant_contact_adoption';
	}

	/**
	 * @return string
	 */
	protected function cron_hook() {
		return 'automator_constant_contact_adoption';
	}

	/**
	 * @return string
	 */
	protected function status_option() {
		return 'automator_constant_contact_adoption_status';
	}

	/**
	 * @return string
	 */
	protected function wait_option() {
		return 'automator_constant_contact_adoption_wait';
	}

	/**
	 * @return string
	 */
	protected function sign_in_option() {
		return 'automator_constant_contact_adoption_sign_in';
	}

	/**
	 * @return Constant_Contact_Adoption_Context
	 */
	protected function new_context() {
		return new Constant_Contact_Adoption_Context();
	}

	/**
	 * The take-over landed: one Constant Contact login per site (the connection sync stores its row there), then the
	 * spent `/v2` tokens are retired ({@see retire_spent_tokens()}), then the triggers' target is sent. Not by the
	 * shared gate that compares reads on both paths ({@see Constant_Contact_Local_Token}): a `/v2` read on spent
	 * tokens can never pass.
	 *
	 * @return void
	 */
	protected function announce_adopted() {
		$this->keep_one_login();
		$this->retire_spent_tokens();

		do_action( 'automator_constant-contact_adopted' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The gate listens on automator_{platform slug}_adopted, and the platform's slug is constant-contact.
	}

	/**
	 * @return Constant_Contact_Token_Lock
	 */
	private function token_lock() {
		if ( null === $this->token_lock ) {
			$this->token_lock = new Constant_Contact_Token_Lock();
		}

		return $this->token_lock;
	}

	/**
	 * One Constant Contact login per site: the platform added the take-over's connection beside any other, so the
	 * take-over's is kept and each other login ended once ({@see Constant_Contact_One_Login}). The connection sync
	 * stores the take-over's row under the app's lock, as a sign-in's store does. A row the sync could not store keeps
	 * nothing and ends nothing; the take-over itself is unaffected.
	 *
	 * @return void
	 */
	private function keep_one_login() {
		$connection_id = $this->confirmed_connection_id();
		if ( '' === $connection_id ) {
			return;
		}

		try {
			Constant_Contact_One_Login::keeper()->keep(
				$connection_id,
				function () {
					$this->sync_adopted_now();
				}
			);
		} catch ( \RuntimeException $error ) {
			unset( $error );
		}
	}

	/**
	 * A withdrawn connection, a refresh token Constant Contact refuses, a retry naming another account, and a revoked
	 * identity: only a new sign-in gets past them.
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
		return esc_html_x( 'Constant Contact could not confirm this saved connection. Connect Constant Contact again to use triggers.', 'Constant Contact', 'uncanny-automator' );
	}

	/**
	 * The take-over stays closed for a license until the platform switches it on, and the retry goes on.
	 *
	 * @return string
	 */
	protected function still_preparing() {
		return esc_html_x( "Constant Contact triggers aren't available right now. Please try again shortly.", 'Constant Contact', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function disconnect_unfinished() {
		return esc_html_x( 'Constant Contact could not finish disconnecting. Please try again.', 'Constant Contact', 'uncanny-automator' );
	}
}
