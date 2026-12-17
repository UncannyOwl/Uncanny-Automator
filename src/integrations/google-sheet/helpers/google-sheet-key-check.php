<?php
/**
 * Google Sheets Key Check
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Background_Read;

/**
 * The set-up check of a row trigger's key columns: asks the platform
 * (`POST /v3/google-sheets/check-key`, signed as the other `/v3` reads,
 * uncharged) whether the key columns tell the tab's rows apart, before the
 * trigger is saved.
 *
 * The platform runs the check as a background action, so it is posted with
 * `X-Automator-Async: 1` and waited for within the request: the whole check,
 * POST included, ends within BUDGET_SECONDS (a typical sheet answers in 1 to
 * 3 seconds), so a save never waits longer. It allows one
 * check at a time for a connection and at most six a minute, and answers a
 * repeat within a minute from its cache; an answer is also kept here for a
 * minute, so the field's check and the save's check of the same key ask once.
 * No Sheets connection, a limit (429), no answer in time or any other
 * failure is a check that could not run, which never refuses a save.
 *
 * verdict() turns a trigger's field values into what the Key check field and
 * a save are told.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Key_Check {

	/** The longest a field or a save waits for the check, POST included. */
	private const BUDGET_SECONDS = 8;

	/** @var Google_Sheet_Helpers */
	private $helpers;

	/** @var callable(): ?Connection */
	private $connection;

	/** @var Platform_Background_Read */
	private $reader;

	/**
	 * @param Google_Sheet_Helpers          $helpers    Reads a trigger's settings.
	 * @param callable|null                 $connection Returns the Sheets connection (Google_Sheet_Route), or null.
	 * @param Platform_Background_Read|null $reader     Posts the check and waits for its answer.
	 */
	public function __construct( Google_Sheet_Helpers $helpers, $connection = null, $reader = null ) {
		$this->helpers    = $helpers;
		$this->connection = $connection ?? static function () use ( $helpers ) {
			return $helpers->route()->connection();
		};
		$this->reader     = $reader ?? new Platform_Background_Read();
	}

	/**
	 * What the check says about a row trigger's key: a `refusal` that stops a
	 * save, else a `note` (that it could not run, its warnings, or that every
	 * row has its own key), each '' when it has nothing to say and escaped for
	 * HTML. More than three key columns are refused without asking; without a
	 * spreadsheet, a tab and a key column there is nothing to check.
	 *
	 * @param array $meta The trigger's field values.
	 *
	 * @return array{refusal: string, note: string}
	 */
	public function verdict( array $meta ) {
		$verdict     = array(
			'refusal' => '',
			'note'    => '',
		);
		$spreadsheet = isset( $meta['GSSPREADSHEET'] ) && is_string( $meta['GSSPREADSHEET'] ) ? $meta['GSSPREADSHEET'] : '';
		$tab         = $this->helpers->tab_id( $meta );
		$chosen      = $this->helpers->stored_headers( $meta['GSKEYCOLUMNS'] ?? array() );
		$words       = new Google_Sheet_Watch_Status();

		if ( '' === $spreadsheet || null === $tab || array() === $chosen ) {
			return $verdict;
		}

		if ( 3 < count( $chosen ) ) {
			$verdict['refusal'] = $words->too_many_keys();
			return $verdict;
		}

		$result             = $this->check( $spreadsheet, $tab, $this->helpers->key_headers( $meta ), $this->helpers->watched_headers( $meta ) );
		$verdict['refusal'] = $words->check_refusal( $result );
		$verdict['note']    = '' === $verdict['refusal'] ? $words->check_note( $result ) : '';

		return $verdict;
	}

	/**
	 * Check a key.
	 *
	 * @param string   $spreadsheet_id The spreadsheet.
	 * @param int      $tab_id         Google's numeric tab id.
	 * @param string[] $keys           One to three key headers, sorted in byte order.
	 * @param string[] $watched        The watched headers, up to 256.
	 *
	 * @return Google_Sheet_Key_Check_Result
	 */
	public function check( $spreadsheet_id, $tab_id, array $keys, array $watched ) {
		$connection = ( $this->connection )();
		if ( ! $connection instanceof Connection ) {
			return Google_Sheet_Key_Check_Result::unavailable();
		}

		sort( $watched, SORT_STRING );
		$body = array(
			'spreadsheet_id'  => $spreadsheet_id,
			'tab_id'          => $tab_id,
			'header_row'      => 1,
			'key_headers'     => array_values( $keys ),
			'watched_headers' => array_values( array_unique( $watched ) ),
		);

		$cache  = 'automator_gs_key_check_' . md5( wp_json_encode( array( $connection->connection_id(), $body ) ) );
		$cached = get_transient( $cache );
		if ( is_array( $cached ) ) {
			return Google_Sheet_Key_Check_Result::from_answer( $cached );
		}

		$answer = $this->reader->read( $connection, 'google-sheets/check-key', $body, self::BUDGET_SECONDS );
		if ( ! $answer->is_answered() ) {
			return Google_Sheet_Key_Check_Result::unavailable();
		}

		$result = Google_Sheet_Key_Check_Result::from_answer( $answer->data() );
		if ( $result->ran() ) {
			set_transient( $cache, $answer->data(), MINUTE_IN_SECONDS );
		}

		return $result;
	}
}
