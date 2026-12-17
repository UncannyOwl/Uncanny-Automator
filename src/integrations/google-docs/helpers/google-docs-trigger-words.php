<?php
/**
 * Google Docs Trigger Words
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App_Integrations\Google_File_Trigger_Words;

/**
 * Class Google_Docs_Trigger_Words
 *
 * The Google Docs file triggers' own words: Drive's lines for a document (the lead's G41, following G40), the line of a picked
 * file of another type, the alert and heading of Enable triggers, the folder limit and the tokens that name a document.
 * The folders' lines are every file app's ({@see Google_File_Trigger_Words}).
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Trigger_Words extends Google_File_Trigger_Words {

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Google Docs';
	}

	/**
	 * @return string
	 */
	protected function file_noun() {
		return esc_html_x( 'document', 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function file_nouns() {
		return esc_html_x( 'documents', 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function file_unavailable() {
		return esc_html_x( "Automator can't find this document. Check that it still exists, then pick it again on this page.", 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function file_access_lost() {
		return esc_html_x( 'The connected Google account can no longer open this document. Pick it again on this page, or connect the account that owns it.', 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function file_wrong_type() {
		return esc_html_x( "This file isn't a Google Doc, so Automator can't watch it here. Pick a Google Doc, or use a Google Drive trigger.", 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function no_visible_files() {
		return esc_html_x( 'Automator is watching this folder, but sees no document in it yet. It sees only the documents it created or that you picked for it.', 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @param int $count How many of the account's documents sit in folders Automator can't see.
	 *
	 * @return string
	 */
	protected function unplaced_files( $count ) {
		return sprintf(
			/* translators: %s: a number of documents */
			esc_html( _nx( "%s document is in a folder you haven't picked, so it isn't counted here. Pick that folder too to include it.", "%s documents are in folders you haven't picked, so they aren't counted here. Pick those folders too to include them.", $count, 'Google Docs', 'uncanny-automator' ) ),
			esc_html( number_format_i18n( $count ) )
		);
	}

	/**
	 * @return string
	 */
	protected function file_stopped() {
		return esc_html_x( 'Automator has stopped watching this document. Check that it still exists, then pick it again on this page.', 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function over_limit() {
		return esc_html_x( "This site has reached its limit of watched documents and folders. Remove another trigger's document or folder to watch this one.", 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function conflict() {
		return esc_html_x( 'Another trigger on this site already watches one of these documents. Please try again shortly.', 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function refused() {
		return esc_html_x( "Triggers couldn't be turned on. Check that each recipe's document or folder still exists, then try again.", 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function triggers_on() {
		return esc_html_x( 'Google Docs triggers are now enabled.', 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * A rename and an edit made together run both of this app's triggers, which the renamed and updated triggers say.
	 *
	 * @param string $kind The trigger's kind.
	 *
	 * @return string
	 */
	public function field_note( $kind ) {
		return in_array( $kind, array( 'renamed', 'updated' ), true )
			? esc_html_x( 'A rename and an edit made together run both the “is renamed” and “is updated” triggers.', 'Google Docs', 'uncanny-automator' )
			: '';
	}

	/**
	 * @return string
	 */
	public function folder_limit() {
		return esc_html_x( 'Watches only documents you picked or Automator created, not ones added in Google Drive.', 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function file_field_label() {
		return esc_html_x( 'Document or folder', 'Google Docs', 'uncanny-automator' );
	}

	/**
	 * @return array{FILE_ID: string, FILE_NAME: string, FILE_MIME_TYPE: string, FILE_URL: string}
	 */
	public function file_token_names() {
		return array(
			'FILE_ID'        => esc_html_x( 'Document ID', 'Google Docs', 'uncanny-automator' ),
			'FILE_NAME'      => esc_html_x( 'Document name', 'Google Docs', 'uncanny-automator' ),
			'FILE_MIME_TYPE' => esc_html_x( 'Document type', 'Google Docs', 'uncanny-automator' ),
			'FILE_URL'       => esc_html_x( 'Document link', 'Google Docs', 'uncanny-automator' ),
		);
	}
}
