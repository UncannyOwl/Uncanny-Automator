<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform\Value_Objects;

/**
 * Who blocked the platform's last check of this site's address, as the `425
 * TOO_EARLY` of register/complete names it (`error.challenge.last_blocked_by`,
 * platform flows §4.5): the site's address answered the check, and something
 * other than the plugin answered it.
 *
 * A code of the platform's closed set. The set may grow: a code this plugin
 * does not know reads as {@see OTHER}, which the contract defines as "anything
 * else". No code ({@see from_wire()} returns null) means nothing answered the
 * check (a timeout, a TLS or connection failure), no try has ended yet, or the
 * platform predates the field.
 *
 * @since 8.3.0
 */
final class Challenge_Blocker {

	/** Cloudflare's "Just a moment..." challenge page. */
	public const CLOUDFLARE_CHALLENGE = 'cloudflare_challenge';

	/** A 401, 403 or 405 from Cloudflare that is not its challenge page. */
	public const CLOUDFLARE_BLOCK = 'cloudflare_block';

	/** A 403 from another edge in front of the site: CloudFront, a host's CDN, Wix, Sucuri. */
	public const CDN_BLOCK = 'cdn_block';

	/** The answer says the visitor's country is not allowed. */
	public const COUNTRY_BLOCK = 'country_block';

	/** The web server's own firewall: a 406 (mod_security), or a 403 page from Apache, LiteSpeed or nginx. */
	public const SERVER_FIREWALL = 'server_firewall';

	/** A 200 page with a JavaScript bot check instead of the plugin's answer. */
	public const BOT_PROTECTION = 'bot_protection';

	/** A `WWW-Authenticate` prompt, or a 401 page. */
	public const PASSWORD_PROTECTED = 'password_protected';

	/** WordPress's REST API answers only logged-in users. */
	public const REST_LOGIN_REQUIRED = 'rest_login_required';

	/** WordPress answered `404 rest_no_route`. */
	public const ROUTE_MISSING = 'route_missing';

	/** A 5xx, a PHP fatal among them. */
	public const SITE_ERROR = 'site_error';

	/** The address is not served by WordPress. */
	public const NOT_WORDPRESS = 'not_wordpress';

	/** A 3xx; where it points is {@see Redirect_Target}. */
	public const REDIRECT = 'redirect';

	/** A 200 page that is not the plugin's answer: a page cache, a maintenance or coming-soon page. */
	public const PAGE_INSTEAD = 'page_instead';

	/** Anything else, and every code this plugin does not know. */
	public const OTHER = 'other';

	/**
	 * The codes this plugin knows.
	 */
	private const CODES = array(
		self::CLOUDFLARE_CHALLENGE,
		self::CLOUDFLARE_BLOCK,
		self::CDN_BLOCK,
		self::COUNTRY_BLOCK,
		self::SERVER_FIREWALL,
		self::BOT_PROTECTION,
		self::PASSWORD_PROTECTED,
		self::REST_LOGIN_REQUIRED,
		self::ROUTE_MISSING,
		self::SITE_ERROR,
		self::NOT_WORDPRESS,
		self::REDIRECT,
		self::PAGE_INSTEAD,
		self::OTHER,
	);

	/**
	 * @var string One of {@see CODES}.
	 */
	private $code;

	/**
	 * @param string $code One of {@see CODES}.
	 */
	private function __construct( string $code ) {

		$this->code = $code;
	}

	/**
	 * Read from the platform's `last_blocked_by`, or from what a record kept.
	 *
	 * @param mixed $value The code; null, absent or '' when none.
	 *
	 * @return self|null Null when no code was given; {@see OTHER} for a code this plugin does not know.
	 */
	public static function from_wire( $value ): ?self {

		if ( ! is_string( $value ) || '' === $value ) {
			return null;
		}

		return new self( in_array( $value, self::CODES, true ) ? $value : self::OTHER );
	}

	/**
	 * @return string One of the constants.
	 */
	public function code(): string {

		return $this->code;
	}

	/**
	 * @return bool Whether the check was redirected.
	 */
	public function is_redirect(): bool {

		return self::REDIRECT === $this->code;
	}
}
