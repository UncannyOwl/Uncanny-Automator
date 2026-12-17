<?php

namespace Uncanny_Automator\App_Integrations;

/**
 * Class Google_File_Trigger_Tokens
 *
 * The tokens of a Google file app's file triggers (Drive, Docs, Slides), the lead's G39: the file the event is about
 * (its ID, name, type, parent folder, when it was made and last changed, its link, and whether it is in the trash) on
 * every trigger; its previous name on "is renamed", the folder it left on "is moved", and the watched folder on a
 * trigger watching a folder. Google sends no person, so there is no user or email token.
 *
 * Every value is a field of the platform's event, as Google last showed the file; a time is shown in the site's date
 * and time format. hydrate() fills every token any trigger defines, '' for what the event does not carry.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
final class Google_File_Trigger_Tokens {

	/**
	 * A Drive id, as a link takes it.
	 */
	private const DRIVE_ID = '/\A[A-Za-z0-9_-]{1,255}\z/';

	/**
	 * The tokens of a trigger about `$kind`.
	 *
	 * @param string                    $kind           What the trigger is about (a key of Google_File_Trigger_Targets::KIND_EVENTS).
	 * @param bool                      $watched_folder Whether the trigger watches a folder.
	 * @param Google_File_Trigger_Words $words          The app's words, for the tokens' names.
	 *
	 * @return array
	 */
	public static function define( $kind, $watched_folder, Google_File_Trigger_Words $words ) {

		$names  = array_merge( $words->file_token_names(), $words->shared_token_names() );
		$tokens = array(
			'FILE_ID'          => 'text',
			'FILE_NAME'        => 'text',
			'FILE_MIME_TYPE'   => 'text',
			'PARENT_FOLDER_ID' => 'text',
			'FILE_CREATED_AT'  => 'text',
			'FILE_MODIFIED_AT' => 'text',
			'FILE_URL'         => 'url',
			'FILE_IN_TRASH'    => 'text',
		);

		if ( 'renamed' === $kind ) {
			$tokens['PREVIOUS_NAME'] = 'text';
		}

		if ( 'moved' === $kind ) {
			$tokens['PREVIOUS_FOLDER_ID'] = 'text';
		}

		if ( $watched_folder ) {
			$tokens['WATCHED_FOLDER_ID'] = 'text';
		}

		$defined = array();

		foreach ( $tokens as $id => $type ) {
			$defined[] = array(
				'tokenId'   => $id,
				'tokenName' => $names[ $id ],
				'tokenType' => $type,
			);
		}

		return $defined;
	}

	/**
	 * Every token define() can give, with its value from `$event`.
	 *
	 * @param mixed  $event   The event the fanout passed.
	 * @param object $helpers The app's helpers, for the times (Google_File_Trigger_Helpers).
	 *
	 * @return array<string, string>
	 */
	public static function hydrate( $event, $helpers ) {

		$event = is_array( $event ) ? $event : array();
		$entry = isset( $event['entry'] ) && is_array( $event['entry'] ) ? $event['entry'] : array();
		$id    = self::text( $entry, 'id' );

		return array(
			'FILE_ID'            => $id,
			'FILE_NAME'          => self::text( $entry, 'name' ),
			'FILE_MIME_TYPE'     => self::text( $entry, 'mime_type' ),
			'PARENT_FOLDER_ID'   => self::text( $entry, 'parent_id' ),
			'FILE_CREATED_AT'    => $helpers->google_date_time_text( $entry['created_at'] ?? null ),
			'FILE_MODIFIED_AT'   => $helpers->google_date_time_text( $entry['modified_at'] ?? null ),
			'FILE_URL'           => 1 === preg_match( self::DRIVE_ID, $id ) ? 'https://drive.google.com/open?id=' . $id : '',
			'FILE_IN_TRASH'      => self::yes_no( $entry['trashed'] ?? null ),
			'PREVIOUS_NAME'      => self::text( $event, 'previous_name' ),
			'PREVIOUS_FOLDER_ID' => self::text( $event, 'previous_folder_id' ),
			'WATCHED_FOLDER_ID'  => self::text( $event, 'folder_id' ),
		);
	}

	/**
	 * A string field, '' when it is missing or not a string.
	 *
	 * @param array  $values The fields.
	 * @param string $key    The field.
	 *
	 * @return string
	 */
	private static function text( array $values, $key ) {

		return isset( $values[ $key ] ) && is_string( $values[ $key ] ) ? $values[ $key ] : '';
	}

	/**
	 * `yes` or `no` for a flag, '' when the event carries none: a value a condition compares, the same in every
	 * language.
	 *
	 * @param mixed $flag The flag.
	 *
	 * @return string
	 */
	private static function yes_no( $flag ) {

		if ( ! is_bool( $flag ) ) {
			return '';
		}

		return $flag ? 'yes' : 'no';
	}
}
