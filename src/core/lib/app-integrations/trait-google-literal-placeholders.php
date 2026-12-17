<?php
/**
 * Keeps a Google file's own {{placeholder}} as text through Automator's token parser.
 *
 * @package Uncanny_Automator\App_Integrations
 */

namespace Uncanny_Automator\App_Integrations;

/**
 * Trait Google_Literal_Placeholders
 *
 * Google Docs and Slides templates mark their placeholders `{{name}}`, the
 * same braces Automator's tokens use. The parser turns a `{{…}}` it knows
 * nothing about into '', so a step that finds `{{first_name}}` would send an
 * empty find. Before the parse, every `{{…}}` that is not an Automator token
 * (no colon, not a predefined token, no `automator_maybe_parse_{name}`
 * filter) is swapped for a marker, and put back after it; real tokens are
 * parsed as before.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
trait Google_Literal_Placeholders {

	/**
	 * Parse the step's fields, keeping the file's own placeholders as written.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $action_data Action data.
	 * @param int   $recipe_id   Recipe ID.
	 * @param array $args        Additional arguments.
	 *
	 * @return array
	 */
	public function maybe_parse_tokens( $user_id, $action_data, $recipe_id, $args ) {

		$literals = array();

		if ( isset( $action_data['meta'] ) && is_array( $action_data['meta'] ) ) {
			foreach ( $action_data['meta'] as $key => $value ) {
				if ( is_string( $value ) ) {
					$action_data['meta'][ $key ] = $this->hold_literal_placeholders( $value, $literals );
				}
			}
		}

		$parsed = parent::maybe_parse_tokens( $user_id, $action_data, $recipe_id, $args );

		if ( array() === $literals || ! is_array( $parsed ) ) {
			return $parsed;
		}

		foreach ( $parsed as $key => $value ) {
			if ( is_string( $value ) ) {
				$this->set_parsed( $key, strtr( $value, $literals ) );
			}
		}

		return $this->get_parsed();
	}

	/**
	 * The value with each `{{…}}` the parser would erase swapped for a marker.
	 *
	 * @param string $value    The saved field value.
	 * @param array  $literals Marker => placeholder, added to.
	 *
	 * @return string
	 */
	private function hold_literal_placeholders( $value, array &$literals ) {

		return (string) preg_replace_callback(
			'/{{([^{}]+)}}/',
			function ( array $found ) use ( &$literals ) {
				$name = trim( $found[1] );

				if ( false !== strpos( $name, ':' )
					|| in_array( $name, (array) ( Automator()->parse->defined_tokens ?? array() ), true )
					|| has_filter( "automator_maybe_parse_{$name}" ) ) {
					return $found[0];
				}

				$marker              = 'automator-literal-placeholder-' . count( $literals ) . '-x';
				$literals[ $marker ] = $found[0];

				return $marker;
			},
			$value
		);
	}
}
