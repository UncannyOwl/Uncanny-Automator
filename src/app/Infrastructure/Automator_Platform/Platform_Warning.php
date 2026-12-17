<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform;

/**
 * One step of a platform action that did not happen although the action did.
 *
 * A create whose later steps fail (a form made but not published, an upload
 * whose share link failed) answers with what it made, plus a top-level
 * `warnings` list: beside `data` on a sync answer and a polled job, beside
 * `result` on the completion callback, present only when there is one. Each
 * warning is `{ type, description }`: a type the route's contract names
 * (`PUBLISH_STATE_FAILED`, `SHARED_LINK_FAILED` …) and the vendor's status and
 * sentence.
 *
 * How an action shows a warning is the action's to decide; this only makes it
 * reachable.
 *
 * @since 8.3.0
 */
final class Platform_Warning {

	/**
	 * @var string
	 */
	private $type;

	/**
	 * @var string
	 */
	private $description;

	/**
	 * @param string $type        The warning's type.
	 * @param string $description What the vendor said.
	 */
	private function __construct( string $type, string $description ) {

		$this->type        = $type;
		$this->description = $description;
	}

	/**
	 * Read a `warnings` list; an entry without a type is dropped, and anything
	 * that is not a list reads as none.
	 *
	 * @param mixed $warnings The answer's `warnings`.
	 *
	 * @return array<int, self>
	 */
	public static function list_from( $warnings ): array {

		if ( ! is_array( $warnings ) ) {
			return array();
		}

		$list = array();

		foreach ( $warnings as $entry ) {
			$type = is_array( $entry ) && isset( $entry['type'] ) && is_string( $entry['type'] ) ? $entry['type'] : '';

			if ( '' === $type ) {
				continue;
			}

			$list[] = new self( $type, isset( $entry['description'] ) && is_string( $entry['description'] ) ? $entry['description'] : '' );
		}

		return $list;
	}

	/**
	 * The list in the answer's own shape, `{ type, description }` per warning.
	 *
	 * @param array<int, self> $warnings The warnings.
	 *
	 * @return array<int, array{type: string, description: string}>
	 */
	public static function to_arrays( array $warnings ): array {

		return array_map(
			static function ( self $warning ): array {
				return $warning->to_array();
			},
			array_values( $warnings )
		);
	}

	/**
	 * @return string The warning's type, as the route's contract names it.
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * @return string What the vendor said; '' when the platform gave nothing.
	 */
	public function description(): string {
		return $this->description;
	}

	/**
	 * @return array{type: string, description: string}
	 */
	public function to_array(): array {

		return array(
			'type'        => $this->type,
			'description' => $this->description,
		);
	}
}
