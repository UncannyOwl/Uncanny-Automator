<?php
/**
 * Google Sheets Account Sheets
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sheets of the connected Google account, the only ones the row triggers
 * watch (the lead, 2026-11-21): the linked list, or any sheet while the site's
 * connection opens every spreadsheet.
 *
 * The linked list is the connected account's: a disconnect sets it aside for
 * that account, and only the same account gets it back
 * ({@see Google_Sheet_Kept_Spreadsheets}). A `/v2` grant whose scopes hold
 * `spreadsheets` or full Drive access opens any spreadsheet, and so does its
 * take-over, which keeps that scope. Once the grant is deleted
 * ({@see Google_Sheet_Local_Token}), the take-over's Google user is kept in
 * `automator_google_sheets_any_spreadsheet_identity`, and the connection opens
 * any spreadsheet while it is that user's; a disconnect or a new sign-in
 * forgets it.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Account_Sheets {

	/** @var Google_Sheet_Helpers */
	private $helpers;

	/**
	 * @param Google_Sheet_Helpers $helpers The site's route, grant and linked list.
	 */
	public function __construct( Google_Sheet_Helpers $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * The spreadsheets the row triggers may watch: null when the connection
	 * opens any spreadsheet, else the linked ones, by id.
	 *
	 * @return array<string, true>|null
	 */
	public function ids() {
		if ( $this->opens_any() ) {
			return null;
		}

		$ids = array();
		foreach ( $this->helpers->get_spreadsheets() as $spreadsheet ) {
			if ( is_array( $spreadsheet ) && is_scalar( $spreadsheet['id'] ?? null ) && '' !== (string) $spreadsheet['id'] ) {
				$ids[ (string) $spreadsheet['id'] ] = true;
			}
		}

		return $ids;
	}

	/**
	 * Whether the site's connection opens any spreadsheet the Google account
	 * can, not only the ones picked for it.
	 *
	 * @return bool
	 */
	public function opens_any() {
		if ( $this->helpers->route()->has_local_grant() ) {
			return $this->grant_opens_any();
		}

		$kept = automator_get_option( 'automator_google_sheets_any_spreadsheet_identity', '' );
		if ( ! is_string( $kept ) || '' === $kept ) {
			return false;
		}

		$connection = $this->helpers->route()->connection();

		return null !== $connection && hash_equals( $kept, (string) $connection->identity_id() );
	}

	/**
	 * Before the `/v2` grant is deleted: when it opens any spreadsheet, keep
	 * its take-over connection's Google user.
	 *
	 * @return void
	 */
	public function keep_take_over() {
		if ( ! $this->helpers->route()->has_local_grant() || ! $this->grant_opens_any() ) {
			return;
		}

		$connection = $this->helpers->route()->connection();
		if ( null !== $connection && '' !== (string) $connection->identity_id() ) {
			automator_update_option( 'automator_google_sheets_any_spreadsheet_identity', (string) $connection->identity_id(), false );
		}
	}

	/**
	 * Forget the take-over's Google user: a disconnect or a new sign-in ends
	 * the connection that kept the grant's scope.
	 *
	 * @return void
	 */
	public function forget_take_over() {
		automator_delete_option( 'automator_google_sheets_any_spreadsheet_identity' );
	}

	/**
	 * Whether the `/v2` grant's scopes hold `spreadsheets` or full Drive
	 * access, each matched exactly.
	 *
	 * @return bool
	 */
	private function grant_opens_any() {
		$scopes = $this->helpers->get_client_scopes();

		return is_array( $scopes ) && ( in_array( Google_Sheet_Helpers::SCOPE_SPREADSHEETS, $scopes, true ) || in_array( Google_Sheet_Helpers::LEGACY_SCOPE_DRIVE, $scopes, true ) );
	}
}
