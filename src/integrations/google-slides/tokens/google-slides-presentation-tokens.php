<?php
/**
 * Google Slides presentation tokens
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

/**
 * Class Google_Slides_Presentation_Tokens
 *
 * The tokens of a presentation a step made or renamed: its id, title and link.
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Presentation_Tokens {

	/**
	 * The presentation's token definitions.
	 *
	 * @return array
	 */
	public static function define() {
		return array(
			'PRESENTATION_ID'    => array(
				'name' => esc_html_x( 'Presentation ID', 'Google Slides', 'uncanny-automator' ),
				'type' => 'text',
			),
			'PRESENTATION_TITLE' => array(
				'name' => esc_html_x( 'Presentation title', 'Google Slides', 'uncanny-automator' ),
				'type' => 'text',
			),
			'PRESENTATION_URL'   => array(
				'name' => esc_html_x( 'Presentation URL', 'Google Slides', 'uncanny-automator' ),
				'type' => 'url',
			),
		);
	}

	/**
	 * The presentation's token values; '' for a value the answer left out.
	 *
	 * @param array $data The answer's `data`: `presentation_id`, `title`, `url`.
	 *
	 * @return array
	 */
	public static function hydrate( array $data ) {
		return array(
			'PRESENTATION_ID'    => (string) ( $data['presentation_id'] ?? '' ),
			'PRESENTATION_TITLE' => (string) ( $data['title'] ?? '' ),
			'PRESENTATION_URL'   => (string) ( $data['url'] ?? '' ),
		);
	}
}
