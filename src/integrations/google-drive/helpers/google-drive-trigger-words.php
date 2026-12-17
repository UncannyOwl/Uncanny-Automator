<?php
/**
 * Google Drive Trigger Words
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

use Uncanny_Automator\App_Integrations\Google_File_Trigger_Words;

/**
 * Class Google_Drive_Trigger_Words
 *
 * The Google Drive file triggers' own words: the lines that name a file (the lead's G40), the alert and heading of
 * Enable triggers, decision 92's folder limit and the tokens that name a file. The folders' lines are every file app's
 * ({@see Google_File_Trigger_Words}).
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_Trigger_Words extends Google_File_Trigger_Words {

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Google Drive';
	}

	/**
	 * @return string
	 */
	protected function file_noun() {
		return esc_html_x( 'file', 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function file_nouns() {
		return esc_html_x( 'files', 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function file_unavailable() {
		return esc_html_x( "Automator can't find this file. Check that it still exists, then pick it again on this page.", 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function file_access_lost() {
		return esc_html_x( 'The connected Google account can no longer open this file. Pick it again on this page, or connect the account that owns it.', 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function no_visible_files() {
		return esc_html_x( 'Automator is watching this folder, but sees no file in it yet. It sees only the files it created or that you picked for it.', 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @param int $count How many of the account's files sit in folders Automator can't see.
	 *
	 * @return string
	 */
	protected function unplaced_files( $count ) {
		return sprintf(
			/* translators: %s: a number of files */
			esc_html( _nx( "%s file is in a folder you haven't picked, so it isn't counted here. Pick that folder too to include it.", "%s files are in folders you haven't picked, so they aren't counted here. Pick those folders too to include them.", $count, 'Google Drive', 'uncanny-automator' ) ),
			esc_html( number_format_i18n( $count ) )
		);
	}

	/**
	 * @return string
	 */
	protected function file_stopped() {
		return esc_html_x( 'Automator has stopped watching this file. Check that it still exists, then pick it again on this page.', 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function over_limit() {
		return esc_html_x( "This site has reached its limit of watched files and folders. Remove another trigger's file or folder to watch this one.", 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function conflict() {
		return esc_html_x( 'Another trigger on this site already watches one of these files. Please try again shortly.', 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function refused() {
		return esc_html_x( "Triggers couldn't be turned on. Check that each recipe's file or folder still exists, then try again.", 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function triggers_on() {
		return esc_html_x( 'Google Drive triggers are now enabled.', 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function folder_limit() {
		return esc_html_x( 'Watches only files you picked or Automator created, not ones added in Google Drive.', 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function file_field_label() {
		return esc_html_x( 'File or folder', 'Google Drive', 'uncanny-automator' );
	}

	/**
	 * @return array{FILE_ID: string, FILE_NAME: string, FILE_MIME_TYPE: string, FILE_URL: string}
	 */
	public function file_token_names() {
		return array(
			'FILE_ID'        => esc_html_x( 'File ID', 'Google Drive', 'uncanny-automator' ),
			'FILE_NAME'      => esc_html_x( 'File name', 'Google Drive', 'uncanny-automator' ),
			'FILE_MIME_TYPE' => esc_html_x( 'File type', 'Google Drive', 'uncanny-automator' ),
			'FILE_URL'       => esc_html_x( 'File link', 'Google Drive', 'uncanny-automator' ),
		);
	}
}
