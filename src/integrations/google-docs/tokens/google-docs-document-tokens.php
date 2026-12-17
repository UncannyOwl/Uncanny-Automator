<?php
/**
 * Google Docs Document Tokens
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

/**
 * Class Google_Docs_Document_Tokens
 *
 * The tokens Google Docs actions share: the document (`document_id`, `title`,
 * `url`) and the tab a change landed in (`tab_id`). Each group is a
 * define/hydrate pair; an action merges the groups it answers (R23).
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Document_Tokens {

	/**
	 * The document's token definitions.
	 *
	 * @param bool $with_title Whether the answer names the document's title.
	 *
	 * @return array
	 */
	public static function define_document( $with_title = true ) {
		$tokens = array(
			'DOCUMENT_ID'    => array(
				'name' => esc_html_x( 'Document ID', 'Google Docs', 'uncanny-automator' ),
				'type' => 'text',
			),
			'DOCUMENT_TITLE' => array(
				'name' => esc_html_x( 'Document title', 'Google Docs', 'uncanny-automator' ),
				'type' => 'text',
			),
			'DOCUMENT_URL'   => array(
				'name' => esc_html_x( 'Document URL', 'Google Docs', 'uncanny-automator' ),
				'type' => 'url',
			),
		);

		if ( ! $with_title ) {
			unset( $tokens['DOCUMENT_TITLE'] );
		}

		return $tokens;
	}

	/**
	 * The document's token values; '' for a value the answer left out.
	 *
	 * @param array $data       The answer's `data`.
	 * @param bool  $with_title Whether the answer names the document's title.
	 *
	 * @return array
	 */
	public static function hydrate_document( array $data, $with_title = true ) {
		$values = array(
			'DOCUMENT_ID'    => self::text( $data, 'document_id' ),
			'DOCUMENT_TITLE' => self::text( $data, 'title' ),
			'DOCUMENT_URL'   => self::text( $data, 'url' ),
		);

		if ( ! $with_title ) {
			unset( $values['DOCUMENT_TITLE'] );
		}

		return $values;
	}

	/**
	 * The tab's token definition.
	 *
	 * @return array
	 */
	public static function define_tab() {
		return array(
			'TAB_ID' => array(
				'name' => esc_html_x( 'Tab ID', 'Google Docs', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * The tab's token value; '' when the answer left it out.
	 *
	 * @param array $data The answer's `data`.
	 *
	 * @return array
	 */
	public static function hydrate_tab( array $data ) {
		return array(
			'TAB_ID' => self::text( $data, 'tab_id' ),
		);
	}

	/**
	 * A new document as the account's list keeps it: `id`, `name`,
	 * `mime_type`, `url`.
	 *
	 * @param array $data The answer's `data`.
	 *
	 * @return array
	 */
	public static function list_entry( array $data ) {
		return array(
			'id'        => self::text( $data, 'document_id' ),
			'name'      => self::text( $data, 'title' ),
			'mime_type' => Google_Docs_App_Helpers::DOCUMENT_MIME_TYPE,
			'url'       => self::text( $data, 'url' ),
		);
	}

	/**
	 * A string value of the answer; '' when it is missing or not a string.
	 *
	 * @param array  $data The answer.
	 * @param string $key  The field.
	 *
	 * @return string
	 */
	public static function text( array $data, $key ) {
		return isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ? (string) $data[ $key ] : '';
	}
}
