<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Server;

/**
 * Remembers, for 10 minutes in the browser, the approval page someone was on
 * their way to when WordPress asked them to sign in. Some plugins send people
 * to their own page right after they sign in, so they never see the approval
 * page; any wp-admin page can then offer to continue. Automator MCP gives a
 * connection attempt 10 minutes, so the offer never outlives it.
 *
 * The cookie only ever holds this site's own approval address, checked again
 * before it is used, so it can't be turned into a link somewhere else, and on
 * a multisite network one site never offers another site's approval page.
 *
 * @since 8.1.2
 */
final class Pending_Approval_Cookie {

	public const NAME = 'automator_mcp_pending_approval';

	public const SECONDS = 600;

	private const ROUTE = '/automator/v1/oauth/authorize';

	/**
	 * @var callable
	 */
	private $write;

	/**
	 * @param callable|null $write Sets a cookie: (name, value, expires). PHP's setcookie when not given.
	 */
	public function __construct( ?callable $write = null ) {
		$this->write = $write ?? static function ( string $name, string $value, int $expires ): void {
			if ( headers_sent() ) {
				return;
			}
			setcookie(
				$name,
				$value,
				array(
					'expires'  => $expires,
					'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		};
	}

	/**
	 * Remember the approval page the person is on their way to.
	 *
	 * @param string $url The approval page's full address.
	 */
	public function remember( string $url ): void {
		if ( ! self::is_approval_page( $url ) ) {
			return;
		}
		( $this->write )( self::NAME, $url, time() + self::SECONDS );
	}

	/**
	 * The approval page to continue to, or null.
	 *
	 * @param array<string,mixed>|null $cookies The request's cookies; $_COOKIE when not given.
	 */
	public function pending( ?array $cookies = null ): ?string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Checked to be this site's approval address below; escaped where it is printed.
		$value = ( $cookies ?? $_COOKIE )[ self::NAME ] ?? null;
		if ( ! is_string( $value ) ) {
			return null;
		}
		$url = wp_unslash( $value );

		return self::is_approval_page( $url ) ? $url : null;
	}

	/**
	 * The person reached the approval page: nothing left to offer.
	 */
	public function forget(): void {
		( $this->write )( self::NAME, '', time() - HOUR_IN_SECONDS );
	}

	/**
	 * Whether this is this site's own approval page: its own host, and its own
	 * REST address or home path, so a subsite of a network never takes another's.
	 *
	 * @param string $url The address to check.
	 */
	public static function is_approval_page( string $url ): bool {
		if ( '' === $url || strlen( $url ) > 4096 ) {
			return false;
		}
		$parts = wp_parse_url( $url );
		$home  = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $parts ) || ! is_array( $home ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
			return false;
		}
		if ( strtolower( (string) ( $parts['host'] ?? '' ) ) !== strtolower( (string) ( $home['host'] ?? '' ) ) ) {
			return false;
		}
		$path      = rtrim( (string) ( $parts['path'] ?? '' ), '/' );
		$home_path = rtrim( (string) ( $home['path'] ?? '' ), '/' );
		if ( $path === $home_path . '/' . trim( rest_get_url_prefix(), '/' ) . self::ROUTE ) {
			return true;
		}
		// WordPress's own address for the route, which carries "/index.php" under index permalinks.
		$canonical = wp_parse_url( rest_url( ltrim( self::ROUTE, '/' ) ) );
		if ( is_array( $canonical ) && ! isset( $canonical['query'] ) && rtrim( (string) ( $canonical['path'] ?? '' ), '/' ) === $path ) {
			return true;
		}
		parse_str( (string) ( $parts['query'] ?? '' ), $query );

		return self::ROUTE === ( $query['rest_route'] ?? '' ) && in_array( $path, array( $home_path, $home_path . '/index.php' ), true );
	}
}
