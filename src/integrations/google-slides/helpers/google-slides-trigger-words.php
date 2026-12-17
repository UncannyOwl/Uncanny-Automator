<?php
/**
 * Google Slides Trigger Words
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App_Integrations\Google_File_Trigger_Words;

/**
 * Class Google_Slides_Trigger_Words
 *
 * The Google Slides file triggers' own words: Drive's lines for a presentation (the lead's G41, following G40), the line of a picked
 * file of another type, the alert and heading of Enable triggers, the folder limit and the tokens that name a presentation.
 * The folders' lines are every file app's ({@see Google_File_Trigger_Words}).
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Trigger_Words extends Google_File_Trigger_Words {

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Google Slides';
	}

	/**
	 * @return string
	 */
	protected function file_noun() {
		return esc_html_x( 'presentation', 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function file_nouns() {
		return esc_html_x( 'presentations', 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function file_unavailable() {
		return esc_html_x( "Automator can't find this presentation. Check that it still exists, then pick it again on this page.", 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function file_access_lost() {
		return esc_html_x( 'The connected Google account can no longer open this presentation. Pick it again on this page, or connect the account that owns it.', 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function file_wrong_type() {
		return esc_html_x( "This file isn't a Slides presentation, so Automator can't watch it here. Pick a Slides presentation, or use a Google Drive trigger.", 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function no_visible_files() {
		return esc_html_x( 'Automator is watching this folder, but sees no presentation in it yet. It sees only the presentations it created or that you picked for it.', 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @param int $count How many of the account's presentations sit in folders Automator can't see.
	 *
	 * @return string
	 */
	protected function unplaced_files( $count ) {
		return sprintf(
			/* translators: %s: a number of presentations */
			esc_html( _nx( "%s presentation is in a folder you haven't picked, so it isn't counted here. Pick that folder too to include it.", "%s presentations are in folders you haven't picked, so they aren't counted here. Pick those folders too to include them.", $count, 'Google Slides', 'uncanny-automator' ) ),
			esc_html( number_format_i18n( $count ) )
		);
	}

	/**
	 * @return string
	 */
	protected function file_stopped() {
		return esc_html_x( 'Automator has stopped watching this presentation. Check that it still exists, then pick it again on this page.', 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function over_limit() {
		return esc_html_x( "This site has reached its limit of watched presentations and folders. Remove another trigger's presentation or folder to watch this one.", 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function conflict() {
		return esc_html_x( 'Another trigger on this site already watches one of these presentations. Please try again shortly.', 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	protected function refused() {
		return esc_html_x( "Triggers couldn't be turned on. Check that each recipe's presentation or folder still exists, then try again.", 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function triggers_on() {
		return esc_html_x( 'Google Slides triggers are now enabled.', 'Google Slides', 'uncanny-automator' );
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
			? esc_html_x( 'A rename and an edit made together run both the “is renamed” and “is updated” triggers.', 'Google Slides', 'uncanny-automator' )
			: '';
	}

	/**
	 * @return string
	 */
	public function folder_limit() {
		return esc_html_x( 'Watches only presentations you picked or Automator created, not ones added in Google Drive.', 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return string
	 */
	public function file_field_label() {
		return esc_html_x( 'Presentation or folder', 'Google Slides', 'uncanny-automator' );
	}

	/**
	 * @return array{FILE_ID: string, FILE_NAME: string, FILE_MIME_TYPE: string, FILE_URL: string}
	 */
	public function file_token_names() {
		return array(
			'FILE_ID'        => esc_html_x( 'Presentation ID', 'Google Slides', 'uncanny-automator' ),
			'FILE_NAME'      => esc_html_x( 'Presentation name', 'Google Slides', 'uncanny-automator' ),
			'FILE_MIME_TYPE' => esc_html_x( 'Presentation type', 'Google Slides', 'uncanny-automator' ),
			'FILE_URL'       => esc_html_x( 'Presentation link', 'Google Slides', 'uncanny-automator' ),
		);
	}
}
