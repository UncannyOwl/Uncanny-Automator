<?php
/**
 * Google Sheets Watch Status
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Finding;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * What a site owner is told about a watched sheet: the shared lines of every
 * app with platform triggers ({@see Trigger_Target_Words}) with the noun
 * "sheet", and the lines of the Sheets codes, for the status of each sheet on
 * the settings page (sentences S1 to S12 of the lead's contract of
 * 2026-11-18), for a sync the platform refused (on the Enable triggers save
 * and on the page), and for what the set-up check of a trigger's key columns
 * found.
 *
 * Sheets words one shared line itself: the site's limit (S7, of sheets or of
 * rows). A watched sheet's warnings are its only lines: a watched sheet with
 * none says nothing, as the Watching chip says it.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Watch_Status extends Trigger_Target_Words {

	/** The most characters of a column header a sentence shows. */
	private const MAX_HEADER_LENGTH = 50;

	/**
	 * The sentences of one sheet's status: one for a sheet that is not watched,
	 * or one for each warning of a watched sheet that has words, none when it has
	 * none.
	 *
	 * @param Trigger_Target_Status $status     The platform's status.
	 * @param int                   $header_row The sheet's header row.
	 *
	 * @return string[]
	 */
	public function sentences( Trigger_Target_Status $status, $header_row = 1 ) {
		if ( Trigger_Target_Status::STATE_WATCHING === $status->state() ) {
			return $this->watching_lines( $status );
		}

		$sentence = $this->reason( $status->reason(), $status->count(), $status->rows(), $status->header(), $header_row );

		if ( '' === $sentence && $status->is_temporary() ) {
			$sentence = $this->slow();
		}

		return array( '' !== $sentence ? $sentence : $this->state_line( $status ) );
	}

	/**
	 * The line of a sheet a live recipe names that the platform reports no
	 * status for: the last sync's refusal, or that the sheet is being set up.
	 *
	 * @since 8.3.0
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
	 * The line of a sheet Automator can't open because the connected account
	 * never picked it: the platform's `sheets_not_picked`, and a sheet a live
	 * recipe names that the connected account has not linked, which the list
	 * leaves out. A deleted spreadsheet reads the same, so the last sentence
	 * covers a picker that doesn't show it.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function not_picked() {
		return esc_html_x( "Can't open this sheet. Pick it again with Select new sheet(s) and the trigger restarts. If it isn't listed, it may be deleted.", 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * The line of a sheet a live recipe names that the list leaves out because
	 * the site already watches as many as the platform takes.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function over_limit() {
		return esc_html_x( "This site has reached its limit of watched sheets. Remove another sheet's trigger to watch this one.", 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * The line of a sheet a live recipe names that the list leaves out because
	 * the platform's bounds refuse it (G23): why it can't be watched, naming
	 * the column for a header, and what to change. A reason with no words of
	 * its own says the trigger's settings can't be used.
	 *
	 * @since 8.3.0
	 *
	 * @param string $reason The bound, as Google_Sheet_Trigger_Targets::sheets() gives it.
	 * @param string $header The column, for `header`.
	 *
	 * @return string
	 */
	public function out_of_bounds( $reason, $header = '' ) {
		switch ( $reason ) {
			case 'header':
				return sprintf(
					/* translators: %s: A column header */
					esc_html_x( "This sheet can't be watched: column “%s” has a name that can't be used. Rename it, then save the trigger again.", 'Google Sheets', 'uncanny-automator' ),
					esc_html( $this->shortened( $this->visible( $header ) ) )
				);
			case 'watched_headers':
				return esc_html_x( "This sheet can't be watched: the triggers on it choose too many columns. Choose fewer columns, then save the trigger again.", 'Google Sheets', 'uncanny-automator' );
			case 'spreadsheet_id':
				return esc_html_x( "This sheet can't be watched: its spreadsheet isn't recognized. Choose the spreadsheet again, then save the trigger.", 'Google Sheets', 'uncanny-automator' );
			case 'tab_id':
				return esc_html_x( "This sheet can't be watched: its worksheet isn't recognized. Choose the worksheet again, then save the trigger.", 'Google Sheets', 'uncanny-automator' );
		}

		return esc_html_x( "This sheet can't be watched: the trigger's settings can't be used. Choose the spreadsheet, worksheet and columns again, then save the trigger.", 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * A column header of at most MAX_HEADER_LENGTH characters, a longer one
	 * cut to one fewer and ending in "…".
	 *
	 * @param string $header A visible header.
	 *
	 * @return string
	 */
	private function shortened( $header ) {
		if ( self::MAX_HEADER_LENGTH >= mb_strlen( $header, 'UTF-8' ) ) {
			return $header;
		}

		return mb_substr( $header, 0, self::MAX_HEADER_LENGTH - 1, 'UTF-8' ) . '…';
	}

	/**
	 * The sentence for one item a set-up check refused, '' for a code with no words.
	 *
	 * @param Trigger_Target_Finding $finding    The refused item.
	 * @param int                    $header_row The sheet's header row.
	 *
	 * @return string
	 */
	public function refusal( Trigger_Target_Finding $finding, $header_row = 1 ) {
		return $this->reason( $finding->reason(), $finding->count(), $finding->rows(), $finding->header(), null, $header_row );
	}

	/**
	 * Why a set-up check refuses the key, '' when it does not: the sentence of
	 * each refused item that has words, or S3 for a key that is not unique,
	 * naming the rows its `sheets_duplicate_keys` warning holds.
	 *
	 * @param Google_Sheet_Key_Check_Result $result The check's result.
	 *
	 * @return string
	 */
	public function check_refusal( Google_Sheet_Key_Check_Result $result ) {
		if ( ! $result->blocks() ) {
			return '';
		}

		$sentences = array();
		foreach ( $result->refused() as $finding ) {
			$sentence = $this->refusal( $finding );
			if ( '' !== $sentence ) {
				$sentences[ $sentence ] = $sentence;
			}
		}

		if ( array() === $sentences ) {
			$sentences[] = $this->repeated_keys( $result );
		}

		return implode( ' ', $sentences );
	}

	/**
	 * S3 for a check whose key is not unique: with the count and the first pair
	 * of rows its warning names, or without them when it names none.
	 *
	 * @param Google_Sheet_Key_Check_Result $result The check's result.
	 *
	 * @return string
	 */
	private function repeated_keys( Google_Sheet_Key_Check_Result $result ) {
		foreach ( $result->warnings() as $warning ) {
			if ( 'sheets_duplicate_keys' === $warning->reason() && 0 < (int) $warning->count() ) {
				return $this->duplicate_keys( (int) $warning->count(), $warning->rows() );
			}
		}

		return esc_html_x( 'Some rows share their key with another row. Add a key column or choose different ones.', 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * What a set-up check that does not refuse the key says: that it could not
	 * run, the warnings that have words, or that every row has its own key.
	 *
	 * @param Google_Sheet_Key_Check_Result $result The check's result.
	 *
	 * @return string
	 */
	public function check_note( Google_Sheet_Key_Check_Result $result ) {
		if ( ! $result->ran() ) {
			return esc_html_x( "We couldn't verify your key just now. You can still save, and any problem will show here.", 'Google Sheets', 'uncanny-automator' );
		}

		$sentences = array();
		foreach ( $result->warnings() as $warning ) {
			if ( 'sheets_blank_key_rows' === $warning->reason() && 0 < (int) $warning->count() ) {
				$sentences[] = $this->blank_keys( $warning->count(), $result->rows() );
			}
			if ( 'sheets_very_large' === $warning->reason() && null !== $warning->count() ) {
				$sentences[] = $this->very_large( $warning->count() );
			}
		}

		if ( array() === $sentences ) {
			return esc_html_x( 'Every row has a different key.', 'Google Sheets', 'uncanny-automator' );
		}

		return implode( ' ', $sentences );
	}

	/**
	 * More key columns than a key may have.
	 *
	 * @return string
	 */
	public function too_many_keys() {
		return esc_html_x( 'Pick one to three key columns.', 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * The rows that wait on an empty key column. With the sheet's row count, as
	 * the set-up check knows it; without, as a sheet's status says it.
	 *
	 * @param int      $count The rows with an empty key column.
	 * @param int|null $total The sheet's rows, when known.
	 *
	 * @return string
	 */
	public function blank_keys( $count, $total = null ) {
		if ( null === $total ) {
			return sprintf(
				/* translators: %s: A number of rows */
				esc_html( _nx( '%s row has an empty key column. It won\'t trigger this recipe until it is filled in.', '%s rows have an empty key column. They won\'t trigger this recipe until it is filled in.', $count, 'Google Sheets', 'uncanny-automator' ) ),
				esc_html( number_format_i18n( $count ) )
			);
		}

		return sprintf(
			/* translators: 1: A number of rows, 2: The sheet's number of rows */
			esc_html( _nx( '%1$s of %2$s rows has an empty key column. It won\'t trigger this recipe until it is filled in.', '%1$s of %2$s rows have an empty key column. They won\'t trigger this recipe until it is filled in.', $count, 'Google Sheets', 'uncanny-automator' ) ),
			esc_html( number_format_i18n( $count ) ),
			esc_html( number_format_i18n( $total ) )
		);
	}

	/**
	 * A sheet large enough to be slow to check (decision 45's warning).
	 *
	 * @param int $rows The sheet's rows.
	 *
	 * @return string
	 */
	public function very_large( $rows ) {
		return sprintf(
			/* translators: %1$s: The sheet's number of rows */
			esc_html_x( 'This sheet has %1$s rows and is nearly too large to watch. Move old rows to another tab or file to keep this trigger working.', 'Google Sheets', 'uncanny-automator' ),
			esc_html( number_format_i18n( $rows ) )
		);
	}

	/**
	 * The words of a watched sheet: its warnings that have words, none when it has none.
	 *
	 * @param Trigger_Target_Status $status The platform's status.
	 *
	 * @return string[]
	 */
	private function watching_lines( Trigger_Target_Status $status ) {
		if ( 'sheets_change_feed_blind' === $status->reason() ) {
			return array( $this->change_feed_blind() );
		}

		$sentences = array();
		foreach ( $status->warnings() as $warning ) {
			if ( 'sheets_duplicate_keys' === $warning->reason() && 0 < (int) $warning->count() ) {
				$sentences['sheets_duplicate_keys'] = $this->duplicate_keys( (int) $warning->count(), $warning->rows() );
			}
			if ( 'sheets_blank_key_rows' === $warning->reason() && 0 < (int) $warning->count() ) {
				$sentences['sheets_blank_key_rows'] = $this->blank_keys( $warning->count(), $status->count() );
			}
			if ( 'sheets_very_large' === $warning->reason() && null !== $warning->count() ) {
				$sentences['sheets_very_large'] = $this->very_large( $warning->count() );
			}
		}

		return array_values( $sentences );
	}

	/**
	 * A sheet Google's change feed can't see (platform #1278: linked with the
	 * released picker, which gave Google no per-file grant): its changes arrive
	 * late until it is picked again with the new picker (the lead's old-pick
	 * test, 2026-11-20).
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	private function change_feed_blind() {
		return esc_html_x( 'Changes to this sheet arrive late. Pick it again with Select new sheet(s) to get them sooner.', 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * The words for a code, '' for a code with none: a Sheets code, or a shared one.
	 *
	 * @param string   $reason     The platform's code.
	 * @param int|null $count      How many rows or cells.
	 * @param int[]    $rows       The first row numbers it names.
	 * @param string   $header     The column it names.
	 * @param int      $header_row The sheet's header row.
	 *
	 * @return string
	 */
	private function reason( $reason, $count, array $rows, $header, $header_row ) {
		switch ( $reason ) {
			case 'sheets_header_missing':
				return sprintf(
					/* translators: 1: A column header, 2: The header row's number */
					esc_html_x( 'The column “%1$s” is no longer in row %2$s. Rename it back, or choose the columns again.', 'Google Sheets', 'uncanny-automator' ),
					esc_html( $header ),
					esc_html( number_format_i18n( $header_row ) )
				);
			case 'sheets_header_duplicate':
				return sprintf(
					/* translators: 1: A column header, 2: The header row's number */
					esc_html_x( 'Two columns in row %2$s are named “%1$s”. Rename one so each name appears once.', 'Google Sheets', 'uncanny-automator' ),
					esc_html( $header ),
					esc_html( number_format_i18n( $header_row ) )
				);
			case 'sheets_duplicate_keys':
				return $this->duplicate_keys( (int) $count, $rows );
			case 'sheets_too_large':
				return null === $count ? $this->too_many_cells() : sprintf(
					/* translators: %1$s: The sheet's number of rows */
					esc_html_x( 'This sheet has %1$s rows, more than can be watched. Move old rows to another tab or file, then save the trigger again.', 'Google Sheets', 'uncanny-automator' ),
					esc_html( number_format_i18n( $count ) )
				);
			case 'sheets_too_many_cells':
			case 'sheets_too_wide':
			case 'sheets_answer_too_large':
				return $this->too_many_cells();
			case 'sheets_not_picked':
				// Platform #1283: a sheet never picked, on an account with neither all-spreadsheets nor full Drive access.
				return $this->not_picked();
			case 'sheets_not_found':
			case 'sheets_forbidden':
			case 'sheets_unsupported_sheet':
				return esc_html_x( "Automator can't open this tab. Check that it exists, is a normal sheet, and is shared with the connected Google account.", 'Google Sheets', 'uncanny-automator' );
			case 'sheets_row_budget':
				return $this->license_limit( true );
			case 'sheets_row_too_large':
				return sprintf(
					/* translators: %s: A row's number */
					esc_html_x( "Row %s has too much text to read. Shorten it; later changes don't run recipes until then.", 'Google Sheets', 'uncanny-automator' ),
					esc_html( number_format_i18n( $rows[0] ?? 0 ) )
				);
		}

		return $this->shared_reason( $reason );
	}

	/**
	 * S3: rows that share their key with another row, with the first two named.
	 *
	 * @param int   $count The rows that share a key.
	 * @param int[] $rows  The first row numbers.
	 *
	 * @return string
	 */
	private function duplicate_keys( $count, array $rows ) {
		if ( 2 > count( $rows ) ) {
			return sprintf(
				/* translators: %s: A number of rows */
				esc_html( _nx( '%s row shares its key with another row. Add a key column or choose different ones.', '%s rows share their key with another row. Add a key column or choose different ones.', $count, 'Google Sheets', 'uncanny-automator' ) ),
				esc_html( number_format_i18n( $count ) )
			);
		}

		return sprintf(
			/* translators: 1: A number of rows, 2: A row's number, 3: Another row's number */
			esc_html( _nx( '%1$s row shares its key with another row (first at rows %2$s and %3$s). Add a key column or choose different ones.', '%1$s rows share their key with another row (first at rows %2$s and %3$s). Add a key column or choose different ones.', $count, 'Google Sheets', 'uncanny-automator' ) ),
			esc_html( number_format_i18n( $count ) ),
			esc_html( number_format_i18n( $rows[0] ) ),
			esc_html( number_format_i18n( $rows[1] ) )
		);
	}

	/**
	 * S5: too many cells, too wide, or an answer too large.
	 *
	 * @return string
	 */
	private function too_many_cells() {
		return esc_html_x( 'This sheet is too large to watch with this many columns. Watch fewer columns, or move old rows to another tab or file.', 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * S7: the site has reached its limit of watched sheets, or of rows.
	 *
	 * @param bool $rows Whether the limit is of rows.
	 *
	 * @return string
	 */
	private function license_limit( $rows ) {
		return $rows
			? esc_html_x( "This site has reached its limit of watched rows. Remove another sheet's trigger to watch this one.", 'Google Sheets', 'uncanny-automator' )
			: esc_html_x( "This site has reached its limit of watched sheets. Remove another sheet's trigger to watch this one.", 'Google Sheets', 'uncanny-automator' );
	}

	//
	// What the shared lines need from Sheets.
	//

	/**
	 * @return string
	 */
	protected function app_name() {
		return 'Google Sheets';
	}

	/**
	 * @return string
	 */
	protected function vendor() {
		return 'Google';
	}

	/**
	 * @param string $kind Unused: Sheets watches sheets.
	 *
	 * @return string
	 */
	protected function noun( $kind ) {
		return esc_html_x( 'sheet', 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * @param string $kind Unused: Sheets watches sheets.
	 *
	 * @return string
	 */
	protected function nouns( $kind ) {
		return esc_html_x( 'sheets', 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * S11: the Sheets codes whose state another try may clear.
	 *
	 * @return string[]
	 */
	protected function slow_reasons() {
		return array( 'sheets_unavailable', 'sheets_rate_limited', 'sheets_grew', 'sheets_unauthorized', 'sheets_invalid_answer', 'sheets_layout_moved', 'sheets_deadline' );
	}

	/**
	 * S12: the Sheets codes that are the platform's to fix, and that alert its operators.
	 *
	 * @return string[]
	 */
	protected function our_reasons() {
		return array( 'sheets_key_version', 'sheets_bad_request' );
	}

	/**
	 * S7: the site has reached its limit of watched sheets.
	 *
	 * @param string $kind Unused.
	 *
	 * @return string
	 */
	protected function limit_line( $kind ) {
		unset( $kind );

		return $this->license_limit( false );
	}

	/**
	 * A sheet no longer watched, for a code with no words of its own.
	 *
	 * @param string $kind Unused.
	 *
	 * @return string
	 */
	protected function stopped( $kind ) {
		return esc_html_x( "This sheet is no longer watched. Check that the trigger's spreadsheet, worksheet and columns still exist, then save the trigger again.", 'Google Sheets', 'uncanny-automator' );
	}

	/**
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refused_sync( $error_type ) {
		return 'TARGET_CONFLICT' === $error_type
			? esc_html_x( 'Another trigger on this site already watches one of these sheets with the same key columns. Please try again shortly.', 'Google Sheets', 'uncanny-automator' )
			: esc_html_x( "Triggers couldn't be turned on. Check that each recipe's spreadsheet, worksheet and columns still exist, then try again.", 'Google Sheets', 'uncanny-automator' );
	}
}
