<?php
namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\Settings\App_Integration_Settings;
use Uncanny_Automator\Settings\Google_Account_Connection;
use Uncanny_Automator\Settings\Google_File_Picker;
use Uncanny_Automator\Settings\OAuth_App_Integration;
use Uncanny_Automator\Settings\OAuth_App_Integration_V3;
use Uncanny_Automator\Settings\App_Trigger_Settings;
use Uncanny_Automator\App_Integrations\Trigger_Item_State;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Account;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Exception;
use InvalidArgumentException;

/**
 * The Google Sheets settings page, for both kinds of site
 * ({@see Google_Sheet_Route}). A site without the `/v2` grant connects Sheets
 * through the shared Google account exactly as Google Docs does: the accounts
 * it can use without a consent screen, "Sign in with Google" on the
 * platform's start, and Disconnect through `DELETE /v3/google-sheets/connection`
 * (Google_Account_Connection, OAuth_App_Integration_V3). A site that holds
 * the grant keeps the `/v2` sign-in, its take-over and its disconnect. A
 * request is answered as the kind of site it started on, so a Reconnect that
 * removes the grant still signs in again on `/v2`.
 *
 * @package Uncanny_Automator\Integrations\Google_Sheet
 *
 * @since 5.0
 *
 * @property Google_Sheet_Helpers $helpers
 */
class Google_Sheet_Settings extends App_Integration_Settings {

	// Alerts and the connect button come from the older OAuth trait; each sign-in
	// method is the one of the kind of site the request started on.
	use OAuth_App_Integration, OAuth_App_Integration_V3 {
		OAuth_App_Integration_V3::handle_oauth_init insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::process_oauth_authentication insteadof OAuth_App_Integration;
		OAuth_App_Integration_V3::validate_vault_signature insteadof OAuth_App_Integration;
		OAuth_App_Integration::handle_oauth_init as private legacy_oauth_init;
		OAuth_App_Integration::process_oauth_authentication as private legacy_oauth_authentication;
		OAuth_App_Integration_V3::handle_oauth_init as private shared_account_oauth_init;
		OAuth_App_Integration_V3::process_oauth_authentication as private shared_account_oauth_authentication;
		store_credentials as private store_legacy_oauth_credentials;
	}
	use Google_File_Picker;
	use Google_Account_Connection {
		process_rest_request as private shared_account_rest_request;
		handle_use_google_account as private shared_account_use_google_account;
		after_v3_oauth_connected as private shared_account_connected;
		google_disconnect_confirmation as private shared_account_disconnect_confirmation;
	}
	use App_Trigger_Settings;

	/**
	 * Whether the request being answered started on a site without the `/v2`
	 * grant; null until the request asks.
	 *
	 * @var bool|null
	 */
	private $shared_account = null;

	/**
	 * The row triggers' intent; built on first use, set by tests.
	 *
	 * @var Google_Sheet_Trigger_Intent|null
	 */
	private $trigger_intent = null;

	/**
	 * The account adoption; built on first use, set by tests.
	 *
	 * @var Google_Sheet_Account_Adoption|null
	 */
	private $account_adoption = null;

	/**
	 * Returns each watched sheet, by client_target_key, as
	 * Google_Sheet_Trigger_Targets::collect_sheets() does; set by tests.
	 *
	 * @var callable|null
	 */
	private $sheets = null;

	/**
	 * The success alert of a save that turned the switch on, the way the page
	 * says it connected (the lead, G27).
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function triggers_on_alert() {
		return esc_html_x( 'Google Sheets triggers are now enabled.', 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * A watched sheet's item is its spreadsheet: the sheet's tabs and key columns are targets of one linked row.
	 *
	 * @since 8.3.0
	 *
	 * @param array $sheet The sheet, as collect_sheets() gives it.
	 *
	 * @return string
	 */
	protected function watched_target_item( array $sheet ) {
		return (string) ( $sheet['spreadsheet'] ?? '' );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return array<string, array>
	 */
	protected function watched_targets() {
		return $this->collected_sheets();
	}

	/**
	 * @since 8.3.0
	 *
	 * @return Google_Sheet_Watch_Status
	 */
	protected function watched_target_words() {
		return new Google_Sheet_Watch_Status();
	}

	/**
	 * @since 8.3.0
	 *
	 * @param array $sheet The sheet, as collect_sheets() gives it.
	 *
	 * @return string
	 */
	protected function watched_target_name( array $sheet ) {
		return ( new Google_Sheet_Watch_Status() )->visible( $sheet['name'] );
	}

	/**
	 * To pick it, for a sheet the connected account has not linked, which the
	 * list leaves out whatever the platform last said of it; why a sheet can't
	 * be watched, for a sheet the platform's bounds refuse; that the site
	 * already watches as many sheets as it may, for a sheet the limit leaves
	 * out; otherwise what the platform's status says (which also heals the
	 * sheet's watch mark), or, while the platform reports none, what the last
	 * sync says.
	 *
	 * @since 8.3.0
	 *
	 * @param array                      $sheet  The sheet, as collect_sheets() gives it.
	 * @param Trigger_Target_Status|null $status The platform's status for it.
	 * @param array                      $last   The last sync's outcome.
	 *
	 * @return string
	 */
	protected function watched_target_line( array $sheet, $status, array $last ) {
		$words = new Google_Sheet_Watch_Status();
		if ( ! empty( $sheet['not_linked'] ) ) {
			return $words->not_picked();
		}
		if ( null !== $sheet['refused'] ) {
			return $words->out_of_bounds( $sheet['refused']['reason'], $sheet['refused']['header'] );
		}
		if ( $sheet['over_limit'] ) {
			return $words->over_limit();
		}
		if ( null !== $status ) {
			$spreadsheet = (string) ( $sheet['spreadsheet'] ?? '' );
			if ( 'sheets_not_picked' === $status->reason() && $this->picked_since( $spreadsheet, $status->since() ) ) {
				// Picked after the platform last said "not picked": its next read, seconds after Google's notice, clears it.
				return esc_html_x( 'Picked again. The trigger starts by itself shortly.', 'Google Sheets', 'uncanny-automator' );
			}
			$line = implode( ' ', $words->sentences( $status ) );
			$this->heal_watch_mark( $status, $spreadsheet );
			return $line;
		}

		return $words->unreported( $last['outcome'], $last['error_type'] );
	}

	/**
	 * The platform's status is the truth for a watched sheet: plain watching
	 * means Google sends its changes, so the linked sheet gets the "picked to
	 * watch" mark and the row triggers' Spreadsheet field offers it;
	 * `sheets_not_picked` (platform #1283) proves the sheet was never granted,
	 * so it takes the mark off. A blind sheet (`sheets_change_feed_blind`) or
	 * another reason (a repeated key, a header gone) says nothing either way
	 * about the grant and leaves the mark as it is.
	 *
	 * @since 8.3.0
	 *
	 * @param Trigger_Target_Status $status      The platform's status for the sheet.
	 * @param string                $spreadsheet The sheet's spreadsheet id.
	 *
	 * @return void
	 */
	private function heal_watch_mark( Trigger_Target_Status $status, $spreadsheet ) {
		// Reached for "not picked" only when the mark is older than that state ({@see picked_since()}).
		if ( '' === $spreadsheet ) {
			return;
		}

		if ( 'sheets_not_picked' === $status->reason() ) {
			$this->helpers->unmark_picked_to_watch( $spreadsheet );
			return;
		}

		if ( Trigger_Target_Status::STATE_WATCHING === $status->state() && '' === $status->reason() ) {
			$this->helpers->mark_picked_to_watch( $spreadsheet, time() );
		}
	}
	/**
	 * Whether a linked spreadsheet was picked to watch after a status began:
	 * a pick made while the platform still says "not picked" waits for its
	 * next read and must not lose its mark to the stale status (seen on the
	 * fresh site, 2026-11-20). With no known start, it isn't: the mark
	 * comes off.
	 *
	 * @since 8.3.0
	 *
	 * @param string      $spreadsheet The spreadsheet's id.
	 * @param string|null $since       When the status's state began, ISO 8601.
	 *
	 * @return bool
	 */
	private function picked_since( $spreadsheet, $since ) {
		$began = null !== $since ? strtotime( $since ) : false;
		if ( '' === $spreadsheet || false === $began ) {
			return false;
		}
		foreach ( $this->helpers->get_spreadsheets() as $entry ) {
			if ( is_array( $entry ) && (string) ( $entry['id'] ?? '' ) === $spreadsheet && $this->helpers->is_picked_to_watch( $entry ) ) {
				return (int) ( $entry['watchable_at'] ?? 0 ) > $began;
			}
		}

		return false;
	}

	/**
	 * Each sheet the live row triggers watch, by client_target_key
	 * ({@see Google_Sheet_Trigger_Targets::collect_sheets()}).
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	private function collected_sheets() {
		$collect = $this->sheets ?? static function () {
			return ( new Google_Sheet_Trigger_Targets() )->collect_sheets();
		};

		return (array) $collect();
	}

	/**
	 * @return Google_Sheet_Trigger_Intent
	 */
	protected function trigger_intent() {
		if ( null === $this->trigger_intent ) {
			$this->trigger_intent = new Google_Sheet_Trigger_Intent();
		}

		return $this->trigger_intent;
	}

	/**
	 * @return Google_Sheet_Account_Adoption
	 */
	private function account_adoption() {
		if ( null === $this->account_adoption ) {
			$this->account_adoption = new Google_Sheet_Account_Adoption();
		}

		return $this->account_adoption;
	}

	/**
	 * Reconnect as Google Sheets needs it; every other action as the framework
	 * does it. Reconnect disconnects the account before it starts a new
	 * consent, and the new consent can adopt the account only once the old
	 * adoption's cancellation is acknowledged. So the cancellation runs first:
	 * when the platform cannot confirm it, Reconnect stops before anything is
	 * disconnected, and the account, its credentials and its actions keep
	 * working. A plain Disconnect always goes through.
	 *
	 * @since 8.3.0
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param mixed            $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the action fails; the admin sees its message.
	 */
	public function process_rest_request( $request, $manager ) {
		$this->shared_account = $this->helpers->route()->is_shared_account();

		if ( $this->shared_account ) {
			return $this->shared_account_rest_request( $request, $manager );
		}

		if ( 'platform_sign_in' === (string) $request->get_param( 'action' ) && $manager->check_rest_permissions( $request ) ) {
			return $this->handle_platform_sign_in( (array) $request->get_param( 'data' ), $manager );
		}

		if ( 'reconnect' === (string) $request->get_param( 'action' ) && $manager->check_rest_permissions( $request ) ) {
			$this->account_adoption()->before_reconnect();
			$this->account_adoption()->before_disconnect();
			$this->account_adoption()->require_cancelled();
		}

		return parent::process_rest_request( $request, $manager );
	}

	/**
	 * Fresh consent is explicit intent; the old adoption must already be
	 * cancelled, whichever sign-in follows, except while its connection is
	 * revoked, when the sign-in leaves it alone
	 * ({@see Google_Sheet_Account_Adoption::before_new_consent()}). A site
	 * without the `/v2` grant signs in through the shared Google account, with
	 * no scope check.
	 *
	 * @since 8.3.0
	 *
	 * @param array $data    The posted data.
	 * @param mixed $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the sign-in cannot start.
	 */
	protected function handle_oauth_init( $data, $manager ) {
		$this->account_adoption()->before_new_consent();

		if ( $this->is_shared_account_page() ) {
			return $this->shared_account_oauth_init( $data, $manager );
		}

		return $this->legacy_oauth_init( $data, $manager );
	}

	/**
	 * The sign-in a refused take-over asks for (seen live on gso-s2, 2026-11-21:
	 * the page said to sign in again and offered none): the platform's own
	 * Google sign-in for Sheets, which brings back an account its site released
	 * (decisions 96 and 106), started with nothing disconnected first. The `/v2`
	 * grant and the linked list stay until it succeeds; a start the platform
	 * can't take says why, and the notice stays. Named as the action manager
	 * looks for an action's handler (`handle_{action}`) before it lets the
	 * request through.
	 *
	 * @since 8.3.0
	 *
	 * @param array $data    The posted data.
	 * @param mixed $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the sign-in cannot start.
	 */
	protected function handle_platform_sign_in( array $data, $manager ) {
		$this->account_adoption()->before_new_consent();

		return $this->shared_account_oauth_init( $data, $manager );
	}

	/**
	 * The OAuth return: the shared Google sign-in's while the state its start
	 * left for this user is pending, else the `/v2` sign-in's. Each path
	 * verifies its own return.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the return cannot be stored.
	 */
	public function process_oauth_authentication( $manager ) {
		if ( '' !== (string) get_transient( $this->v3_state_transient_key( $this->get_v3_oauth_slug() ) ) ) {
			return $this->shared_account_oauth_authentication( $manager );
		}

		return $this->legacy_oauth_authentication( $manager );
	}

	/**
	 * After the shared Google sign-in stored the connection: as after "Use
	 * this account" ({@see self::after_shared_account_connected()}), then the
	 * connection list is re-read.
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug        The app's platform slug.
	 * @param string $identity_id The account's identity id.
	 *
	 * @return void
	 */
	protected function after_v3_oauth_connected( $slug, $identity_id ) {
		$this->forget_earlier_account();

		// On a site that holds the `/v2` grant this was the sign-in a refused take-over offers: its connection is the
		// take-over's from now on ({@see App_Account_Adoption::after_platform_sign_in()}). Before the account is read,
		// so the read goes through that connection: until then Sheets' calls went through the grant on file, another
		// account's when the owner signed in as someone else.
		if ( $this->helpers->route()->has_local_grant() ) {
			$row = \Uncanny_Automator\App\Infrastructure\automator_connection_registry()->lookup_default( 'google_sheets' )->connection();
			if ( null !== $row && $row->is_active() ) {
				$this->account_adoption()->after_platform_sign_in( $row->connection_id() );
			}
		}

		$this->restore_kept_for_shared_account( (string) $identity_id );
		$this->shared_account_connected( $slug, $identity_id );

		// The watched sheets are brought to the switch, on or off, by the next run: a disconnect cleared the switch,
		// and a connection the platform brought back can still hold what it watched.
		$this->trigger_intent()->on_connected();
	}

	/**
	 * "Use this account", only on a site without the `/v2` grant: a taken-over
	 * site keeps its own connection. An old take-over's cancellation must be
	 * acknowledged first, as for a sign-in.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The framework's default response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When an old take-over's cancellation is not acknowledged yet.
	 */
	public function handle_use_google_account( $response = array(), $data = array() ) {
		if ( ! $this->helpers->route()->is_shared_account() ) {
			$response['alert'] = $this->get_error_alert( esc_html_x( 'Google Sheets is already connected on this site. Disconnect it first, then choose an account.', 'Google Sheets', 'uncanny-automator' ) );
			return $response;
		}

		$this->account_adoption()->before_new_consent();
		$response = $this->shared_account_use_google_account( $response, $data );

		if ( ! empty( $response['reload'] ) ) {
			$this->after_shared_account_connected();
			$this->trigger_intent()->on_connected();
		}

		return $response;
	}

	/**
	 * Whether this request answers a site without the `/v2` grant: the kind
	 * it started on, else the site as it is now.
	 *
	 * @return bool
	 */
	private function is_shared_account_page() {
		return $this->shared_account ?? $this->helpers->route()->is_shared_account();
	}

	/**
	 * The Google account a disconnect of the shared-account connection
	 * releases, as Google_Account_Connection remembers it; none on a site
	 * that holds the `/v2` grant, whose account is its take-over's.
	 *
	 * @return Google_Account|null
	 */
	protected function google_account() {
		if ( ! $this->is_shared_account_page() ) {
			return null;
		}

		$connection = $this->helpers->route()->connection();
		if ( null === $connection ) {
			return null;
		}

		try {
			return Google_Account::for_identity( (string) $connection->identity_id(), $this->shared_account_email() );
		} catch ( InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * What Disconnect does: on the shared Google account the other Google apps
	 * stay connected; with the `/v2` grant, Sheets' recipes stop.
	 *
	 * @return string
	 */
	protected function google_disconnect_confirmation() {
		if ( $this->is_shared_account_page() && null !== $this->helpers->route()->connection() ) {
			return $this->shared_account_disconnect_confirmation();
		}

		return sprintf(
			/* translators: %s: app name, e.g. "Gmail" */
			esc_html_x( 'Disconnects %s on this site. Its recipes stop until you sign in again.', 'Google account connection', 'uncanny-automator' ),
			esc_html( $this->google_app_name() )
		);
	}

	/**
	 * The connected account's address, '' when it is not known.
	 *
	 * @return string
	 */
	private function shared_account_email() {
		$account = $this->helpers->get_account_info();

		return is_array( $account ) && is_string( $account['email'] ?? null ) ? strtolower( trim( $account['email'] ) ) : '';
	}

	/**
	 * Once the shared Google account is connected: its details are read
	 * afresh, a take-over's display status and the Google user whose
	 * take-over opened any spreadsheet are forgotten (they describe no
	 * account this site holds), and the linked list the same
	 * Google user disconnected with comes back, then nothing is kept
	 * ({@see Google_Sheet_Kept_Spreadsheets}): the account is the connection's
	 * platform identity.
	 *
	 * @return void
	 */
	private function after_shared_account_connected() {
		$this->forget_earlier_account();
		$connection = $this->helpers->route()->connection();
		$this->restore_kept_for_shared_account( null !== $connection ? (string) $connection->identity_id() : '' );
	}

	/**
	 * What described the account before the shared Google account connected: its details, a take-over's display
	 * status and the Google user whose take-over opened any spreadsheet.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function forget_earlier_account() {
		$this->helpers->delete_account_info();
		( new Google_Sheet_Account_Sheets( $this->helpers ) )->forget_take_over();
		automator_delete_option( 'automator_google_sheets_adoption_status' );
	}

	/**
	 * The linked list the connected Google user disconnected with comes back, then nothing is kept. The account is the
	 * platform identity the sign-in returned: the same Google account always signs back in on its own identity, so
	 * the decision needs no call to Google, and an account read that fails can't cost the list.
	 *
	 * @since 8.3.0
	 *
	 * @param string $identity_id The identity of the connection Sheets uses now, '' when unknown.
	 *
	 * @return void
	 */
	private function restore_kept_for_shared_account( $identity_id ) {
		$kept_spreadsheets = new Google_Sheet_Kept_Spreadsheets();
		try {
			$kept = $kept_spreadsheets->kept_for_identity( $identity_id );
		} catch ( \RuntimeException $unread ) {
			// The kept list could not be read: it stays kept for the next sign-in.
			unset( $unread );
			return;
		}
		if ( array() !== $kept && ! $this->restore_kept_list( $kept ) ) {
			// The linked list could not be read: the kept list stays, for the next sign-in to give back.
			return;
		}
		$kept_spreadsheets->forget();
	}

	/**
	 * Disconnect on a site without the `/v2` grant. The connection Sheets uses and its identity are read first, before
	 * anything can hide or retire that connection, and then exactly that connection is disconnected through Sheets' own
	 * route, which the framework's disconnect does not look up (its row is filed under `google_sheets`, not the
	 * integration code); the platform ends its watched sheets in the same step. A disconnect the platform did not
	 * confirm stops here: Sheets stays connected, and nothing changed. Once it is confirmed, any take-over intent is fenced as on every
	 * disconnect, the linked list is kept for the Google user it was read for and emptied, and the account's picked
	 * files are forgotten when no other Google app on the site holds it. Safe to run twice.
	 *
	 * @param array $response The current response.
	 *
	 * @return array
	 * @throws Exception When the platform did not disconnect the connection.
	 */
	private function shared_account_disconnect( $response ) {
		$connection = $this->helpers->route()->connection();
		$identity   = null !== $connection ? (string) $connection->identity_id() : '';
		$service    = \Uncanny_Automator\App\Infrastructure\automator_disconnect_service();

		if ( null !== $connection && null !== $service ) {
			$result = $service->disconnect_through( $connection->connection_id(), Google_Sheet_Api_Caller::V3_ENDPOINT . '/connection' );
			if ( $result->is_failure() ) {
				throw new Exception(
					sprintf(
						/* translators: 1: app name, e.g. "Google Docs"; 2: HTTP status */
						esc_html_x( '%1$s could not be disconnected (HTTP %2$d). Please try again.', 'Google account connection', 'uncanny-automator' ),
						esc_html( $this->google_app_name() ),
						absint( $result->http_status() )
					)
				);
			}
		}

		$this->account_adoption()->before_disconnect();
		$this->keep_then_empty_linked_list(
			static function ( array $linked ) use ( $identity ) {
				return ( new Google_Sheet_Kept_Spreadsheets() )->keep_for_identity( $linked, $identity );
			}
		);
		( new Google_Sheet_Account_Sheets( $this->helpers ) )->forget_take_over();

		return $this->google_account_after_platform_disconnect( $response );
	}

	/**
	 * Only a validated OAuth callback may start a new adoption after
	 * cancellation, or give back a kept linked list. The new grant's account,
	 * read only when the take-over needs it, says whether a revoked
	 * connection's account is signing in again.
	 *
	 * @since 8.3.0
	 *
	 * @param array $credentials The new grant.
	 *
	 * @return void
	 * @throws Exception When the grant could not be saved.
	 */
	protected function store_credentials( $credentials ) {
		$this->store_legacy_oauth_credentials( $credentials );
		$saved = automator_get_option( Google_Sheet_Helpers::OPTION_KEY, array(), true );
		if ( ! is_array( $saved ) || ( $credentials['refresh_token'] ?? null ) !== ( $saved['refresh_token'] ?? null ) ) {
			throw new Exception( esc_html_x( 'Google Sheets credentials could not be saved. Please try again.', 'Google Sheet', 'uncanny-automator' ) );
		}
		$this->restore_kept_spreadsheets( $credentials );
		$this->account_adoption()->after_reconnect(
			function () {
				// The new grant's account, read afresh: what is cached may be an earlier grant's.
				$this->helpers->delete_account_info();
				return $this->helpers->signed_in_email();
			}
		);
	}

	/**
	 * Give back the linked list the same Google user disconnected with
	 * ({@see Google_Sheet_Kept_Spreadsheets}), then keep nothing: another
	 * account's sign-in forgets it.
	 *
	 * @since 8.3.0
	 *
	 * @param array $credentials The new grant.
	 *
	 * @return void
	 */
	private function restore_kept_spreadsheets( $credentials ) {
		$kept_spreadsheets = new Google_Sheet_Kept_Spreadsheets();
		try {
			$kept = $kept_spreadsheets->kept_for( $credentials, array( $this->helpers, 'connected_email' ) );
		} catch ( \RuntimeException $unread ) {
			// The kept list could not be read: it stays kept for the next sign-in.
			unset( $unread );
			return;
		}
		if ( array() !== $kept && ! $this->restore_kept_list( $kept ) ) {
			// The linked list could not be read: the kept list stays, for the next sign-in to give back.
			return;
		}
		$kept_spreadsheets->forget();
	}

	/**
	 * Set properties.
	 *
	 * While the default `/v3` connection is revoked (Google no longer accepts
	 * its account), the page is drawn disconnected, even while the site still
	 * holds its `/v2` grant: it says Sheets needs reconnecting and offers the
	 * sign-in, which replaces the grant. Sheets itself stays connected, so its
	 * actions still reach `/v3` and say to reconnect; nothing is cleared, and
	 * no account is read.
	 *
	 * @return void
	 */
	public function set_properties() {
		$this->show_connect_arrow = true;

		if ( $this->is_connected && $this->helpers->route()->is_revoked() ) {
			$this->set_is_connected( false );
			$this->set_status( '' );
			return;
		}

		// Early connection validation - only on settings page
		if ( $this->is_current_page_settings() && $this->is_connected ) {
			$this->validate_user_transient_status();
		}
	}

	/**
	 * Validate if the user is still connected by checking account info.
	 *
	 * An account that can't be read says why, in the shared caller's
	 * sentence, as Calendar's page does. Only a `/v2` sign-in Google no longer
	 * accepts (a 401) is cleared, and Sheets is drawn disconnected: a passing
	 * failure never costs the sign-in, and on `/v3` the connection is the
	 * platform's and connection sync's to keep.
	 *
	 * @return void
	 */
	public function validate_user_transient_status() {
		try {
			$this->helpers->read_account_info();
		} catch ( Exception $e ) {
			// The read met the account's refusal and revoked the row: this load draws the sign-in page, whose notice
			// says why (seen live, 2026-11-21: the page was drawn connected beside a "couldn't read" alert).
			if ( $this->helpers->route()->is_revoked() ) {
				$this->set_is_connected( false );
				$this->set_status( '' );
				return;
			}

			$this->register_alert(
				$this->get_error_alert(
					esc_html( $e->getMessage() ),
					esc_html_x( "Automator couldn't read the connected Google account", 'Google Sheets', 'uncanny-automator' )
				)
			);

			if ( 401 !== (int) $e->getCode() || $this->helpers->route()->uses_v3() ) {
				return;
			}

			// The watched sheets go first: clearing the credential fences the adoption. Nothing is disconnected
			// here, so nothing on the platform ends them.
			$this->trigger_intent()->turn_off();
			$this->helpers->clear_connection();
			$this->is_connected = false;
		}
	}

	/**
	 * Clear Google Sheets specific data once the platform confirmed the
	 * disconnect (handoff R8), before the framework clears the connection.
	 * Deleting an option twice is harmless, so it is safe to run twice.
	 *
	 * Removes the saved spreadsheet list so a freshly connected account does not
	 * inherit the previous account's selected sheets, and keeps it for the
	 * Google user who disconnected, who gets it back on signing in again
	 * ({@see Google_Sheet_Kept_Spreadsheets}). Credentials and cached account
	 * info are cleared by the framework's disconnect handler.
	 *
	 * Intentionally scoped to explicit disconnect only (not the token
	 * re-validation path in validate_user_transient_status), so re-authing the
	 * same account preserves the user's spreadsheet selections.
	 *
	 * @param array $response The current response array.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function after_platform_disconnect( $response = array(), $data = array() ) {
		if ( $this->is_shared_account_page() ) {
			return $this->shared_account_disconnect( $response );
		}

		// The take-over's identity, read before the disconnect ends it: a sign-in through the shared Google account
		// as the same account gets the list back.
		$take_over = $this->helpers->route()->connection();
		$this->account_adoption()->before_disconnect();
		$helpers = $this->helpers;
		try {
			$credentials = automator_options()->get_option_strictly( Google_Sheet_Helpers::OPTION_KEY, array() );
		} catch ( \RuntimeException $unread ) {
			// The grant that names the account could not be read: the linked list stays, and nothing is lost.
			unset( $unread );
			$credentials = null;
		}
		$identity = null !== $take_over ? (string) $take_over->identity_id() : '';
		$this->keep_then_empty_linked_list(
			static function ( array $linked ) use ( $helpers, $credentials, $identity ) {
				if ( null === $credentials ) {
					return false;
				}

				return ( new Google_Sheet_Kept_Spreadsheets() )->keep( $linked, $credentials, array( $helpers, 'connected_email' ), $identity );
			}
		);
		( new Google_Sheet_Account_Sheets( $this->helpers ) )->forget_take_over();
		return $response;
	}

	//
	// Google file picker
	//

	/**
	 * The admin picks spreadsheets, several at a time.
	 *
	 * @return array<string, bool>
	 */
	protected function google_file_picker_kinds() {
		return array( 'spreadsheet' => true );
	}

	/**
	 * Add the picked spreadsheets to the linked list, where every recipe and
	 * spreadsheet dropdown reads them: the same option, merged and de-duplicated
	 * by id the same way, each row with the facts the old picker saved under the
	 * same keys (`id`, `name`, `mimeType`, `url`).
	 *
	 * Select new sheet(s) picks through the platform's picker, so every
	 * spreadsheet picked is marked as
	 * picked to watch ({@see Google_Sheet_Helpers::picked_to_watch()}). An entry
	 * already linked that is picked again gets the mark too, and keeps the rest
	 * of what it held: picking it once is how a spreadsheet linked with the
	 * released picker gets its changes in seconds. The row triggers watch
	 * only linked sheets, so the watched sheets are sent again.
	 *
	 * @param string $pick    Always `spreadsheet`.
	 * @param array  $files   The picked spreadsheets.
	 * @param array  $binding The connection the picker started with ({@see google_file_picker_binding()}).
	 *
	 * @return bool True: the page reloads to list them.
	 * @throws Exception When the list cannot be saved.
	 */
	protected function save_google_file_picker_files( $pick, array $files, array $binding = array() ) {

		unset( $binding );

		$now    = time();
		$picked = array();

		foreach ( $files as $file ) {
			$picked[ (string) $file['id'] ] = $this->helpers->picked_to_watch(
				array(
					'id'       => $file['id'],
					'name'     => $file['name'],
					'mimeType' => $file['mime_type'],
					'url'      => $file['url'],
				),
				$now
			);
		}

		try {
			$this->helpers->change_spreadsheets(
				function ( array $linked ) use ( $picked, $now ) {
					return $this->merge_spreadsheets_options( $this->mark_picked_again( $linked, $picked, $now ), array_values( $picked ) );
				}
			);
		} catch ( \RuntimeException $unsaved ) {
			// The list could not be read or written: nothing was saved, and the linked sheets are untouched.
			unset( $unsaved );
			throw new Exception( esc_html_x( 'The spreadsheet you picked could not be saved. Please try again.', 'Google Sheets', 'uncanny-automator' ) );
		}

		$this->watchable_items_changed();

		return true;
	}

	/**
	 * The connection a picker starts with on the shared Google account: the connection Sheets' calls carry, with its
	 * account. Empty on `/v2`, whose ticket names no connection.
	 *
	 * @since 8.3.0
	 *
	 * @return array{connection_id?: string, identity_id?: string}
	 */
	protected function google_file_picker_binding() {

		$route = $this->helpers->route();
		$row   = $route->is_shared_account() ? $route->connection() : null;

		if ( null === $row || '' === (string) $row->identity_id() ) {
			return array();
		}

		return array(
			'connection_id' => $row->connection_id(),
			'identity_id'   => (string) $row->identity_id(),
		);
	}

	/**
	 * Whether the site still holds the connection a picker started with, for Sheets and the same account.
	 *
	 * @since 8.3.0
	 *
	 * @param array $binding The connection the picker started with.
	 *
	 * @return bool
	 */
	protected function google_file_picker_binding_holds( array $binding ) {

		if ( '' === (string) ( $binding['connection_id'] ?? '' ) ) {
			return true;
		}

		$row = \Uncanny_Automator\App\Infrastructure\automator_connection_registry()->get_by_connection_id( (string) $binding['connection_id'] );

		return null !== $row && 'google_sheets' === $row->integration() && (string) ( $binding['identity_id'] ?? '' ) === (string) $row->identity_id();
	}

	/**
	 * The linked list with each entry picked again marked as picked to watch,
	 * in its place and with everything else it held.
	 *
	 * @since 8.3.0
	 *
	 * @param array $spreadsheets The linked list.
	 * @param array $picked       The picked rows, by id.
	 * @param int   $now          When they were picked, as a Unix time.
	 *
	 * @return array
	 */
	private function mark_picked_again( array $spreadsheets, array $picked, $now ) {

		foreach ( $spreadsheets as $index => $spreadsheet ) {
			$id = is_array( $spreadsheet ) && is_scalar( $spreadsheet['id'] ?? null ) ? (string) $spreadsheet['id'] : '';
			if ( '' !== $id && isset( $picked[ $id ] ) ) {
				$spreadsheets[ $index ] = $this->helpers->picked_to_watch( $spreadsheet, $now );
			}
		}

		return $spreadsheets;
	}

	//
	// OAuth Trait Overrides
	//

	/**
	 * Filter the OAuth args - to add Google scopes.
	 *
	 * @param array $args
	 * @param array $data
	 *
	 * @return array
	 */
	protected function maybe_filter_oauth_args( $args, $data ) {
		$args['scope'] = implode(
			' ',
			$this->helpers->get_required_scopes()
		);
		return $args;
	}

	/**
	 * Validate access token and scopes.
	 *
	 * @param array $credentials
	 *
	 * @return array
	 * @throws Exception
	 */
	protected function validate_integration_credentials( $credentials ) {
		// Validate we have an access token.
		$token = $credentials['access_token'] ?? '';
		if ( empty( $token ) ) {
			throw new Exception( esc_html_x( 'Connection incomplete. Please try again.', 'Google Sheets', 'uncanny-automator' ) );
		}

		// Validate scopes.
		if ( $this->helpers->has_missing_scope( $credentials ) ) {
			throw new Exception(
				sprintf(
					/* translators: %s: the app, e.g. "Google Sheets" */
					esc_html_x( "Your connection to %s is incomplete. Please sign in again, tick every box on Google's screen, and allow access.", 'Google Sheets', 'uncanny-automator' ),
					esc_html( $this->get_name() )
				)
			);
		}

		return $credentials;
	}

	//
	// Abstract Templating methods
	//

	/**
	 * Display - Main panel disconnected content.
	 *
	 * @return void - Outputs HTML directly
	 */
	public function output_main_disconnected_content() {
		// Only with the grant: a site without it says so in the shared Google account's own notice, beside "Reconnect".
		if ( ! $this->is_shared_account_page() ) {
			$this->output_revoked_connection_notice( 'google_sheets' );
		}

		$this->output_disconnected_header(
			esc_html_x(
				'Connect Uncanny Automator to Google Sheets to create and update spreadsheet rows.',
				'Google Sheets',
				'uncanny-automator'
			)
		);

		// Output available recipe items.
		$this->output_available_items();

		if ( $this->is_shared_account_page() ) {
			$this->output_google_account_choices();
		}
	}

	/**
	 * Display - Bottom left disconnected content: the shared Google sign-in
	 * on a site without the `/v2` grant, else the `/v2` sign-in.
	 *
	 * @return void
	 */
	public function output_bottom_left_disconnected_content() {
		if ( $this->is_shared_account_page() ) {
			$this->output_google_account_buttons();
			return;
		}

		$this->output_oauth_connect_button();
	}

	/**
	 * Display - Main panel connected content.
	 *
	 * @return void - Outputs HTML directly
	 */
	public function output_main_connected_content() {
		$refusal = $this->account_adoption()->refusal();
		if ( '' !== $refusal ) {
			$this->alert_html(
				array(
					'content' => $refusal,
					'class'   => 'uap-spacing-bottom',
				)
			);
			// The refusal that asks for a sign-in offers it: the platform's own, as every Google app's button reads.
			if ( 'reconnect_required' === automator_get_option( 'automator_google_sheets_adoption_status', '' ) ) {
				$this->output_action_button( 'platform_sign_in', $this->get_connect_button_label(), array_merge( $this->get_connect_button_args(), array( 'class' => 'uap-settings-button-google uap-spacing-bottom' ) ) );
			}
		} elseif ( 'reconnect_required' === automator_get_option( 'automator_google_sheets_adoption_status', '' ) ) {
			$this->alert_html(
				array(
					'heading' => esc_html_x( 'Please reconnect your account to use triggers.', 'Google Sheets', 'uncanny-automator' ),
					'content' => esc_html_x( 'Your connection needs a new sign-in for triggers. Your actions keep working.', 'Google Sheets', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
		}
		$spreadsheets = $this->helpers->get_spreadsheets();

		// Enable triggers first: a long list must never push it out of sight (the lead, 2026-11-20).
		$this->output_trigger_switch();

		$this->output_google_resource_cohort( $this->spreadsheet_cohort( $spreadsheets ) );
	}

	//
	// The linked spreadsheets.
	//

	/**
	 * The tooltip over the picker button.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	private function several_sheets_hint() {
		return esc_html_x( 'Hold Shift or Ctrl (Cmd on Mac) to select several sheets.', 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * The linked spreadsheets as a cohort of {@see Google_Resource_Table}: Select new sheet(s) in its header, and
	 * each spreadsheet a row with the actions that use it and what its row triggers say.
	 *
	 * Google sends no change notices for a spreadsheet linked with the released picker, so a live row trigger on one
	 * gets its rows only at the platform's background recheck, and the row triggers don't offer it. One a live row
	 * trigger uses says to pick it again so its changes arrive in seconds; while the page offers the row triggers,
	 * every other one says to pick it again to use it in a trigger (the lead, 2026-11-24: an updated site must be told).
	 * None says it while the grant holds Google's full Drive access, which gets notices for every file.
	 *
	 * @since 8.3.0
	 *
	 * @param array|null $spreadsheets The linked list; the saved one by default.
	 *
	 * @return array
	 */
	private function spreadsheet_cohort( $spreadsheets = null ) {
		$spreadsheets = $spreadsheets ?? $this->helpers->get_spreadsheets();
		$words        = new Google_Sheet_Watch_Status();
		$offered      = $this->triggers_offered();
		$not_picked   = $this->not_picked_to_watch( $spreadsheets );
		$states       = $this->spreadsheet_trigger_states();

		$items = array();
		foreach ( $spreadsheets as $spreadsheet ) {
			$id = is_scalar( $spreadsheet['id'] ?? null ) ? (string) $spreadsheet['id'] : '';
			if ( '' === $id ) {
				continue;
			}

			$item = array(
				'id'   => $id,
				'name' => $words->visible( (string) ( $spreadsheet['name'] ?? $id ) ),
			);

			if ( isset( $not_picked[ $id ] ) && isset( $states[ $id ] ) ) {
				$item['note']      = esc_html_x( 'Pick it again with Select new sheet(s) so its changes reach your recipes sooner.', 'Google Sheets', 'uncanny-automator' );
				$item['attention'] = true;
			} elseif ( isset( $not_picked[ $id ] ) && $offered ) {
				$item['note'] = esc_html_x( 'Pick it again with Select new sheet(s) to use it in triggers.', 'Google Sheets', 'uncanny-automator' );
			}

			if ( isset( $item['note'] ) ) {
				$states[ $id ]          = $states[ $id ] ?? $this->spreadsheet_state( $item['name'] );
				$states[ $id ]['state'] = Trigger_Item_State::worse( $states[ $id ]['state'], Trigger_Item_State::AGAIN );
			}

			$items[] = $item;
		}

		return array(
			'id'        => 'spreadsheets',
			'title'     => esc_html_x( 'Linked spreadsheets', 'Google Sheets', 'uncanny-automator' ),
			'column'    => esc_html_x( 'Spreadsheet', 'Google Sheets', 'uncanny-automator' ),
			'icon'      => 'GOOGLESHEET',
			'items'     => $this->google_resource_items( $items, $states ),
			'actions'   => array(
				'SHEET_ADD_ROW_V2'    => array(
					'label' => esc_html_x( 'Create a row', 'Google Sheets', 'uncanny-automator' ),
					'meta'  => 'GSSPREADSHEET',
				),
				'SHEET_UPDATE_ROW_V2' => array(
					'label' => esc_html_x( 'Update a row', 'Google Sheets', 'uncanny-automator' ),
					'meta'  => 'GSSPREADSHEET',
				),
			),
			'triggers'  => $offered,
			'remove'    => array(
				'action'  => 'remove_spreadsheet',
				'heading' => esc_html_x( 'This action is irreversible', 'Google Sheet', 'uncanny-automator' ),
				'content' => esc_html_x( 'Are you sure you want to remove this spreadsheet?', 'Google Sheet', 'uncanny-automator' ),
				'button'  => esc_html_x( 'Confirm', 'Google Sheet', 'uncanny-automator' ),
			),
			'buttons'   => function () {
				$this->output_google_file_picker( 'spreadsheet', esc_html_x( 'Select new sheet(s)', 'Google Sheets', 'uncanny-automator' ), $this->several_sheets_hint() );
			},
			'empty'     => array(
				'type'    => 'warning',
				'heading' => esc_html_x( 'No spreadsheets found.', 'Google Sheets', 'uncanny-automator' ),
				'content' => esc_html_x( 'Please use the file picker to select spreadsheets from your Google Drive.', 'Google Sheets', 'uncanny-automator' ),
			),
			'sentences' => array(
				'revoked' => $words->revoked_all(),
				'again'   => esc_html_x( 'Pick them again with Select new sheet(s) so their changes reach your recipes sooner.', 'Google Sheets', 'uncanny-automator' ),
			),
		);
	}

	/**
	 * What the row triggers say of each spreadsheet, and, while Enable triggers is on, which linked spreadsheets are
	 * picked to watch that no live recipe uses yet: Select new sheet(s) promises the sheet a place in the table, and
	 * the lead read its absence as a failed pick (2026-11-20). While the connection is revoked they are not watched
	 * either.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array>
	 */
	private function spreadsheet_trigger_states() {
		$states = $this->trigger_item_states();
		$intent = $this->trigger_intent();

		if ( ! $intent->switch_on() ) {
			return $states;
		}

		$revoked = $intent->connection_revoked();
		$words   = new Google_Sheet_Watch_Status();

		foreach ( $this->helpers->get_watchable_spreadsheets() as $spreadsheet ) {
			$id = (string) ( $spreadsheet['id'] ?? '' );
			if ( '' === $id || isset( $states[ $id ] ) ) {
				continue;
			}

			$state            = $this->spreadsheet_state( $words->visible( (string) ( $spreadsheet['name'] ?? $id ) ) );
			$state['state']   = $revoked ? Trigger_Item_State::PAUSED : Trigger_Item_State::PICKED;
			$state['revoked'] = $revoked;
			$state['tooltip'] = $revoked
				? $words->revoked()
				: esc_html_x( 'Picked. Add a Google Sheets row trigger on it to start watching.', 'Google Sheets', 'uncanny-automator' );

			$states[ $id ] = $state;
		}

		return $states;
	}

	/**
	 * A spreadsheet's state with no trigger on it.
	 *
	 * @since 8.3.0
	 *
	 * @param string $name The spreadsheet's name.
	 *
	 * @return array{name: string, kind: string, state: string, lines: array, tooltip: string, recipes: int[], revoked: bool}
	 */
	private function spreadsheet_state( $name ) {
		return array(
			'name'    => $name,
			'kind'    => '',
			'state'   => Trigger_Item_State::NONE,
			'lines'   => array(),
			'tooltip' => '',
			'recipes' => array(),
			'revoked' => false,
		);
	}

	/**
	 * Handle spreadsheet removal via modern framework
	 *
	 * The page reloads: a removal can move rows between the groups, so the list is drawn again.
	 *
	 * @param array $response The current response array
	 * @param array $data The posted data
	 *
	 * @return array
	 */
	public function handle_remove_spreadsheet( $response = array(), $data = array() ) {
		$spreadsheet_id = $this->maybe_get_posted_row_id( $data );

		if ( empty( $spreadsheet_id ) ) {
			$response['alert'] = $this->get_error_alert(
				esc_attr_x( 'Unable to remove spreadsheet', 'Google Sheets', 'uncanny-automator' ),
				esc_html_x( 'Invalid spreadsheet ID', 'Google Sheets', 'uncanny-automator' )
			);
			return $response;
		}

		// Remove the specified spreadsheet from what the list holds now.
		$removed = false;

		try {
			$this->helpers->change_spreadsheets(
				static function ( array $current_spreadsheets ) use ( $spreadsheet_id, &$removed ) {
					$updated = array();
					foreach ( $current_spreadsheets as $spreadsheet ) {
						if ( $spreadsheet['id'] !== $spreadsheet_id ) {
							$updated[] = $spreadsheet;
						} else {
							$removed = true;
						}
					}
					return $removed ? $updated : $current_spreadsheets;
				}
			);
		} catch ( \RuntimeException $unsaved ) {
			unset( $unsaved );
			// A removal that was decided may have been written before the read that confirms it failed: the watched
			// sheets follow the list as it is now, so a retry that finds the row gone has nothing left to
			// reconcile. A list that could not be read at all decided nothing, and nothing is reconciled.
			if ( $removed ) {
				$this->watchable_items_changed();
			}
			$response['alert'] = $this->get_error_alert(
				esc_attr_x( 'Unable to remove spreadsheet', 'Google Sheets', 'uncanny-automator' ),
				esc_html_x( 'The spreadsheet could not be removed. Please try again.', 'Google Sheets', 'uncanny-automator' )
			);
			return $response;
		}

		if ( ! $removed ) {
			$response['alert'] = $this->get_error_alert(
				esc_attr_x( 'Spreadsheet not found', 'Google Sheets', 'uncanny-automator' ),
				esc_html_x( 'The specified spreadsheet could not be found', 'Google Sheets', 'uncanny-automator' )
			);
			return $response;
		}

		$this->watchable_items_changed();

		// A reload never shows a response alert: keep it for the reloaded page.
		$this->register_alert(
			$this->get_success_alert(
				esc_html_x( 'Spreadsheet removed', 'Google Sheets', 'uncanny-automator' ),
				esc_html_x( 'The spreadsheet has been successfully removed', 'Google Sheets', 'uncanny-automator' )
			)
		);
		$response['reload'] = true;

		return $response;
	}

	/**
	 * The ids of the linked spreadsheets not picked to watch; none while the grant holds Google's full Drive access.
	 *
	 * @since 8.3.0
	 *
	 * @param array $spreadsheets The linked list.
	 *
	 * @return array<string, true>
	 */
	private function not_picked_to_watch( array $spreadsheets ) {

		if ( $this->helpers->has_generic_drive_scope() ) {
			return array();
		}

		$not_picked = array();
		foreach ( $spreadsheets as $spreadsheet ) {
			if ( ! $this->helpers->is_picked_to_watch( $spreadsheet ) && is_scalar( $spreadsheet['id'] ?? null ) ) {
				$not_picked[ (string) $spreadsheet['id'] ] = true;
			}
		}

		return $not_picked;
	}

	/**
	 * Empty the linked list once its rows are kept for the account: the list is read from the database (a failed read
	 * is no empty list), handed to `$keep`, and deleted only when `$keep` confirms them kept. A list that could not
	 * be read or kept stays linked, so nothing is lost and the owner can disconnect again.
	 *
	 * @param callable $keep Takes the linked list and returns whether its rows are kept.
	 *
	 * @return void
	 */
	private function keep_then_empty_linked_list( callable $keep ) {

		// A pick saved between the snapshot and the emptying is kept too: the list is emptied only while it is still
		// the snapshot, and a changed list is kept again (rows already kept are not doubled).
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			$linked = null;

			try {
				// An unchanged result writes nothing: this is the list as the database holds it now, read under its lock.
				$this->helpers->change_spreadsheets(
					static function ( array $stored ) use ( &$linked ) {
						$linked = $stored;
						return $stored;
					}
				);

				if ( null === $linked || true !== $keep( $linked ) ) {
					return;
				}

				$emptied  = false;
				$snapshot = $linked;
				$this->helpers->change_spreadsheets(
					static function ( array $stored ) use ( $snapshot, &$emptied ) {
						if ( $stored !== $snapshot ) {
							return $stored;
						}
						$emptied = true;
						return array();
					}
				);
			} catch ( \RuntimeException $unsaved ) {
				unset( $unsaved );
				return;
			}

			if ( $emptied ) {
				return;
			}
		}
	}

	/**
	 * Merge the kept list into the linked list, under the list's lock.
	 *
	 * @param array $kept The kept rows.
	 *
	 * @return bool False when the linked list could not be read or written: nothing was changed.
	 */
	private function restore_kept_list( array $kept ) {
		try {
			$this->helpers->change_spreadsheets(
				function ( array $linked ) use ( $kept ) {
					return $this->merge_spreadsheets_options( $linked, $kept );
				}
			);
		} catch ( \RuntimeException $unsaved ) {
			unset( $unsaved );
			return false;
		}

		return true;
	}

	/**
	 * Merge the spreadsheets options.
	 *
	 * @param array $current_spreadsheets
	 * @param array $spreadsheets
	 *
	 * @return array
	 */
	private function merge_spreadsheets_options( $current_spreadsheets, $spreadsheets ) {
		$documents = array_merge( (array) $current_spreadsheets, (array) $spreadsheets );
		return $this->remove_duplicate_spreadsheets_by_id( $documents );
	}

	/**
	 * Remove duplicate spreadsheets by spreadsheet id.
	 *
	 * @param array $documents
	 *
	 * @return array
	 */
	private function remove_duplicate_spreadsheets_by_id( $documents ) {
		$unique_documents = array();
		$unique_ids       = array();

		foreach ( (array) $documents as $key => $document ) {
			if ( ! isset( $document['id'] ) ) {
				continue;
			}
			if ( ! in_array( $document['id'], $unique_ids ) ) { // phpcs:ignore WordPress.PHP.StrictInArray.MissingTrueStrict
				$unique_ids[]       = $document['id'];
				$unique_documents[] = $document;
			}
		}

		return $unique_documents;
	}
}
