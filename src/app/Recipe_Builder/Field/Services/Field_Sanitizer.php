<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Recipe_Builder\Field\Services;

use Uncanny_Automator\App\Recipe_Builder\Field\Field;
use Uncanny_Automator\App\Recipe_Builder\Field\Enums\Field_Types;
use Uncanny_Automator\App\Recipe_Builder\Field\Services\Utilities\Text_Value_Sanitizer;
use Uncanny_Automator\App\Events\Dispatcher;

/**
 * Field Sanitizer Service.
 *
 * Handles WordPress-specific sanitization for field values.
 * Separates WordPress dependencies from pure domain logic.
 *
 * Field type transformation (textarea → markdown/html) is handled
 * at the transport layer. This sanitizer receives pre-resolved types
 * and applies the automator_field_type filter for all transports.
 *
 * @since 7.0
 */
class Field_Sanitizer {

	/**
	 * A JSON string literal: a quote, then any run of characters other than a
	 * quote or backslash, or a backslash and the character it escapes, then a
	 * quote. Possessive, so a long string cannot exhaust the backtrack limit.
	 *
	 * @var string
	 */
	private const JSON_STRING_PATTERN = '/"(?:[^"\\\\]++|\\\\.)*+"/s';

	/**
	 * Sanitize field value based on type.
	 *
	 * Applies appropriate WordPress sanitization based on the field type.
	 * Token handling is type-specific: some sanitizers preserve tokens
	 * (like sanitize_text_field), while others would destroy them
	 * (like sanitize_email, esc_url_raw, intval).
	 *
	 * Field type transformation (textarea → markdown/html) is expected to be
	 * done before calling this method. The automator_field_type filter allows
	 * overriding the field type for all transports.
	 *
	 * @param Field  $field     Field component.
	 * @param string $transport Transport identifier (e.g., 'rest', 'mcp').
	 *
	 * @return mixed Sanitized value.
	 */
	public function sanitize_value( Field $field, string $transport ) {
		$field_value = $field->get_value();
		$value       = $field_value->get_value();
		$has_tokens  = $field_value->contains_automator_token();

		$field_type = $field->get_type();
		$type_value = $field_type->get_value();

		$field_code = $field->get_code();

		/**
		 * Filters the field type before sanitization.
		 *
		 * Allows overriding the field type for all transports.
		 * Field type transformation at the transport layer (e.g., REST)
		 * should be done before fields reach the sanitizer.
		 *
		 * @since 7.0
		 *
		 * @param string $type       The field type (e.g., 'text', 'textarea', 'markdown', 'html').
		 * @param string $field_code The field code.
		 * @param Field  $field      The Field object.
		 * @param string $transport  The transport identifier ('rest', 'mcp').
		 */
		$type_value = Dispatcher::filter(
			'automator_field_type',
			$type_value,
			$field_code,
			$field,
			$transport
		);

		/**
		 * Filters the field type for a specific field code.
		 *
		 * Dynamic hook that allows field-code-specific type overrides.
		 * Follows WordPress pattern (e.g., pre_update_option_{$option}).
		 *
		 * @since 7.0
		 *
		 * @param string $type      The field type (e.g., 'text', 'textarea', 'markdown', 'html').
		 * @param Field  $field     The Field object.
		 * @param string $transport The transport identifier ('rest', 'mcp').
		 */
		$type_value = Dispatcher::filter(
			"automator_field_type_{$field_code}",
			$type_value,
			$field,
			$transport
		);

		$sanitized = $this->sanitize_by_type( $value, $type_value, $has_tokens );

		/**
		 * Filters the sanitized field value before it's processed.
		 *
		 * Allows third-party plugins and internal code to customize
		 * sanitization logic for specific transports or use cases.
		 *
		 * @since 7.0
		 *
		 * @param mixed  $sanitized  The sanitized value.
		 * @param mixed  $original   The original value before sanitization.
		 * @param string $type       The resolved field type (may be 'markdown' or 'html').
		 * @param string $field_code The field code (meta key).
		 * @param string $transport  The transport identifier (e.g., 'rest', 'mcp').
		 * @param Field  $field      The field object (for advanced use).
		 */
		$sanitized = Dispatcher::filter(
			'automator_field_value_sanitized',
			$sanitized,
			$value,
			$type_value,
			$field_code,
			$transport,
			$field
		);

		/**
		 * Filters the sanitized value for a specific field code.
		 *
		 * Dynamic hook that allows field-code-specific value modifications.
		 * Follows WordPress pattern (e.g., pre_update_option_{$option}).
		 *
		 * @since 7.0
		 *
		 * @param mixed  $sanitized The sanitized value.
		 * @param mixed  $original  The original value before sanitization.
		 * @param string $type      The resolved field type.
		 * @param string $transport The transport identifier (e.g., 'rest', 'mcp').
		 * @param Field  $field     The field object (for advanced use).
		 */
		return Dispatcher::filter(
			"automator_field_value_sanitized_{$field_code}",
			$sanitized,
			$value,
			$type_value,
			$transport,
			$field
		);
	}

	/**
	 * Process field value for config output.
	 *
	 * Handles repeater encoding and applies WordPress filters.
	 *
	 * @param Field  $field     Field component.
	 * @param string $transport Transport identifier (e.g., 'rest', 'mcp').
	 *
	 * @return mixed Processed value ready for config.
	 */
	public function process_value( Field $field, string $transport ) {
		$value = $this->sanitize_value( $field, $transport );

		$field_type = $field->get_type();
		$type_value = $field_type->get_value();

		// Repeater fields need JSON encoding if they're arrays.
		if ( Field_Types::REPEATER === $type_value && is_array( $value ) ) {
			$value = wp_json_encode( $value );
		}

		// The processed value stays wire-format: no wp_slash() here. Storage
		// slash compensation (update_post_meta() unslashes) is owned by the
		// stores — Json_String_Repair::slash_for_storage() in the action and
		// trigger stores. Pre-slashing at this layer hands the validator and
		// the update-before filters an undecodable JSON string.

		$field_code = $field->get_code();

		/**
		 * Filters the processed field value before it's added to config.
		 *
		 * Allows third-party plugins and internal code to customize
		 * value processing for specific transports or use cases.
		 * Useful for populating values from WordPress database or
		 * applying custom transformations.
		 *
		 * @since 7.0
		 *
		 * @param mixed  $value      The processed value.
		 * @param string $type       The field type.
		 * @param string $transport  The transport identifier (e.g., 'rest', 'mcp').
		 * @param Field  $field      The field object.
		 * @param string $field_code The field code.
		 */
		$value = Dispatcher::filter(
			'automator_field_value_processed',
			$value,
			$type_value,
			$transport,
			$field,
			$field_code
		);

		/**
		 * Filters the processed value for a specific field code.
		 *
		 * Dynamic hook that allows field-code-specific processing modifications.
		 * Follows WordPress pattern (e.g., pre_update_option_{$option}).
		 *
		 * @since 7.0
		 *
		 * @param mixed  $value     The processed value.
		 * @param string $type      The field type.
		 * @param string $transport The transport identifier (e.g., 'rest', 'mcp').
		 * @param Field  $field     The field object.
		 */
		return Dispatcher::filter(
			"automator_field_value_processed_{$field_code}",
			$value,
			$type_value,
			$transport,
			$field
		);
	}

	/**
	 * Sanitize value based on field type.
	 *
	 * Token handling is type-specific:
	 * - Types where sanitizer would DESTROY tokens (email, url, int, float, checkbox/radio):
	 *   Apply safe sanitization that strips HTML but preserves tokens.
	 * - Types where sanitizer is SAFE with tokens (text, textarea):
	 *   Always sanitize - Text_Value_Sanitizer preserves {{token}} patterns
	 *   and percent escapes, and strips everything sanitize_text_field() does.
	 * - Types that return as-is (html, markdown, select, repeater arrays):
	 *   No sanitization applied.
	 * - Repeater strings (the rows as JSON): cleaned whole as one line; when that
	 *   cleaning reached across their JSON strings, each string is cleaned on
	 *   its own instead.
	 *
	 * @param mixed  $value      The value to sanitize.
	 * @param string $field_type The field type.
	 * @param bool   $has_tokens Whether the value contains Automator tokens.
	 *
	 * @return mixed Sanitized value.
	 */
	private function sanitize_by_type( $value, string $field_type, bool $has_tokens = false ) {
		switch ( $field_type ) {
			// Internal types - preserve content without sanitization.
			case Field_Types::MARKDOWN:
			case Field_Types::HTML:
			case Field_Types::SELECT:
				return $value;

			// Types where format-specific sanitizer would DESTROY tokens.
			// Apply safe sanitization: strip HTML tags, then sanitize_text_field.
			case Field_Types::EMAIL:
				return $has_tokens ? $this->sanitize_with_tokens( $value ) : sanitize_email( $value );

			case Field_Types::URL:
				return $has_tokens ? $this->sanitize_with_tokens( $value ) : esc_url_raw( $value );

			case Field_Types::INTEGER:
				return $has_tokens ? $this->sanitize_with_tokens( $value ) : intval( $value );

			case Field_Types::FLOAT:
				return $has_tokens ? $this->sanitize_with_tokens( $value ) : floatval( $value );

			case Field_Types::CHECKBOX:
			case Field_Types::RADIO:
				return $has_tokens ? $this->sanitize_with_tokens( $value ) : sanitize_key( $value );

			// Types where sanitizer is SAFE with tokens - always sanitize.
			case Field_Types::TEXTAREA:
				return is_string( $value ) ? $this->text()->multi_line( $value ) : $value;

			case Field_Types::REPEATER:
				// Repeater arrays are returned as-is.
				if ( is_string( $value ) ) {
					// The rows as JSON, cleaned whole.
					$cleaned = $has_tokens ? $this->sanitize_with_tokens( $value ) : $this->text()->single_line( $value );

					// Only a "<" lets that cleaning reach past a string's closing quote and
					// remove or merge cells and rows; when it did, each string is cleaned on its own.
					if ( false !== strpos( $value, '<' ) && $this->repeater_cleaning_crossed_strings( $value, $cleaned ) ) {
						return $this->sanitize_repeater_strings( $value, $has_tokens ) ?? $cleaned;
					}

					return $cleaned;
				}
				return $value;

			case Field_Types::TEXT:
			case Field_Types::DATE:
			case Field_Types::TIME:
			case Field_Types::FILE:
			default:
				return is_string( $value ) ? $this->text()->single_line( $value ) : $value;
		}
	}

	/**
	 * Whether cleaning a repeater's rows whole reached across their JSON strings.
	 *
	 * In valid JSON a "<" or ">" exists only inside a string, so a span the
	 * cleaning removes or escapes starts inside one string. Ending inside a
	 * later string, it removes or escapes that string's closing quote and the
	 * next one's opening quote, so strings merge and fewer remain. Ending at
	 * the end of the value, it leaves a string unterminated, so the result no
	 * longer decodes. The cleaning never adds a quote, and inside one string it
	 * removes an escaped quote only together with its backslash, which leaves
	 * the number of strings as it was. Rows that do not decode after the
	 * cleaning for any other reason count as crossed too. Text that is not a
	 * list of rows has nothing to repair.
	 *
	 * @since 8.3.0
	 *
	 * @param string $sent    The rows as sent.
	 * @param mixed  $cleaned The rows cleaned whole.
	 *
	 * @return bool True when the cleaning merged, removed or cut off strings.
	 */
	private function repeater_cleaning_crossed_strings( string $sent, $cleaned ): bool {
		if ( ! is_array( json_decode( $sent ) ) ) {
			return false;
		}

		if ( ! is_string( $cleaned ) || ! is_array( json_decode( $cleaned ) ) ) {
			return true;
		}

		return preg_match_all( self::JSON_STRING_PATTERN, $sent ) !== preg_match_all( self::JSON_STRING_PATTERN, $cleaned );
	}

	/**
	 * Clean each JSON string of a repeater's rows on its own, in place.
	 *
	 * Each string, keys included, leaves through sanitize_repeater_string().
	 * The text between the strings stays exactly as sent.
	 *
	 * @since 8.3.0
	 *
	 * @param string $json       The rows as JSON; it decodes to a list.
	 * @param bool   $has_tokens Whether the repeater value contains Automator tokens.
	 *
	 * @return string|null The cleaned rows, or null when a string cannot be written back or the result is not a list.
	 */
	private function sanitize_repeater_strings( string $json, bool $has_tokens ): ?string {
		$unencodable = false;

		$cleaned = preg_replace_callback(
			self::JSON_STRING_PATTERN,
			function ( array $found ) use ( $has_tokens, &$unencodable ): string {
				$literal     = $this->sanitize_repeater_string( $found[0], $has_tokens );
				$unencodable = $unencodable || null === $literal;

				// A string that cannot be written back sets the flag, and the whole-value
				// cleaning is kept instead: no string leaves here as it arrived.
				return $literal ?? '';
			},
			$json
		);

		if ( null === $cleaned || $unencodable || ! is_array( json_decode( $cleaned ) ) ) {
			return null;
		}

		return $cleaned;
	}

	/**
	 * Clean one JSON string of a repeater's rows, quotes included.
	 *
	 * The string gets the call the whole value gets. When the result is still
	 * one JSON string, the cleaning stayed inside the quotes and the result is
	 * kept. Otherwise a "<" reached past the closing quote: the string is
	 * decoded, cleaned as one line of text, as a text field's value is, and
	 * written back as JSON. A repeater cell is one line of text, and a text
	 * field keeps its tokens through that cleaning, where the token rule
	 * (sanitize_with_tokens()) would drop everything after an unmatched "<".
	 *
	 * @since 8.3.0
	 *
	 * @param string $literal    One JSON string literal, quotes included.
	 * @param bool   $has_tokens Whether the repeater value contains Automator tokens.
	 *
	 * @return string|null The cleaned literal, or null when it cannot be written back as JSON.
	 */
	private function sanitize_repeater_string( string $literal, bool $has_tokens ): ?string {
		$cleaned = $has_tokens ? $this->sanitize_with_tokens( $literal ) : $this->text()->single_line( $literal );

		if ( is_string( $cleaned ) && is_string( json_decode( $cleaned ) ) ) {
			return $cleaned;
		}

		$cell    = $this->text()->single_line( (string) json_decode( $literal ) );
		$encoded = wp_json_encode( $cell, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		return is_string( $encoded ) ? $encoded : null;
	}

	/**
	 * Safely sanitize a value that contains Automator tokens.
	 *
	 * Follows the legacy mixed-type fallback logic:
	 * - Strip HTML tags (prevents XSS)
	 * - Apply text sanitization (percent escapes kept) if no tags were present
	 *
	 * This preserves {{token}} patterns while removing dangerous content.
	 *
	 * @param mixed $value The value to sanitize.
	 *
	 * @return mixed Sanitized value.
	 */
	private function sanitize_with_tokens( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}

		$stripped = wp_strip_all_tags( $value );

		// If stripping tags resulted in same string, apply text sanitization.
		// This matches the legacy mixed-type fallback behavior.
		if ( $stripped === $value ) {
			return $this->text()->single_line( $value );
		}

		return $stripped;
	}

	/**
	 * Cleans text values; created on first use.
	 *
	 * @var Text_Value_Sanitizer|null
	 */
	private ?Text_Value_Sanitizer $text_sanitizer = null;

	/**
	 * The text cleaner that keeps percent escapes.
	 *
	 * @since 8.2.0
	 *
	 * @return Text_Value_Sanitizer
	 */
	private function text(): Text_Value_Sanitizer {
		$this->text_sanitizer = $this->text_sanitizer ?? new Text_Value_Sanitizer();

		return $this->text_sanitizer;
	}
}
