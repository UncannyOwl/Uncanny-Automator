<?php
/** One thing the platform found about a watched target. @package Uncanny_Automator */
declare( strict_types=1 );

namespace Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects;

/**
 * One item the platform reports about a watched target, `{reason, count, rows,
 * header}`: a warning of a target's status, or a refusal or warning of a set-up
 * check. Shown to a site, never decided on.
 *
 * `reason` is the platform's code (a lowercase word). `count` is how many rows
 * or cells it is about, `rows` the first sheet row numbers it names (at most
 * five, never cell contents), `header` the column it names. A part the platform
 * left out, or sent in another shape, reads as empty; an item without a
 * readable reason is no item.
 *
 * @since 8.3.0
 */
final class Trigger_Target_Finding {

	/** The platform names at most this many rows of an item. */
	private const MAX_ROWS = 5;

	private string $reason;
	private ?int $count;

	/** @var list<int> */
	private array $rows;

	private string $header;

	/**
	 * @param string    $reason A readable code.
	 * @param int|null  $count  A nonnegative count, or null.
	 * @param list<int> $rows   Positive row numbers, at most five.
	 * @param string    $header A readable header, or ''.
	 */
	private function __construct( string $reason, ?int $count, array $rows, string $header ) {
		$this->reason = $reason;
		$this->count  = $count;
		$this->rows   = $rows;
		$this->header = $header;
	}

	/**
	 * @param mixed $value One decoded item.
	 * @return self|null Null when the item is not an array or names no readable reason.
	 */
	public static function from_wire( $value ): ?self {
		if ( ! is_array( $value ) || ! self::is_word( $value['reason'] ?? null ) ) {
			return null;
		}

		return new self( $value['reason'], self::count_of( $value['count'] ?? null ), self::rows_of( $value['rows'] ?? null ), self::header_of( $value['header'] ?? null ) );
	}

	/**
	 * The readable items of a decoded list, in order.
	 *
	 * @param mixed $value A decoded list of items.
	 * @return list<self>
	 */
	public static function list_from_wire( $value ): array {
		if ( ! is_array( $value ) || array_values( $value ) !== $value ) {
			return array();
		}

		$items = array();
		foreach ( $value as $item ) {
			$finding = self::from_wire( $item );
			if ( null !== $finding ) {
				$items[] = $finding;
			}
		}

		return $items;
	}

	/** @return string The platform's code. */
	public function reason(): string {
		return $this->reason;
	}

	/** @return int|null How many rows or cells the item is about, null when not said. */
	public function count(): ?int {
		return $this->count;
	}

	/** @return list<int> The first sheet row numbers the item names. */
	public function rows(): array {
		return $this->rows;
	}

	/** @return string The column the item names, '' when none. */
	public function header(): string {
		return $this->header;
	}

	/** @return array{reason:string,count:int|null,rows:list<int>,header:string|null} The item in its wire shape; from_wire() reads it back. */
	public function to_array(): array {
		return array(
			'reason' => $this->reason,
			'count'  => $this->count,
			'rows'   => $this->rows,
			'header' => '' === $this->header ? null : $this->header,
		);
	}

	/**
	 * A platform code or state: a lowercase word.
	 *
	 * @param mixed $value Decoded value.
	 * @return bool
	 */
	public static function is_word( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/\A[a-z_]{1,64}\z/', $value );
	}

	/**
	 * @param mixed $value Decoded value.
	 * @return int|null A nonnegative integer, else null.
	 */
	public static function count_of( $value ): ?int {
		return is_int( $value ) && 0 <= $value ? $value : null;
	}

	/**
	 * @param mixed $value Decoded value.
	 * @return list<int> The first five of a list of positive integers; anything else is none.
	 */
	public static function rows_of( $value ): array {
		if ( ! is_array( $value ) || array_values( $value ) !== $value ) {
			return array();
		}
		foreach ( $value as $row ) {
			if ( ! is_int( $row ) || 1 > $row ) {
				return array();
			}
		}

		return array_slice( $value, 0, self::MAX_ROWS );
	}

	/**
	 * A header exactly as written: bounded UTF-8 with no control character.
	 *
	 * @param mixed $value Decoded value.
	 * @return string The header, '' when unreadable.
	 */
	public static function header_of( $value ): string {
		return is_string( $value ) && '' !== $value && 255 >= strlen( $value )
			&& 1 === preg_match( '//u', $value ) && 0 === preg_match( '/[\x00-\x1f\x7f]/', $value ) ? $value : '';
	}
}
