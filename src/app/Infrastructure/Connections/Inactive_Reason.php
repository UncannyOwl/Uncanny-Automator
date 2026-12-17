<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * Why the platform holds a connection down (platform #1314): one bounded set,
 * sent as the list's `inactive_reason` ({@see Platform_Connection::inactive_reason()}),
 * as a `/v3` 409 CONNECTION_INACTIVE's `error.reason`, and as a background
 * job's `reason`. Null while a connection is active; `IDENTITY_REVOKED`
 * carries none.
 *
 *  | Value                    | What happened                                                      |
 *  |--------------------------|--------------------------------------------------------------------|
 *  | `revoked_at_vendor`      | The vendor refused the account's credential; a new sign-in to the  |
 *  |                          | account is the remedy, and one at any site brings every connection |
 *  |                          | of it back.                                                        |
 *  | `site_disconnected`      | This site disconnected it.                                         |
 *  | `account_switched`       | This site has since connected another account of the same app.     |
 *  | `license_moved`          | This site moved to another license.                                |
 *  | `permission_not_granted` | The account came back without this app's permission.               |
 *  | `ended_by_platform`      | Every internal cause: neutral "not available", never "sign in".    |
 *
 * A value the plugin does not know, or a down connection that names none, is
 * `ended_by_platform`. The value is a code, read exactly as sent; it may be
 * decided on.
 *
 * @since 8.3.0
 */
final class Inactive_Reason {

	public const REVOKED_AT_VENDOR      = 'revoked_at_vendor';
	public const SITE_DISCONNECTED      = 'site_disconnected';
	public const ACCOUNT_SWITCHED       = 'account_switched';
	public const LICENSE_MOVED          = 'license_moved';
	public const PERMISSION_NOT_GRANTED = 'permission_not_granted';
	public const ENDED_BY_PLATFORM      = 'ended_by_platform';

	private const KNOWN = array(
		self::REVOKED_AT_VENDOR,
		self::SITE_DISCONNECTED,
		self::ACCOUNT_SWITCHED,
		self::LICENSE_MOVED,
		self::PERMISSION_NOT_GRANTED,
		self::ENDED_BY_PLATFORM,
	);

	/**
	 * @var string One of the constants above.
	 */
	private $value;

	/**
	 * @param string $value One of the constants above.
	 */
	private function __construct( string $value ) {
		$this->value = $value;
	}

	/**
	 * Read the reason a down connection was given.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $value What the platform sent; null or absent when it named none.
	 *
	 * @return self `ended_by_platform` for a value not in the set, or none.
	 */
	public static function from_wire( $value ): self {

		return new self( is_string( $value ) && in_array( $value, self::KNOWN, true ) ? $value : self::ENDED_BY_PLATFORM );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string The wire value, one of the constants above.
	 */
	public function value(): string {
		return $this->value;
	}

	/**
	 * Whether the vendor refused the account's credential: the connection is
	 * a revoked account, as an `IDENTITY_REVOKED` answer marks one.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function is_revoked_at_vendor(): bool {
		return self::REVOKED_AT_VENDOR === $this->value;
	}
}
