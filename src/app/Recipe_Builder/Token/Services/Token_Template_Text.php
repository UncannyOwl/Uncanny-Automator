<?php
/**
 * Token Template Text.
 *
 * @package Uncanny_Automator\App\Recipe_Builder\Token\Services
 * @since 8.2.0
 */

namespace Uncanny_Automator\App\Recipe_Builder\Token\Services;

/**
 * Undoes the HTML escaping of text that is, or goes into, a token name template.
 *
 * A name template is read as `{{Label:CODE}}` placeholders and `[shortcodes]`, and it has no way to
 * escape a character: a colon, a brace, a square bracket or a line break in it means something. A
 * plain name can be decoded in full; text inside a template cannot, because a decoded entity could
 * become one of those characters.
 *
 * @since 8.2.0
 */
final class Token_Template_Text {

	/**
	 * The characters HTML escaping encodes. None of them is template syntax.
	 *
	 * @var string[]
	 */
	private const ESCAPED_CHARACTERS = array( '&', '<', '>', '"', "'" );

	/**
	 * The text with its HTML escaping undone, and nothing else decoded.
	 *
	 * An entity that stands for one of the five characters escaping encodes becomes that character,
	 * however it is written: named, decimal or hexadecimal. Every other entity stays as written, so
	 * the result never holds template syntax the text did not already have.
	 *
	 * @since 8.2.0
	 *
	 * @param string $text Text as its definition escaped it.
	 *
	 * @return string
	 */
	public static function unescape( string $text ): string {
		$unescaped = preg_replace_callback(
			'/&(?:#\d+|#x[0-9a-f]+|[a-z][a-z0-9]*);/i',
			static function ( array $entity ): string {
				$character = html_entity_decode( $entity[0], ENT_QUOTES | ENT_HTML5, 'UTF-8' );

				return in_array( $character, self::ESCAPED_CHARACTERS, true ) ? $character : $entity[0];
			},
			$text
		);

		return $unescaped ?? $text;
	}
}
