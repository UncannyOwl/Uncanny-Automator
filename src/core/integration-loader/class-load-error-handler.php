<?php
/**
 * Load Error Handler
 *
 * Collects integration loading errors into a transient for batched admin notice display.
 * Replaces the old wp_mail()-based error reporting which fired during plugin loading
 * before SMTP plugins were ready.
 *
 * @package Uncanny_Automator\Integration_Loader
 * @since   7.2
 */

namespace Uncanny_Automator\Integration_Loader;

/**
 * Class Load_Error_Handler
 *
 * Single responsibility: collect integration load errors and display them
 * as a dismissible admin notice with a copyable support report.
 */
class Load_Error_Handler {

	/**
	 * Transient key for batched error storage.
	 *
	 * @var string
	 */
	const TRANSIENT_KEY = 'automator_load_errors';


	/**
	 * How long to keep batched load errors before they expire on their own.
	 *
	 * Short window so a fix (plugin update, dependency restored) clears the
	 * notice quickly without requiring an explicit dismissal.
	 *
	 * @var int
	 */
	const TTL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Whether the current request recorded any new load errors.
	 *
	 * Used by maybe_clear_on_clean_load() to wipe the transient when a
	 * subsequent request bootstraps cleanly.
	 *
	 * @var bool
	 */
	private static $recorded_error = false;

	/**
	 * Handle an error encountered during integration class loading.
	 *
	 * Logs the error and stores it in a transient array for batched admin notice display.
	 * Deduplicates by hashing class + message + file + line so the same error is only
	 * stored once per window.
	 *
	 * @param string     $class The fully qualified class name that failed to load.
	 * @param \Throwable $e     The caught error or exception.
	 *
	 * @return void
	 */
	public function handle( $class, \Throwable $e ) {

		$message = $e->getMessage();
		$file    = $e->getFile();
		$line    = $e->getLine();

		// Always log regardless of transient state.
		automator_log( $class . ': ' . $message . ' in ' . $file . ':' . $line, 'Integration load error' );

		$errors = get_transient( self::TRANSIENT_KEY );

		if ( ! is_array( $errors ) ) {
			$errors = array();
		}

		$error_hash = md5( $class . '|' . $message . '|' . $file . '|' . $line );

		// Mark this request as having produced a load error so the
		// post-bootstrap auto-clear hook leaves the transient in place.
		self::$recorded_error = true;

		// Deduplicate by hash.
		if ( ! isset( $errors[ $error_hash ] ) ) {
			$errors[ $error_hash ] = array(
				'class'   => $class,
				'message' => $message,
				'file'    => $file,
				'line'    => $line,
				'time'    => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			);
			set_transient( self::TRANSIENT_KEY, $errors, self::TTL );
		}
	}

	/**
	 * Clear the load-errors transient if the current request bootstrapped
	 * cleanly. Called after all integrations have been loaded.
	 *
	 * Hooked from Integration_Loader once bootstrap is complete. The early
	 * exit on $recorded_error means we never wipe a transient that the
	 * current request just populated.
	 *
	 * @return void
	 */
	public static function maybe_clear_on_clean_load() {

		if ( self::$recorded_error ) {
			return;
		}

		if ( false === get_transient( self::TRANSIENT_KEY ) ) {
			return;
		}

		delete_transient( self::TRANSIENT_KEY );
	}

	/**
	 * Build a plain-text error report for private support.
	 *
	 * The report includes the site address and PHP error text. File paths are
	 * shortened relative to their WordPress folder where possible.
	 *
	 * @since 8.2.0 File paths no longer carry the server's folders.
	 *
	 * @param array $errors The error entries.
	 *
	 * @return string The formatted report text.
	 */
	public static function build_report( $errors ) {

		$lines   = array();
		$lines[] = 'Uncanny Automator: Integration Load Errors';
		$lines[] = 'Site: ' . home_url();
		$lines   = array_merge( $lines, self::report_versions(), array( '' ) );

		$roots = self::server_folders();

		foreach ( $errors as $error ) {
			$lines[] = sprintf(
				'[%s] %s: %s (%s:%d)',
				$error['time'],
				$error['class'],
				self::without_server_folders( (string) $error['message'], $roots ),
				self::short_path( (string) $error['file'], $roots ),
				$error['line']
			);
		}

		return implode( "\n", $lines );
	}

	/**
	 * Build a public summary from version numbers and component names only.
	 *
	 * Exception messages can contain arbitrary private data. Anonymous PHP
	 * class names also embed the source path, so accept only named classes.
	 *
	 * @since 8.2.0
	 * @param array $errors The error entries.
	 * @return string The public summary.
	 */
	public static function build_public_report( array $errors ): string {
		$lines = array_merge( array( 'Uncanny Automator: Integration Load Errors' ), self::report_versions(), array( '' ) );

		foreach ( $errors as $error ) {
			$class   = (string) $error['class'];
			$lines[] = preg_match( '/^[a-z_\x80-\xff][a-z0-9_\x80-\xff]*(?:\\\\[a-z_\x80-\xff][a-z0-9_\x80-\xff]*)*$/iD', $class )
				? $class
				: 'Unknown component';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Version information shared by the public and private reports.
	 *
	 * @since 8.2.0
	 * @return string[] Versions of Automator, PHP and WordPress.
	 */
	private static function report_versions(): array {
		return array(
			'Automator: ' . ( defined( 'AUTOMATOR_PLUGIN_VERSION' ) ? AUTOMATOR_PLUGIN_VERSION : 'unknown' ),
			'PHP: ' . PHP_VERSION,
			'WP: ' . get_bloginfo( 'version' ),
		);
	}

	/**
	 * The WordPress folders a reported path is shortened against, longest
	 * first so the plugins folder wins over the folders that hold it.
	 *
	 * Each folder is listed as WordPress names it and as the file system
	 * resolves it, because PHP reports a file under a symlinked folder by its
	 * resolved path.
	 *
	 * @since 8.2.0
	 *
	 * @return string[] Folders with forward slashes and a trailing slash.
	 */
	private static function server_folders() {

		$roots = array();

		foreach ( array( WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, WP_CONTENT_DIR, ABSPATH ) as $folder ) {
			$roots[] = trailingslashit( wp_normalize_path( $folder ) );

			$resolved = realpath( $folder );

			if ( false !== $resolved ) {
				$roots[] = trailingslashit( wp_normalize_path( $resolved ) );
			}
		}

		$roots = array_values( array_unique( $roots ) );

		usort(
			$roots,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);

		return $roots;
	}

	/**
	 * A file path as the report shows it: from the WordPress folder that holds
	 * it, or the file name alone for a file outside WordPress.
	 *
	 * @since 8.2.0
	 *
	 * @param string   $file  The path PHP reported.
	 * @param string[] $roots The folders from server_folders().
	 *
	 * @return string
	 */
	private static function short_path( $file, $roots ) {

		$file = wp_normalize_path( $file );

		foreach ( $roots as $root ) {
			if ( 0 === strpos( $file, $root ) ) {
				return substr( $file, strlen( $root ) );
			}
		}

		return path_is_absolute( $file ) ? basename( $file ) : $file;
	}

	/**
	 * An error message with the WordPress folders removed from any path it
	 * quotes ("Failed opening required '/home/site/wp-content/plugins/...'").
	 *
	 * The message is searched as written and never normalized: its
	 * backslashes may belong to a class name.
	 *
	 * @since 8.2.0
	 *
	 * @param string   $message The error message.
	 * @param string[] $roots   The folders from server_folders().
	 *
	 * @return string
	 */
	private static function without_server_folders( $message, $roots ) {

		$search = $roots;

		if ( '/' !== DIRECTORY_SEPARATOR ) {
			foreach ( $roots as $root ) {
				$search[] = str_replace( '/', DIRECTORY_SEPARATOR, $root );
			}
		}

		return str_replace( $search, '', $message );
	}
}
