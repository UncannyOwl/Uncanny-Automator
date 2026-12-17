<?php
/**
 * Google Sheets Key Check Result
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Finding;

/**
 * What the platform's set-up check of a trigger's key columns found, or that
 * it could not run.
 *
 * The answer is `{ unique, rows, keyed, refused, warnings }`: whether every
 * keyed row has its own key, the rows under the header row, the rows whose key
 * columns are all filled, and two lists of `{ reason, count, rows, header }`.
 * A key that is not unique, or anything refused (a missing or repeated
 * header, a sheet too large), refuses the key; warnings (blank key cells, a
 * large sheet) do not. An answer without a boolean `unique` is a check that
 * did not run.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Key_Check_Result {

	/** @var bool */
	private $ran;

	/**
	 * The refusals of the check only the customer can clear (the platform's
	 * final codes for it; a repeated key is `unique: false`, never a refusal).
	 * Any other refused code reads as a check that did not run.
	 */
	private const FINAL = array( 'sheets_header_missing', 'sheets_header_duplicate', 'sheets_not_found', 'sheets_forbidden', 'sheets_unsupported_sheet', 'sheets_too_large', 'sheets_too_many_cells', 'sheets_too_wide', 'sheets_answer_too_large' );

	/** @var bool */
	private $unique;

	/** @var int|null */
	private $rows;

	/** @var int|null */
	private $keyed;

	/** @var Trigger_Target_Finding[] */
	private $refused;

	/** @var Trigger_Target_Finding[] */
	private $warnings;

	/**
	 * @param bool                     $ran      Whether the check ran.
	 * @param bool                     $unique   Whether every keyed row has its own key.
	 * @param int|null                 $rows     The rows under the header row.
	 * @param int|null                 $keyed    The rows whose key columns are all filled.
	 * @param Trigger_Target_Finding[] $refused  What refuses the key.
	 * @param Trigger_Target_Finding[] $warnings What warns about it.
	 */
	private function __construct( $ran, $unique, $rows, $keyed, array $refused, array $warnings ) {
		$this->ran      = $ran;
		$this->unique   = $unique;
		$this->rows     = $rows;
		$this->keyed    = $keyed;
		$this->refused  = $refused;
		$this->warnings = $warnings;
	}

	/**
	 * @param mixed $data The route's decoded answer.
	 *
	 * @return self A check that did not run when the answer has no boolean `unique`.
	 */
	public static function from_answer( $data ) {
		if ( ! is_array( $data ) ) {
			return self::unavailable();
		}

		$refused = Trigger_Target_Finding::list_from_wire( $data['refused'] ?? null );
		$final   = array_values(
			array_filter(
				$refused,
				static function ( Trigger_Target_Finding $item ) {
					return in_array( $item->reason(), self::FINAL, true );
				}
			)
		);

		// A refusal that is not final (Google not answering, or a code this
		// build has no rule for) means the key was not checked: the save goes
		// through with the note (decision 75), and the answer is not kept.
		if ( array() === $final && ( array() !== $refused || ! is_bool( $data['unique'] ?? null ) ) ) {
			return self::unavailable();
		}

		return new self(
			true,
			true === ( $data['unique'] ?? null ),
			Trigger_Target_Finding::count_of( $data['rows'] ?? null ),
			Trigger_Target_Finding::count_of( $data['keyed'] ?? null ),
			$final,
			Trigger_Target_Finding::list_from_wire( $data['warnings'] ?? null )
		);
	}

	/**
	 * @return self A check that could not run: no connection, no route yet, a limit, no answer in time.
	 */
	public static function unavailable() {
		return new self( false, false, null, null, array(), array() );
	}

	/** @return bool Whether the check ran. */
	public function ran() {
		return $this->ran;
	}

	/** @return bool Whether the check ran and refuses the key. */
	public function blocks() {
		return $this->ran && ( ! $this->unique || array() !== $this->refused );
	}

	/** @return int|null The rows under the header row. */
	public function rows() {
		return $this->rows;
	}

	/** @return int|null The rows whose key columns are all filled. */
	public function keyed() {
		return $this->keyed;
	}

	/** @return Trigger_Target_Finding[] What refuses the key. */
	public function refused() {
		return $this->refused;
	}

	/** @return Trigger_Target_Finding[] What warns about it. */
	public function warnings() {
		return $this->warnings;
	}
}
