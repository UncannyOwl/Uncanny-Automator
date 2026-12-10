<?php
/**
 * Text Value Sanitizer.
 *
 * @since   8.2.0
 * @package Uncanny_Automator\App\Recipe_Builder\Field\Services\Utilities
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Recipe_Builder\Field\Services\Utilities;

/**
 * Cleans a typed text value the way WordPress does, but keeps its percent escapes.
 *
 * sanitize_text_field() and sanitize_textarea_field() end by deleting every
 * percent-encoded octet (%20, %2F ...), so a pasted URL such as
 * https://x.io/Sales%20Report.pdf is stored as https://x.io/SalesReport.pdf.
 * A recipe field never URL-decodes what it stores, and an escape is inert in
 * HTML, SQL and JSON, so that step only destroys data here.
 *
 * Every other step stays WordPress's own: invalid UTF-8, tags, lone "<",
 * line breaks, extra whitespace, and the sanitize_text_field /
 * sanitize_textarea_field filters. Before the call each "%" is written as
 * "~p" and each "~" as "~~"; after it the pairs are read back. The core steps
 * only remove whole runs from "<" to ">" and turn whitespace runs into one
 * space, so they can never split a pair or create one, and a value without a
 * percent escape comes back exactly as WordPress would return it.
 *
 * @since 8.2.0
 */
final class Text_Value_Sanitizer {

	/**
	 * What each character becomes before WordPress cleans the value.
	 *
	 * @var array<string, string>
	 */
	private const ENCODE = array(
		'~' => '~~',
		'%' => '~p',
	);

	/**
	 * What each pair becomes after WordPress cleaned the value.
	 *
	 * @var array<string, string>
	 */
	private const DECODE = array(
		'~~' => '~',
		'~p' => '%',
	);

	/**
	 * Clean a single-line value: sanitize_text_field() with escapes kept.
	 *
	 * @since 8.2.0
	 *
	 * @param string $value The typed value.
	 *
	 * @return string The cleaned value.
	 */
	public function single_line( string $value ): string {
		return strtr( sanitize_text_field( strtr( $value, self::ENCODE ) ), self::DECODE );
	}

	/**
	 * Clean a multi-line value: sanitize_textarea_field() with escapes kept.
	 *
	 * @since 8.2.0
	 *
	 * @param string $value The typed value.
	 *
	 * @return string The cleaned value.
	 */
	public function multi_line( string $value ): string {
		return strtr( sanitize_textarea_field( strtr( $value, self::ENCODE ) ), self::DECODE );
	}
}
