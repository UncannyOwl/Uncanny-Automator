<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use InvalidArgumentException;

/**
 * The Google apps that share one Google account on the Automator App Platform.
 *
 * Google Drive, Docs, Slides and Forms are four apps on the platform. Each has
 * a connection of its own (its own `connection_id` and `connection_signature`),
 * and all four point at the same Google account, whose slug is `google_drive`.
 * No platform answer names that relation: `GET /app/v1/integrations` carries no
 * account field, so the plugin names the four itself. At run time, connections
 * with the same `identity_id` in `GET /app/v1/connections` are one account.
 *
 * Each app is disconnected through its own route, `DELETE /v3/google-<app>/connection`.
 * The generic `DELETE /app/v1/connections/{id}` disconnects the connection but
 * never releases the Google account ({@see Disconnect_Service}).
 *
 * The slug is the app's name on the platform: the `{slug}` of
 * `/app/v1/oauth/{slug}/start` and the `integration` of its connections. The
 * route prefix is where its `/v3` routes live.
 *
 * @since 8.3.0
 */
final class Google_Account_Apps {

	/**
	 * The slug of the Google account the four apps hold.
	 */
	public const ACCOUNT = 'google_drive';

	/**
	 * Each app's platform slug and its `/v3` route prefix.
	 */
	private const ROUTE_PREFIXES = array(
		'google_drive'  => 'v3/google-drive',
		'google_docs'   => 'v3/google-docs',
		'google_slides' => 'v3/google-slides',
		'google_forms'  => 'v3/google-forms',
	);

	/**
	 * Each app's settings page id, its name and the Google type of the files it
	 * works on ('' for Drive, which works on every file).
	 */
	private const APPS = array(
		'google_drive'  => array(
			'settings_id' => 'google-drive',
			'name'        => 'Google Drive',
			'mime_type'   => '',
		),
		'google_docs'   => array(
			'settings_id' => 'google-docs',
			'name'        => 'Google Docs',
			'mime_type'   => 'application/vnd.google-apps.document',
		),
		'google_slides' => array(
			'settings_id' => 'google-slides',
			'name'        => 'Google Slides',
			'mime_type'   => 'application/vnd.google-apps.presentation',
		),
		'google_forms'  => array(
			'settings_id' => 'google-forms',
			'name'        => 'Google Forms',
			'mime_type'   => 'application/vnd.google-apps.form',
		),
	);

	/**
	 * The Google type of a folder.
	 */
	public const FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

	/**
	 * Google's alias for the root of the account's My Drive, as a folder id.
	 *
	 * @since 8.3.0
	 */
	public const MY_DRIVE = 'root';

	/**
	 * The four apps' platform slugs.
	 *
	 * @return string[]
	 */
	public static function slugs(): array {

		return array_keys( self::ROUTE_PREFIXES );
	}

	/**
	 * Whether the slug names one of the four apps.
	 *
	 * @param string $slug A platform slug, in any case (connection rows store it lower-cased).
	 *
	 * @return bool
	 */
	public static function is_app( string $slug ): bool {

		return isset( self::ROUTE_PREFIXES[ strtolower( $slug ) ] );
	}

	/**
	 * The app's `/v3` route prefix, for example `v3/google-docs`.
	 *
	 * @param string $slug One of the four apps' platform slugs.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the slug is not one of the four apps.
	 */
	public static function route_prefix( string $slug ): string {

		$slug = strtolower( $slug );

		if ( ! isset( self::ROUTE_PREFIXES[ $slug ] ) ) {
			throw new InvalidArgumentException( sprintf( '"%s" is not one of the Google apps that share an account.', esc_html( $slug ) ) );
		}

		return self::ROUTE_PREFIXES[ $slug ];
	}

	/**
	 * The settings page where a Google app's files are picked, for an app
	 * whose refusal "can't reach this file" is fixed by picking it there: one
	 * of the four apps, by platform slug or integration code, or Google Sheets
	 * (integration code `GOOGLESHEET`, platform slug `google_sheets`, settings
	 * page `google-sheet`); '' for any other app.
	 *
	 * @since 8.3.0
	 *
	 * @param string $integration The app's platform slug or integration code.
	 *
	 * @return string
	 */
	public static function pick_settings_id( string $integration ): string {

		if ( self::is_app( $integration ) ) {
			return self::settings_id( $integration );
		}

		return in_array( strtolower( $integration ), array( 'googlesheet', 'google_sheets' ), true ) ? 'google-sheet' : '';
	}

	/**
	 * The route that disconnects the app's connection, for example `v3/google-docs/connection`.
	 *
	 * @param string $slug One of the four apps' platform slugs.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the slug is not one of the four apps.
	 */
	public static function disconnect_endpoint( string $slug ): string {

		return self::route_prefix( $slug ) . '/connection';
	}

	/**
	 * The id of the app's settings page, for example `google-docs`.
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug One of the four apps' platform slugs.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the slug is not one of the four apps.
	 */
	public static function settings_id( string $slug ): string {

		return self::app( $slug )['settings_id'];
	}

	/**
	 * The app's name, for example "Google Docs".
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug One of the four apps' platform slugs.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the slug is not one of the four apps.
	 */
	public static function name( string $slug ): string {

		return self::app( $slug )['name'];
	}

	/**
	 * The Google type of the files the app works on, for example
	 * `application/vnd.google-apps.document`; '' for Drive, which works on
	 * every file. A folder field takes {@see self::FOLDER_MIME_TYPE} whatever
	 * the app.
	 *
	 * @since 8.3.0
	 *
	 * @param string $slug One of the four apps' platform slugs.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the slug is not one of the four apps.
	 */
	public static function mime_type( string $slug ): string {

		return self::app( $slug )['mime_type'];
	}

	/**
	 * One app's facts.
	 *
	 * @param string $slug One of the four apps' platform slugs.
	 *
	 * @return array{settings_id: string, name: string, mime_type: string}
	 *
	 * @throws InvalidArgumentException When the slug is not one of the four apps.
	 */
	private static function app( string $slug ): array {

		$slug = strtolower( $slug );

		if ( ! isset( self::APPS[ $slug ] ) ) {
			throw new InvalidArgumentException( sprintf( '"%s" is not one of the Google apps that share an account.', esc_html( $slug ) ) );
		}

		return self::APPS[ $slug ];
	}
}
