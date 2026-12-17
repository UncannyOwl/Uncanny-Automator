<?php
/**
 * Google Drive file tokens
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Drive;

/**
 * Class Google_Drive_File_Tokens
 *
 * The tokens of "the file answer" most Google Drive writes return: the file
 * as Drive left it (`id`, `name`, `mimeType`, `parents`, `webViewLink`).
 *
 * @package Uncanny_Automator\Integrations\Google_Drive
 *
 * @since 8.3.0
 */
class Google_Drive_File_Tokens {

	/**
	 * The file answer's token definitions.
	 *
	 * @return array
	 */
	public static function define() {
		return array(
			'FILE_ID'          => array(
				'name' => esc_html_x( 'File ID', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FILE_NAME'        => array(
				'name' => esc_html_x( 'File name', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FILE_MIME_TYPE'   => array(
				'name' => esc_html_x( 'File MIME type', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FILE_URL'         => array(
				'name' => esc_html_x( 'File URL', 'Google Drive', 'uncanny-automator' ),
				'type' => 'url',
			),
			'PARENT_FOLDER_ID' => array(
				'name' => esc_html_x( 'Parent folder ID', 'Google Drive', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * The file answer's token values; '' for a value the answer left out.
	 *
	 * @param array $file The file answer's `data`.
	 *
	 * @return array
	 */
	public static function hydrate( array $file ) {
		$parents = is_array( $file['parents'] ?? null ) ? array_values( $file['parents'] ) : array();

		return array(
			'FILE_ID'          => self::text( $file, 'id' ),
			'FILE_NAME'        => self::text( $file, 'name' ),
			'FILE_MIME_TYPE'   => self::text( $file, 'mimeType' ),
			'FILE_URL'         => self::text( $file, 'webViewLink' ),
			'PARENT_FOLDER_ID' => isset( $parents[0] ) && is_string( $parents[0] ) ? $parents[0] : '',
		);
	}

	/**
	 * The file as the account's list keeps it: `id`, `name`, `mime_type`, `url`.
	 *
	 * @param array $file The file answer's `data`.
	 *
	 * @return array
	 */
	public static function list_entry( array $file ) {
		return array(
			'id'        => self::text( $file, 'id' ),
			'name'      => self::text( $file, 'name' ),
			'mime_type' => self::text( $file, 'mimeType' ),
			'url'       => self::text( $file, 'webViewLink' ),
		);
	}

	/**
	 * A string value of the answer; '' when it is missing or not a string.
	 *
	 * @param array  $file The answer.
	 * @param string $key  The field.
	 *
	 * @return string
	 */
	public static function text( array $file, $key ) {
		return isset( $file[ $key ] ) && is_scalar( $file[ $key ] ) ? (string) $file[ $key ] : '';
	}
}
