<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;

/**
 * Class Google_File_Trigger_Words
 *
 * What a site owner is told about a Google file app's file triggers (Drive, Docs, Slides): the shared lines of every
 * app with platform triggers ({@see Trigger_Target_Words}) with the noun "folder" or the app's own kind of file (a
 * file, a document, a presentation), the lines of the file apps' codes on each watched file and folder (the lead's G40
 * lines, and G41's wrong-type line), and the triggers' fields and tokens. A folder's own lines are the same in every
 * app and live here; each app words the lines that name its own kind of file in its subclass, as full sentences.
 *
 * The file apps word two shared lines themselves: the license's limit, of files and folders, and a stop the customer
 * fixes.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class Google_File_Trigger_Words extends Trigger_Target_Words {

	//
	// What each app words for its own kind of file.
	//

	/**
	 * @return string The app's kind of file, translated, e.g. "document".
	 */
	abstract protected function file_noun();

	/**
	 * @return string The app's kind of file, translated, plural, e.g. "documents".
	 */
	abstract protected function file_nouns();

	/**
	 * @return string A picked file that is gone (`file_unavailable`).
	 */
	abstract public function file_unavailable();

	/**
	 * @return string A picked file the account can no longer open (`file_access_lost`).
	 */
	abstract protected function file_access_lost();

	/**
	 * @return string A watched folder holding no file of the app's kind Automator can see (`folder_no_visible_files`).
	 */
	abstract protected function no_visible_files();

	/**
	 * @param int $count How many of the account's files sit in folders Automator can't see.
	 *
	 * @return string
	 */
	abstract protected function unplaced_files( $count );

	/**
	 * @return string A picked file no longer watched, for a code with no words of its own.
	 */
	abstract protected function file_stopped();

	/**
	 * @return string A file or folder the site leaves out because it already watches as many as Automator allows.
	 */
	abstract public function over_limit();

	/**
	 * @return string The platform refused the list as a conflict (`TARGET_CONFLICT`).
	 */
	abstract protected function conflict();

	/**
	 * @return string The platform refused the list.
	 */
	abstract protected function refused();

	/**
	 * @return string The alert a save that turned the triggers on shows on the reloaded page.
	 */
	abstract public function triggers_on();

	/**
	 * @return string The lead's decision 92: what a folder trigger sees, under every field that takes a folder.
	 */
	abstract public function folder_limit();

	/**
	 * @return string The label of the field that takes a file or a folder.
	 */
	abstract public function file_field_label();

	/**
	 * The names of the tokens that name the app's kind of file.
	 *
	 * @return array{FILE_ID: string, FILE_NAME: string, FILE_MIME_TYPE: string, FILE_URL: string}
	 */
	abstract public function file_token_names();

	/**
	 * The line of a picked file that is not of the app's type (`file_wrong_type`, Docs and Slides). Drive is told
	 * every type, so it never meets it.
	 *
	 * @return string
	 */
	protected function file_wrong_type() {
		return $this->file_stopped();
	}

	//
	// A watched file's or folder's lines.
	//

	/**
	 * The lines of one watched file or folder: one for its state, none for a watched one (the Watching chip says it),
	 * and for a folder, one more when files Automator can see sit in folders it can't.
	 *
	 * @param Trigger_Target_Status $status The platform's status.
	 * @param string                $kind   'file' or 'folder'.
	 *
	 * @return string[]
	 */
	public function sentences( Trigger_Target_Status $status, $kind ) {
		$folder = 'folder' === $kind;
		$line   = $this->line( $status, $kind );
		$lines  = '' !== $line ? array( $line ) : array();

		if ( $folder && 0 < (int) $status->unplaced_files() ) {
			$lines[] = $this->unplaced_files( (int) $status->unplaced_files() );
		}

		return $lines;
	}

	/**
	 * The line of a file or folder a live recipe names that the platform reports no status for: the last sync's
	 * refusal, or that it is being set up.
	 *
	 * @param string $outcome    The last sync's outcome, '' before the first.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	public function unreported( $outcome, $error_type ) {
		$refusal = $this->sync_refusal( $outcome, $error_type );

		if ( '' !== $refusal ) {
			return $refusal;
		}

		return $this->starting();
	}

	/**
	 * Enable triggers was turned on with no connection.
	 *
	 * @return string
	 */
	public function not_connected() {
		return sprintf(
			/* translators: %s: the app, e.g. "Google Drive" */
			esc_html_x( '%s is not connected. Sign in with Google, then try again.', 'Google file apps', 'uncanny-automator' ),
			esc_html( $this->app_name() )
		);
	}

	//
	// The fields.
	//

	/**
	 * What the file-or-folder field watches and where to select one: the folder limit, then the settings page that
	 * lists the app's files and, when it is another page, Drive's, which lists the folders. Markdown: the builder
	 * renders a field's description as Markdown, so the pages are links.
	 *
	 * @param string $files_url   The app's settings page.
	 * @param string $folders_url The Google Drive settings page.
	 *
	 * @return string
	 */
	public function file_field_description( $files_url, $folders_url ) {
		if ( $files_url === $folders_url ) {
			return $this->folder_limit() . ' ' . $this->select_on( $files_url, $this->app_name() );
		}

		return $this->folder_limit() . ' ' . sprintf(
			/* translators: 1: the app, e.g. "Google Docs", 2: the opening of its settings page's link, 3: its closing, 4: the opening of the Google Drive settings page's link, 5: its closing */
			esc_html_x( 'Not listed? Pick it on the %2$s%1$s settings page%3$s, or the folder on the %4$sGoogle Drive settings page%5$s.', 'Google file apps', 'uncanny-automator' ),
			esc_html( $this->app_name() ),
			'[',
			'](' . esc_url( $files_url ) . ')',
			'[',
			'](' . esc_url( $folders_url ) . ')'
		);
	}

	/**
	 * What the folder field watches and where to select one.
	 *
	 * @param string $folders_url The Google Drive settings page.
	 *
	 * @return string
	 */
	public function folder_field_description( $folders_url ) {
		return $this->folder_limit() . ' ' . $this->select_on( $folders_url, 'Google Drive' );
	}

	/**
	 * What a trigger of this kind adds to the file field's help, '' for most. Docs and Slides say that a rename and an
	 * edit made together run both of their triggers.
	 *
	 * @param string $kind The trigger's kind, e.g. 'renamed'.
	 *
	 * @return string
	 */
	public function field_note( $kind ) {
		unset( $kind );

		return '';
	}

	/**
	 * The label of the folder field.
	 *
	 * @return string
	 */
	public function folder_field_label() {
		return esc_html_x( 'Folder', 'Google file apps', 'uncanny-automator' );
	}

	/**
	 * The names of the tokens every app's file triggers share.
	 *
	 * @return array<string, string>
	 */
	public function shared_token_names() {
		return array(
			'PARENT_FOLDER_ID'   => esc_html_x( 'Parent folder ID', 'Google file apps', 'uncanny-automator' ),
			'FILE_CREATED_AT'    => esc_html_x( 'Created at', 'Google file apps', 'uncanny-automator' ),
			'FILE_MODIFIED_AT'   => esc_html_x( 'Modified at', 'Google file apps', 'uncanny-automator' ),
			'FILE_IN_TRASH'      => esc_html_x( 'In the trash', 'Google file apps', 'uncanny-automator' ),
			'PREVIOUS_NAME'      => esc_html_x( 'Previous name', 'Google file apps', 'uncanny-automator' ),
			'PREVIOUS_FOLDER_ID' => esc_html_x( 'Previous folder ID', 'Google file apps', 'uncanny-automator' ),
			'WATCHED_FOLDER_ID'  => esc_html_x( 'Watched folder ID', 'Google file apps', 'uncanny-automator' ),
		);
	}

	//
	// What the shared lines need from the file apps.
	//

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'Google';
	}

	/**
	 * @param string $kind 'file' or 'folder'.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return 'folder' === $kind ? esc_html_x( 'folder', 'Google file apps', 'uncanny-automator' ) : $this->file_noun();
	}

	/**
	 * @param string $kind 'file' or 'folder'.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return 'folder' === $kind ? esc_html_x( 'folders', 'Google file apps', 'uncanny-automator' ) : $this->file_nouns();
	}

	/**
	 * Google slow or rate limited (the platform's group D9).
	 *
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array( 'drive_unavailable', 'drive_rate_limited' );
	}

	/**
	 * The site has reached the most files and folders it may watch, in the app's words.
	 *
	 * @param string $kind Unused: the limit counts files and folders together.
	 *
	 * @return string
	 */
	protected function limit_line( $kind ) {
		unset( $kind );

		return $this->over_limit();
	}

	/**
	 * A file or folder no longer watched, for a code with no words of its own.
	 *
	 * @param string $kind 'file' or 'folder'.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return 'folder' === $kind
			? esc_html_x( 'Automator has stopped watching this folder. Check that it still exists and the connected account can open it, then save the trigger again.', 'Google file apps', 'uncanny-automator' )
			: $this->file_stopped();
	}

	/**
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return 'TARGET_CONFLICT' === $error_type ? $this->conflict() : $this->refused();
	}

	//
	// The rules.
	//

	/**
	 * The line of one file's or folder's status.
	 *
	 * @param Trigger_Target_Status $status The platform's status.
	 * @param string                $kind   'file' or 'folder'.
	 *
	 * @return string
	 */
	private function line( Trigger_Target_Status $status, $kind ) {
		$sentence = $this->reason( $status );
		if ( '' === $sentence ) {
			$sentence = $this->shared_reason( $status->reason(), $kind );
		}

		if ( '' === $sentence && $status->is_temporary() ) {
			$sentence = $this->slow();
		}

		return '' !== $sentence ? $sentence : $this->state_line( $status, $kind );
	}

	/**
	 * The words for a file apps' code, '' for a code with none.
	 *
	 * @param Trigger_Target_Status $status The platform's status.
	 *
	 * @return string
	 */
	private function reason( Trigger_Target_Status $status ) {
		switch ( $status->reason() ) {
			case 'file_unavailable':
				return $this->file_unavailable();
			case 'file_access_lost':
				return $this->file_access_lost();
			case 'file_wrong_type':
				return $this->file_wrong_type();
			case 'folder_unreachable':
				return esc_html_x( "Automator can't open this folder. Check that it still exists and the connected account can open it, then choose it again in the trigger.", 'Google file apps', 'uncanny-automator' );
			case 'folder_in_trash':
				return esc_html_x( 'This folder is in the trash in Google Drive. Restore it to keep this trigger working.', 'Google file apps', 'uncanny-automator' );
			case 'folder_partly_watched':
				return $this->partly_watched( $status->bound() );
			case 'folder_no_visible_files':
				return $this->no_visible_files();
		}

		return '';
	}

	/**
	 * A folder watched only in part, one line for each limit; no line for a limit this release does not know.
	 *
	 * @param string $bound The limit: `depth`, `subfolders` or `items`.
	 *
	 * @return string
	 */
	private function partly_watched( $bound ) {
		switch ( $bound ) {
			case 'depth':
				return esc_html_x( 'Only the top levels of this folder are watched. Pick a subfolder to watch everything in it.', 'Google file apps', 'uncanny-automator' );
			case 'subfolders':
				return esc_html_x( "Only some of this folder's subfolders are watched. Pick a smaller folder to watch every file.", 'Google file apps', 'uncanny-automator' );
			case 'items':
				return esc_html_x( 'Only some of the files in this folder are watched. Pick a smaller folder to watch every file.', 'Google file apps', 'uncanny-automator' );
		}

		return '';
	}

	/**
	 * "If you don't see it, select it on the {App} settings page.", the page a link.
	 *
	 * @param string $url The settings page.
	 * @param string $app The app the page belongs to.
	 *
	 * @return string
	 */
	private function select_on( $url, $app ) {
		return sprintf(
			/* translators: 1: the app, e.g. "Google Drive", 2: the opening of its settings page's link, 3: its closing */
			esc_html_x( "If you don't see it, select it on the %2\$s%1\$s settings page%3\$s.", 'Google file apps', 'uncanny-automator' ),
			esc_html( $app ),
			'[',
			'](' . esc_url( $url ) . ')'
		);
	}
}
