<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform\Value_Objects;

/**
 * Where a redirect sent the platform's last check of this site's address, as
 * the `425 TOO_EARLY` of register/complete names it
 * (`error.challenge.last_redirect_to`, platform flows §4.5): an http(s) URL of
 * visible ASCII with a host, kept to its scheme, host, port and path, at most
 * {@see MAX_LENGTH} characters.
 *
 * Only that form is a target: the platform never sends a query, a fragment or
 * credentials, so a value carrying one is not a target this plugin names to
 * the admin ({@see from_wire()} returns null, as for no target).
 *
 * @since 8.3.0
 */
final class Redirect_Target {

	/** The longest target the platform keeps. */
	public const MAX_LENGTH = 2048;

	/**
	 * @var string
	 */
	private $url;

	/**
	 * @param string $url A target of the form above.
	 */
	private function __construct( string $url ) {

		$this->url = $url;
	}

	/**
	 * Read from the platform's `last_redirect_to`, or from what a record kept.
	 *
	 * @param mixed $value The target; null or absent when none.
	 *
	 * @return self|null Null when there is no target of the form above.
	 */
	public static function from_wire( $value ): ?self {

		if ( ! is_string( $value ) || self::MAX_LENGTH < strlen( $value ) || 1 !== preg_match( '/^[\x21-\x7E]+$/', $value ) ) {
			return null;
		}

		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), array( 'http', 'https' ), true ) || '' === (string) ( $parts['host'] ?? '' ) ) {
			return null;
		}

		foreach ( array( 'query', 'fragment', 'user', 'pass' ) as $part ) {
			if ( isset( $parts[ $part ] ) ) {
				return null;
			}
		}

		return new self( $value );
	}

	/**
	 * @return string The target URL.
	 */
	public function url(): string {

		return $this->url;
	}
}
