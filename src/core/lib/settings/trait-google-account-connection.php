<?php
namespace Uncanny_Automator\Settings;

use Exception;
use InvalidArgumentException;
use Uncanny_Automator\App\Infrastructure\Connections\Available_Account;
use Uncanny_Automator\App\Infrastructure\Connections\Available_Accounts_Result;
use Uncanny_Automator\App\Infrastructure\Connections\Bind_Existing_Result;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Account;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Account_Apps;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Account_Release;
use Uncanny_Automator\App\Infrastructure\Connections\Google_File;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Picked_Files_Busy_Exception;

/**
 * Google_Account_Connection
 *
 * The settings page of a Google app that shares one Google account with the
 * other Google apps on the Automator App Platform: Drive, Docs, Slides and
 * Forms ({@see Google_Account_Apps}). Each app is connected and disconnected on
 * its own; all four reach the same files.
 *
 * - Not connected: one "Use <email>" per Google account the site can attach
 *   without a consent screen (`available`, then `bind-existing`), and "Sign in
 *   with Google", which also works for a different account.
 * - Connected: the account, and "Disconnect <App>", which asks first and
 *   disconnects this app only ({@see Disconnect_Service}'s two-route rule for
 *   these apps). Both buttons are every Google app's
 *   ({@see Google_Sign_In_Buttons}).
 * - A connection that is not active: "<App> needs to be reconnected" and the
 *   one "Sign in with Google" every Google app shows, straight to Google's
 *   consent screen with nothing disconnected first, so the account's other
 *   apps come back with it; no Disconnect, which would only drop the
 *   connection's way back.
 * - After any connect the site re-reads its connection list, which is how the
 *   other apps' pages learn a reconnect brought them back.
 * - Picks go to this app's own list of the Google account's files
 *   ({@see Google_Picked_Files}); the last Google app on the site to disconnect
 *   from the account forgets every list. The connected page lists the files
 *   picked on it and the ones the app's steps made, and the folders only on a
 *   page that picks folders (Drive), whose folders every app's folder fields
 *   offer; Remove takes a file off this app's list only.
 *
 * A class that uses this also uses OAuth_App_Integration_V3 (the connect) and
 * Google_File_Picker (the picks), its helpers use
 * \Uncanny_Automator\App_Integrations\Google_App_Helpers (the account), and it calls output_google_account_choices() in
 * its disconnected main content, output_google_account_buttons() in its
 * disconnected bottom-left content, and output_google_resource_cohort( google_file_cohort( ... ) ) for each list in its
 * connected main content ({@see Google_Resource_Table}). A class that overrides before_disconnect()
 * or after_platform_disconnect() calls this trait's google_account_*() method
 * of the same step.
 *
 * Nothing here calls Google's revoke: Google revokes for the whole project,
 * Sheets included.
 *
 * @package Uncanny_Automator\Settings
 *
 * @since 8.3.0
 */
trait Google_Account_Connection {

	use Google_Sign_In_Buttons;
	use Google_Resource_Table;

	/**
	 * The account the app was connected to when a disconnect started.
	 *
	 * @var Google_Account|null
	 */
	private $google_account_leaving = null;

	//
	// The REST actions.
	//

	/**
	 * Reconnect and disconnect as a Google app needs them; every other action
	 * as the framework does it.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param mixed            $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the action fails; the admin sees its message.
	 */
	public function process_rest_request( $request, $manager ) {

		$action = (string) $request->get_param( 'action' );

		if ( 'reconnect' === $action && $manager->check_rest_permissions( $request ) ) {
			return $this->google_account_reconnect( $request, $manager );
		}

		if ( 'disconnect' === $action && $manager->check_rest_permissions( $request ) ) {
			$this->google_account_disconnect_inactive();
		}

		return parent::process_rest_request( $request, $manager );
	}

	/**
	 * REST action `use_google_account`: attach this app to a Google account the
	 * site can use without a consent screen, then re-read the connection list.
	 *
	 * @param array $response The framework's default response.
	 * @param array $data     The posted data: the account's identity id as the row id.
	 *
	 * @return array
	 */
	public function handle_use_google_account( $response = array(), $data = array() ) {

		$identity_id = sanitize_text_field( (string) $this->maybe_get_posted_row_id( $data ) );
		$account     = $this->google_available_account( $identity_id );

		if ( null === $account ) {
			$response['alert'] = $this->get_error_alert(
				esc_html_x( 'This Google account is no longer offered here. Reload the page, or connect a Google account.', 'Google account connection', 'uncanny-automator' )
			);
			return $response;
		}

		$api    = \Uncanny_Automator\App\Infrastructure\automator_platform_connections_api();
		$result = null !== $api ? $api->bind_existing( $this->google_platform_slug(), $identity_id ) : null;

		if ( null === $result || Bind_Existing_Result::OUTCOME_ATTACHED !== $result->outcome() || null === $result->connection() ) {
			$response['alert'] = $this->get_error_alert( $this->google_bind_refusal( $result ) );
			return $response;
		}

		if ( ! $this->google_store_connection( $result->connection(), $account ) ) {
			$response['alert'] = $this->get_error_alert(
				sprintf(
					/* translators: %s: app name, e.g. "Google Docs" */
					esc_html_x( '%s could not switch to that account, so it still uses the account it had. Please try again.', 'Google account connection', 'uncanny-automator' ),
					esc_html( $this->google_app_name() )
				)
			);
			return $response;
		}

		$this->google_after_connect();

		$response['reload'] = true;
		$response['alert']  = $this->get_success_alert(
			sprintf(
				/* translators: 1: app name, e.g. "Google Docs"; 2: the Google account's email */
				esc_html_x( '%1$s now uses %2$s.', 'Google account connection', 'uncanny-automator' ),
				esc_html( $this->google_app_name() ),
				esc_html( $account->external_user_label() )
			)
		);

		return $response;
	}

	/**
	 * Called by OAuth_App_Integration_V3 once the consent screen's connection is
	 * stored: re-read the list, so a reconnect that brought the account's other
	 * apps back shows on their pages.
	 *
	 * @param string $slug        The app's platform slug.
	 * @param string $identity_id The account's identity id.
	 *
	 * @return void
	 */
	protected function after_v3_oauth_connected( $slug, $identity_id ) {

		unset( $slug, $identity_id );
		$this->google_after_connect();
	}

	//
	// The framework's disconnect steps.
	//

	/**
	 * @param array $response The current response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function before_disconnect( $response = array(), $data = array() ) {
		return $this->google_account_before_disconnect( $response );
	}

	/**
	 * @param array $response The current response.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 */
	protected function after_platform_disconnect( $response = array(), $data = array() ) {
		return $this->google_account_after_platform_disconnect( $response );
	}

	/**
	 * Remember which account the app is leaving, before the platform
	 * disconnect removes its row. Safe to run twice.
	 *
	 * @param array $response The current response.
	 *
	 * @return array
	 */
	protected function google_account_before_disconnect( $response ) {

		if ( null === $this->google_account_leaving ) {
			$this->google_account_leaving = $this->google_account();
		}

		return $response;
	}

	/**
	 * The platform disconnected the app: forget the account's picked and
	 * created files when no other Google app on the site holds the account.
	 * The disconnect has happened, so a list another request is writing is
	 * left as it is, and logged.
	 *
	 * @param array $response The current response.
	 *
	 * @return array
	 */
	protected function google_account_after_platform_disconnect( $response ) {

		$account                      = $this->google_account_leaving;
		$this->google_account_leaving = null;

		if ( null === $account ) {
			return $response;
		}

		try {
			( new Google_Account_Release() )->release( $account, $this->google_platform_slug() );
		} catch ( Google_Picked_Files_Busy_Exception $e ) {
			automator_log( $this->google_app_name() . ' was disconnected, but its Google file list was busy and was kept: ' . $e->getMessage(), $this->google_app_name(), false );
		}

		return $response;
	}

	//
	// The page.
	//

	/**
	 * In the disconnected main content: a connection that needs reconnecting,
	 * or the Google accounts this app can use without a consent screen.
	 *
	 * @return void
	 */
	protected function output_google_account_choices() {

		$this->output_google_account_choice_list();

		// Google's screen shows the Drive files permission as a checkbox a new user leaves unticked (the lead, 2026-11-20).
		$this->output_subtle_panel_paragraph(
			esc_html_x( "On Google's screen, tick “See, edit, create, and delete only the specific Google Drive files you use with this app”, or Automator can't open the files you pick.", 'Google account connection', 'uncanny-automator' )
		);
	}

	/**
	 * The accounts this site's other Google apps hold, each with "Use this
	 * account", or the reconnect notice for an inactive connection.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	private function output_google_account_choice_list() {

		$inactive = $this->google_inactive_connection();

		if ( null !== $inactive ) {
			$this->alert_html(
				array(
					'type'    => 'warning',
					'heading' => esc_html_x( 'Reconnection required', 'Google account connection', 'uncanny-automator' ),
					'content' => esc_html_x( 'Google no longer accepts the connected account. Sign in with Google again, and your other Google apps on it come back too.', 'Google account connection', 'uncanny-automator' ),
					'class'   => 'uap-spacing-bottom',
				)
			);
			return;
		}

		$accounts = $this->google_available_accounts();

		if ( array() === $accounts ) {
			return;
		}

		$this->output_panel_subtitle( esc_html_x( 'Use a Google account you already connected', 'Google account connection', 'uncanny-automator' ) );

		$rows = array();

		foreach ( $accounts as $account ) {
			$rows[] = array(
				'id'      => $account->identity_id(),
				'columns' => array(
					'account' => array(
						'options' => array(
							array(
								'type' => 'text',
								'data' => '' !== $account->external_user_label() ? $account->external_user_label() : esc_html_x( 'Google account', 'Google account connection', 'uncanny-automator' ),
							),
						),
					),
					'actions' => array(
						'options' => array(
							array(
								'type' => 'button',
								'data' => array(
									'type'           => 'submit',
									'name'           => 'automator_action',
									'value'          => 'use_google_account',
									'row-submission' => true,
									'label'          => esc_html_x( 'Use this account', 'Google account connection', 'uncanny-automator' ),
									'size'           => 'small',
									'color'          => 'secondary',
								),
							),
						),
					),
				),
			);
		}

		$this->output_settings_table(
			array(
				array( 'key' => 'account' ),
				array( 'key' => 'actions' ),
			),
			$rows,
			'card'
		);
	}

	/**
	 * In the disconnected bottom-left content: "Sign in with Google", Google's
	 * button ({@see Google_Sign_In_Buttons}), whether or not a connection needs
	 * reconnecting.
	 *
	 * @return void
	 */
	protected function output_google_account_buttons() {

		// A connection that is not active gets the one sign-in every Google app shows, and no Disconnect: the sign-in
		// brings it back, and a Disconnect of a connection that is already down would only drop its way back (the
		// lead, 2026-11-21: "It says reconnect and disconnect.. which doesn't align").
		$this->output_oauth_connect_button();
	}

	/**
	 * What "Disconnect <App>" does, as it asks first: the other Google apps
	 * on the account stay connected.
	 *
	 * @return string
	 */
	protected function google_disconnect_confirmation() {
		return sprintf(
			/* translators: %s: app name, e.g. "Google Docs" */
			esc_html_x( 'Disconnects %s on this site. Your other Google apps stay connected.', 'Google account connection', 'uncanny-automator' ),
			esc_html( $this->google_app_name() )
		);
	}

	//
	// The picks.
	//

	/**
	 * The connection a picker starts with: the app's default row, with its account ({@see Google_File_Picker}).
	 * Empty while the app has none.
	 *
	 * @since 8.3.0
	 *
	 * @return array{connection_id?: string, identity_id?: string}
	 */
	protected function google_file_picker_binding() {

		$row = \Uncanny_Automator\App\Infrastructure\automator_connection_registry()->lookup_default( $this->google_platform_slug() )->connection();

		if ( null === $row || '' === (string) $row->identity_id() ) {
			return array();
		}

		return array(
			'connection_id' => $row->connection_id(),
			'identity_id'   => (string) $row->identity_id(),
		);
	}

	/**
	 * Whether the site still holds the connection a picker started with, for this app and the same account.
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

		return null !== $row && $this->google_platform_slug() === $row->integration() && (string) ( $binding['identity_id'] ?? '' ) === (string) $row->identity_id();
	}

	/**
	 * Keep a pick on this app's list of the files of the Google account the picker started with, where this app's
	 * fields read it (and every app's folder fields read Drive's folders): never the account that is the default by
	 * the time the pick comes back.
	 *
	 * @param string $pick    The kind that was picked.
	 * @param array  $files   The picked files: `id`, `name`, `mime_type`, `url`.
	 * @param array  $binding The connection the picker started with.
	 *
	 * @return bool True: the page reloads to show the pick.
	 * @throws Exception When the pick cannot be kept; asking again may keep it.
	 */
	protected function save_google_file_picker_files( $pick, array $files, array $binding = array() ) {

		unset( $pick );

		$account = '' === (string) ( $binding['connection_id'] ?? '' ) ? $this->google_account() : $this->helpers->google_account_of( (string) $binding['connection_id'] );

		if ( null === $account ) {
			throw new Exception( esc_html_x( 'The file you picked could not be saved, because this app is not connected to a Google account.', 'Google account connection', 'uncanny-automator' ) );
		}

		try {
			\Uncanny_Automator\App\Infrastructure\automator_google_picked_files()->remember_picked( $account, $this->google_platform_slug(), $files );
		} catch ( Google_Picked_Files_Busy_Exception $e ) {
			throw new Exception( esc_html_x( 'The file you picked could not be saved, because the list of picked Google files is being changed. Please try again.', 'Google account connection', 'uncanny-automator' ) );
		} catch ( InvalidArgumentException $e ) {
			throw new Exception( esc_html_x( 'Google did not confirm the file you picked. Please try again.', 'Google account connection', 'uncanny-automator' ) );
		}

		return true;
	}

	/**
	 * A list of this app's picked and made files, or of Drive's folders, as a cohort of {@see Google_Resource_Table}:
	 * its picker in the header, each file a row with Remove, and what the app's triggers say of it.
	 *
	 * @since 8.3.0
	 *
	 * @param array $args {
	 *     The list.
	 *
	 *     @type string        $id          Unique on the page.
	 *     @type string        $title       The header's title.
	 *     @type string        $description The header's sentence.
	 *     @type string        $column      The first column's header.
	 *     @type bool          $folders     Whether the list is the account's folders (Drive's) and not this app's files.
	 *     @type string        $pick        The kind the header's picker picks (one the integration declares).
	 *     @type string        $pick_label  The picker's label.
	 *     @type string        $empty       What to tell the admin when nothing is picked yet.
	 *     @type array         $actions     The app's actions that store an item ({@see Google_Resource_Table}).
	 *     @type bool          $triggers    Whether the app offers triggers.
	 *     @type array         $sentences   The groups' sentences.
	 *     @type callable|null $claims      Whether the list draws a watched target no item answers to.
	 * }
	 * @param array $states What trigger_item_states() says, by item id; none for an app with no triggers.
	 *
	 * @return array
	 */
	protected function google_file_cohort( array $args, array $states = array() ) {

		$args = $args + array(
			'description' => '',
			'folders'     => false,
			'actions'     => array(),
			'triggers'    => false,
			'sentences'   => array(),
			'claims'      => null,
			'empty'       => '',
		);

		$pick  = $args['pick'];
		$label = $args['pick_label'];

		// While the app's connection is revoked, what its triggers can't watch is said once for the list.
		if ( $args['triggers'] && ! isset( $args['sentences']['revoked'] ) ) {
			$args['sentences']['revoked'] = $this->watched_target_words()->revoked_all( $args['folders'] ? 'folder' : 'file' );
		}

		return array(
			'id'          => $args['id'],
			'title'       => $args['title'],
			'description' => $args['description'],
			'column'      => $args['column'],
			'items'       => $this->google_resource_items( $this->google_picked_items( (bool) $args['folders'] ), $states, $args['claims'] ),
			'actions'     => $args['actions'],
			'triggers'    => (bool) $args['triggers'],
			'remove'      => array(
				'action' => 'remove_google_file',
				'button' => esc_html_x( 'Remove', 'Google account connection', 'uncanny-automator' ),
			),
			'buttons'     => function () use ( $pick, $label ) {
				$this->output_google_file_picker( $pick, $label );
			},
			'empty'       => array(
				'type'    => 'info',
				'heading' => esc_html_x( 'Nothing selected yet', 'Google account connection', 'uncanny-automator' ),
				'content' => '' !== $args['empty'] ? $args['empty'] : esc_html_x( 'Select the files your recipes use.', 'Google account connection', 'uncanny-automator' ),
			),
			'sentences'   => $args['sentences'],
		);
	}

	/**
	 * REST action `remove_google_file`: take a picked or made file off this
	 * app's list, so this app no longer offers it; the other Google apps keep
	 * their own entries. A folder on Drive's page leaves every app's folder
	 * fields. A recipe that already saved the file keeps it.
	 *
	 * @param array $response The framework's default response.
	 * @param array $data     The posted data: the file's Google id as the row id.
	 *
	 * @return array
	 */
	public function handle_remove_google_file( $response = array(), $data = array() ) {

		$file_id = sanitize_text_field( (string) $this->maybe_get_posted_row_id( $data ) );
		$account = $this->google_account();
		$heading = esc_html_x( 'The file was not removed', 'Google account connection', 'uncanny-automator' );

		if ( '' === $file_id || null === $account ) {
			$response['alert'] = $this->get_error_alert( esc_html_x( 'Reload the page and try again.', 'Google account connection', 'uncanny-automator' ), $heading );
			return $response;
		}

		try {
			$removed = \Uncanny_Automator\App\Infrastructure\automator_google_picked_files()->remove( $account, $this->google_platform_slug(), $file_id );
		} catch ( Google_Picked_Files_Busy_Exception $e ) {
			$response['alert'] = $this->get_error_alert( esc_html_x( 'The list of picked Google files is being changed. Please try again.', 'Google account connection', 'uncanny-automator' ), $heading );
			return $response;
		}

		if ( null === $removed ) {
			$response['alert'] = $this->get_error_alert( esc_html_x( 'The file is no longer in the list. Reload the page to see the list as it is.', 'Google account connection', 'uncanny-automator' ), $heading );
			return $response;
		}

		// The page reloads, since a removal can move rows between the groups: a reload never shows a response alert,
		// so the page keeps it for the reloaded one.
		$this->register_alert(
			$removed->is_folder()
				? $this->get_success_alert(
					esc_html_x( 'Your Google apps on this account no longer offer it. Recipes that already use it keep it.', 'Google account connection', 'uncanny-automator' ),
					esc_html_x( 'Folder removed', 'Google account connection', 'uncanny-automator' )
				)
				: $this->get_success_alert(
					sprintf(
						/* translators: %s: app name, e.g. "Google Docs" */
						esc_html_x( '%s no longer offers it. Recipes that already use it keep it.', 'Google account connection', 'uncanny-automator' ),
						esc_html( $this->google_app_name() )
					),
					esc_html_x( 'File removed', 'Google account connection', 'uncanny-automator' )
				)
		);
		$response['reload'] = true;

		return $response;
	}

	/**
	 * The items of one list: this app's files (the ones picked on its page and the ones its steps made), or the
	 * account's folders, which Drive's page lists and every app's folder fields offer. Each carries what its Remove
	 * asks.
	 *
	 * @param bool $folders Whether to list the folders and not the files.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function google_picked_items( $folders ) {

		$account = $this->google_account();

		if ( null === $account ) {
			return array();
		}

		$store = \Uncanny_Automator\App\Infrastructure\automator_google_picked_files();
		$files = $folders ? $store->folders( $account ) : $store->files( $account, $this->google_platform_slug() );
		$items = array();

		foreach ( $files as $file ) {
			$items[] = array(
				'id'     => $file->id(),
				'name'   => $file->name(),
				'remove' => array(
					'heading' => $file->is_folder() ? esc_html_x( 'Remove this folder from the list?', 'Google account connection', 'uncanny-automator' ) : esc_html_x( 'Remove this file from the list?', 'Google account connection', 'uncanny-automator' ),
					'content' => $this->google_remove_confirmation( $file ),
				),
			);
		}

		return $items;
	}

	/**
	 * What a row's Remove asks before it takes the file off the list.
	 *
	 * @param Google_File $file The row's file or folder.
	 *
	 * @return string
	 */
	private function google_remove_confirmation( $file ) {

		if ( $file->is_folder() ) {
			return esc_html_x( 'Your Google apps on this account will no longer offer it. The folder stays in Google Drive, and recipes that already use it keep it.', 'Google account connection', 'uncanny-automator' );
		}

		return sprintf(
			/* translators: %s: app name, e.g. "Google Docs" */
			esc_html_x( '%s will no longer offer it. The file stays in Google Drive, and recipes that already use it keep it.', 'Google account connection', 'uncanny-automator' ),
			esc_html( $this->google_app_name() )
		);
	}

	//
	// The account.
	//

	/**
	 * The Google account this app is connected to, with its email when the
	 * site knows it; null when the app has no connection row. The app's
	 * helpers own the lookup ({@see \Uncanny_Automator\App_Integrations\Google_App_Helpers}).
	 *
	 * @return Google_Account|null
	 */
	protected function google_account() {

		return $this->helpers->google_account();
	}

	/**
	 * The app's default connection when it is there but not active (Google no
	 * longer accepts the account, or the connection was marked to reconnect).
	 *
	 * @return Connection|null
	 */
	private function google_inactive_connection() {

		$row = \Uncanny_Automator\App\Infrastructure\automator_connection_registry()->lookup_default( $this->google_platform_slug() )->connection();

		return null !== $row && ! $row->is_active() && ! $row->is_quarantined() ? $row : null;
	}

	/**
	 * The Google accounts this app can be attached to without a consent screen.
	 * A local site is not offered the platform's list; it attaches only the
	 * accounts it holds itself, read from its other Google apps' rows.
	 *
	 * @return array<int, Available_Account>
	 */
	private function google_available_accounts() {

		$api = \Uncanny_Automator\App\Infrastructure\automator_platform_connections_api();

		if ( null === $api ) {
			return array();
		}

		$result = $api->available( $this->google_platform_slug() );

		if ( Available_Accounts_Result::OUTCOME_LISTED === $result->outcome() ) {
			return $result->accounts();
		}

		if ( Available_Accounts_Result::OUTCOME_SITE_IS_LOCAL === $result->outcome() ) {
			return $this->google_own_accounts();
		}

		return array();
	}

	/**
	 * The Google accounts the site's other Google apps are connected to, one
	 * each, the accounts this app already uses left out.
	 *
	 * @return array<int, Available_Account>
	 */
	private function google_own_accounts() {

		$registry = \Uncanny_Automator\App\Infrastructure\automator_connection_registry();
		$slug     = $this->google_platform_slug();
		$accounts = array();

		foreach ( Google_Account_Apps::slugs() as $other ) {
			if ( $other === $slug ) {
				continue;
			}

			foreach ( $registry->list_for_integration( $other ) as $row ) {
				$identity_id = (string) $row->identity_id();

				if ( '' === $identity_id || isset( $accounts[ $identity_id ] ) || null !== $registry->get_by_identity( $slug, $identity_id ) ) {
					continue;
				}

				$metadata = $row->metadata();
				$account  = Available_Account::from_entry(
					array(
						'identity_id'              => $identity_id,
						'integration'              => Google_Account_Apps::ACCOUNT,
						'external_user_label'      => (string) ( $metadata['external_user_label'] ?? $row->label() ?? '' ),
						'external_user_name'       => $metadata['external_user_name'] ?? '',
						'external_user_avatar_url' => $metadata['external_user_avatar_url'] ?? '',
					)
				);

				if ( null !== $account ) {
					$accounts[ $identity_id ] = $account;
				}
			}
		}

		return array_values( $accounts );
	}

	/**
	 * One of the accounts on offer, by its identity id, or null.
	 *
	 * @param string $identity_id The identity id.
	 *
	 * @return Available_Account|null
	 */
	private function google_available_account( $identity_id ) {

		if ( '' === $identity_id ) {
			return null;
		}

		foreach ( $this->google_available_accounts() as $account ) {
			if ( $account->identity_id() === $identity_id ) {
				return $account;
			}
		}

		return null;
	}

	/**
	 * Keep the attached connection as this app's default row. A row for the
	 * same account is replaced, so its stale id and signature never stay: the
	 * old row goes only together with the new row's insert and the other
	 * defaults' demotion ({@see Connection_Registry::store_replacing()}), so a
	 * row the database does not take leaves every row and default as they
	 * were. The row keeps the account's label, name and photo as the
	 * attachment gives them, and as the account was offered where the
	 * attachment omits one.
	 *
	 * @param \Uncanny_Automator\App\Infrastructure\Connections\Platform_Connection $connection The attachment.
	 * @param Available_Account                                                  $account    The account as it was offered.
	 *
	 * @return bool Whether the row was stored.
	 */
	private function google_store_connection( $connection, $account ) {

		$registry = \Uncanny_Automator\App\Infrastructure\automator_connection_registry();
		$slug     = $this->google_platform_slug();
		$existing = $registry->get_by_identity( $slug, $connection->identity_id() );

		$stored = $registry->store_replacing(
			null === $existing ? 0 : $existing->id(),
			array(
				'connection_id'        => $connection->connection_id(),
				'connection_signature' => $connection->connection_signature(),
				'identity_id'          => $connection->identity_id(),
				'integration'          => $slug,
				'platform_version'     => Connection::PLATFORM_VERSION_V3,
				'metadata'             => $connection->external_user()->completed_by( $account->external_user() )->into( array() ),
				'is_default'           => true,
			)
		);

		if ( 0 === $stored ) {
			return false;
		}

		$this->helpers->clear_account_info_cache();

		return true;
	}

	/**
	 * After any connect: owe a sync of the connection list.
	 *
	 * @return void
	 */
	private function google_after_connect() {

		$sync = \Uncanny_Automator\App\Infrastructure\automator_connection_sync();

		if ( null !== $sync ) {
			$sync->request();
		}
	}

	/**
	 * Reconnect: only a connection that is not active, and straight to Google's
	 * consent screen with nothing disconnected first.
	 *
	 * @param \WP_REST_Request $request The request.
	 * @param mixed            $manager The action manager.
	 *
	 * @return array
	 * @throws Exception When the connection is active.
	 */
	private function google_account_reconnect( $request, $manager ) {

		$row = \Uncanny_Automator\App\Infrastructure\automator_connection_registry()->lookup_default( $this->google_platform_slug() )->connection();

		if ( null !== $row && $row->is_active() ) {
			throw new Exception(
				sprintf(
					/* translators: %s: app name, e.g. "Google Docs" */
					esc_html_x( '%s is connected. To use another Google account, disconnect it first, then connect again.', 'Google account connection', 'uncanny-automator' ),
					esc_html( $this->google_app_name() )
				)
			);
		}

		$manager->validate_action_exists( $this, 'handle_oauth_init' );

		$data = $request->get_param( 'data' );

		return $this->handle_oauth_init( is_array( $data ) ? $data : array(), $manager );
	}

	/**
	 * Disconnect a default connection that is not active, which the framework's
	 * disconnect leaves alone (it disconnects only an active one): through the
	 * Google apps' two-route rule, so its mark to come back with the account is
	 * withdrawn. The account it held is remembered first.
	 *
	 * @return void
	 * @throws Exception When the platform did not disconnect it.
	 */
	private function google_account_disconnect_inactive() {

		$row = $this->google_inactive_connection();

		if ( null === $row ) {
			return;
		}

		$this->google_account_before_disconnect( array() );

		$service = \Uncanny_Automator\App\Infrastructure\automator_disconnect_service();

		if ( null === $service ) {
			return;
		}

		$result = $service->disconnect( $row->connection_id() );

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

	/**
	 * What the admin is told when the account could not be attached.
	 *
	 * @param Bind_Existing_Result|null $result The platform's answer, or null when it could not be asked.
	 *
	 * @return string
	 */
	private function google_bind_refusal( $result ) {

		if ( null === $result || Bind_Existing_Result::OUTCOME_UNAVAILABLE === $result->outcome() ) {
			return esc_html_x( "Automator couldn't be reached. Please try again.", 'Google account connection', 'uncanny-automator' );
		}

		return sprintf(
			/* translators: %s: app name, e.g. "Google Docs" */
			esc_html_x( 'This Google account can\'t be used for %s here. Use "Sign in with Google" instead.', 'Google account connection', 'uncanny-automator' ),
			esc_html( $this->google_app_name() )
		);
	}

	/**
	 * The app's slug on the platform, for example `google_docs`.
	 *
	 * @return string
	 */
	private function google_platform_slug() {
		return (string) $this->helpers->get_platform_slug();
	}

	/**
	 * The app's name, for example "Google Docs".
	 *
	 * @return string
	 */
	protected function google_app_name() {

		$slug = $this->google_platform_slug();

		return Google_Account_Apps::is_app( $slug ) ? Google_Account_Apps::name( $slug ) : (string) $this->get_name();
	}
}
