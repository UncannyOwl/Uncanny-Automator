<?php
namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;

/**
 * Where an app that is moving from `/v2` to `/v3` sends its calls.
 *
 * `/v2` stays frozen: with the right token the vendor does not care which
 * route a call came through, only what is sent. So an app moves to `/v3` as
 * soon as the site holds a platform connection for it (the lead, 2026-11-20):
 *
 * | The site holds                                          | Calls go to |
 * |---------------------------------------------------------|-------------|
 * | no local `/v2` token                                    | `/v3`       |
 * | a local token and a usable platform connection          | `/v3`       |
 * | a local token and a revoked connection                  | `/v3`       |
 * | a local token a sign-in stored after that revocation    | `/v2`       |
 * | a local token and no usable connection otherwise        | `/v2`       |
 * | a local token, and the off-switch returns false         | `/v2`       |
 *
 * A site without the local token has nothing else to send with, so it calls
 * `/v3` whatever the switch says; a missing connection is then told as such.
 * A revoked connection is an account the vendor refused (an IDENTITY_REVOKED
 * answer, or a connection the platform holds down as `revoked_at_vendor`).
 * The local token is a grant of that same account, so the vendor refuses it
 * too: the calls do not fall back to it, and on `/v3` the missing connection
 * is told as a revoked account. A local token a validated sign-in stored after
 * the row was revoked is another grant, which the vendor accepted: its calls go
 * to `/v2` until its own take-over gives the app a usable connection. When the
 * site can't date either (no sign-in time kept, or a row revoked before the
 * time was kept) the token is taken for the refused one. Which account the app's connection is on is
 * read from the row of the connection the site uses (the app says which; by
 * default its default `/v3` row), the row its settings page and its messages
 * read; only the off-switch sends such a site back to `/v2`.
 * The off-switch is the filter `automator_{platform_slug}_v3_actions`
 * ({@see self::off_switch()}), true by default: returning false sends one
 * site back to `/v2` while it still holds its local token.
 *
 * A usable connection is an active `/v3` row of the app that carries its
 * signature. The app says which row its calls carry (a take-over's own
 * connection, say); without a resolver it is the app's default row.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
final class App_Platform_Route {

	/**
	 * The app's slug on the platform, for example `google_sheets`.
	 *
	 * @var string
	 */
	private $platform_slug;

	/**
	 * Returns whether the site still holds the app's `/v2` token.
	 *
	 * @var callable(): bool
	 */
	private $has_local_token;

	/**
	 * Returns the connection the app's `/v3` calls carry, or null.
	 *
	 * @var callable(): ?Connection
	 */
	private $connection;

	/**
	 * Returns when a validated sign-in stored the local token, as a unix time; 0 when the site can't say.
	 *
	 * @var callable(): int
	 */
	private $local_token_signed_in_at;

	/**
	 * Returns the row of the connection the site uses when its account was refused, else null; null for the default
	 * row's.
	 *
	 * @var callable(): ?Connection|null
	 */
	private $revoked;

	/**
	 * @param string        $platform_slug            The app's slug on the platform, for example `google_sheets`.
	 * @param callable      $has_local_token          Returns whether the site still holds the app's `/v2` token.
	 * @param callable|null $connection               Returns the connection the app's `/v3` calls carry, or null;
	 *                                                the app's default `/v3` row when not given.
	 * @param callable|null $local_token_signed_in_at Returns when a validated sign-in stored the local token, as a
	 *                                                unix time, 0 when the site can't say; 0 when not given.
	 * @param callable|null $revoked                  Returns the row of the connection the site uses when the vendor
	 *                                                refused its account, else null; the default `/v3` row's
	 *                                                revocation when not given.
	 */
	public function __construct( string $platform_slug, callable $has_local_token, ?callable $connection = null, ?callable $local_token_signed_in_at = null, ?callable $revoked = null ) {

		$this->platform_slug            = strtolower( $platform_slug );
		$this->has_local_token          = $has_local_token;
		$this->connection               = $connection ?? array( $this, 'default_connection' );
		$this->local_token_signed_in_at = $local_token_signed_in_at ?? static function (): int {
			return 0;
		};
		$this->revoked                  = $revoked;
	}

	/**
	 * The app's off-switch: return false from it to send a site that still
	 * holds its local token back to `/v2`.
	 *
	 * @param string $platform_slug The app's slug on the platform.
	 *
	 * @return string For example `automator_google_sheets_v3_actions`.
	 */
	public static function off_switch( string $platform_slug ): string {

		return 'automator_' . strtolower( $platform_slug ) . '_v3_actions';
	}

	/**
	 * The app's slug on the platform.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function platform_slug(): string {

		return $this->platform_slug;
	}

	/**
	 * Whether the app's calls go to `/v3`.
	 *
	 * A site that still holds its local token and goes to `/v3` with a usable
	 * connection says so on `automator_app_route_on_v3_with_local_token`, with
	 * the platform slug: the first time is the site's move, which starts the
	 * proof that lets {@see App_Local_Token_Retirement} delete the token. A
	 * site whose account was revoked goes to `/v3` with nothing to prove, and
	 * says nothing.
	 *
	 * @return bool
	 */
	public function uses_v3(): bool {

		if ( ! $this->holds_local_token() ) {
			return true;
		}

		if ( ! $this->is_switched_on() ) {
			return false;
		}

		if ( null !== $this->connection() ) {
			do_action( 'automator_app_route_on_v3_with_local_token', $this->platform_slug );
			return true;
		}

		return $this->is_revoked();
	}

	/**
	 * Whether the site still holds the app's `/v2` token.
	 *
	 * @return bool
	 */
	public function holds_local_token(): bool {

		return (bool) ( $this->has_local_token )();
	}

	/**
	 * Whether the off-switch leaves `/v3` on for a site that holds its local token.
	 *
	 * @return bool
	 */
	public function is_switched_on(): bool {

		return (bool) apply_filters( self::off_switch( $this->platform_slug ), true );
	}

	/**
	 * The connection the app's `/v3` calls carry, when it is usable: an active
	 * `/v3` row of this app with its signature. Null otherwise.
	 *
	 * @return Connection|null
	 */
	public function connection(): ?Connection {

		$row = ( $this->connection )();

		if ( ! $row instanceof Connection || $this->platform_slug !== $row->integration() || ! $row->is_active() ) {
			return null;
		}

		if ( Connection::PLATFORM_VERSION_V3 !== $row->platform_version() || '' === (string) $row->connection_signature() ) {
			return null;
		}

		return $row;
	}

	/**
	 * Whether the vendor refused the account the app's calls would carry: the
	 * row of the connection the site uses is revoked (the app says which;
	 * its default `/v3` row when it doesn't), and the site holds no local
	 * token a validated sign-in stored after that revocation. A row that is
	 * not that one, and a `/v2` row, say nothing about it. The app's settings
	 * page draws itself disconnected then, to ask for the sign-in that
	 * restores it.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function is_revoked(): bool {

		$revoked = null !== $this->revoked ? ( $this->revoked )() : $this->default_revoked_connection();

		return $revoked instanceof Connection && ! $this->local_token_signed_in_after( $revoked->revoked_at() );
	}

	/**
	 * The app's default `/v3` row when the vendor refused its account; null otherwise, or when the registry can't
	 * answer.
	 *
	 * @return Connection|null
	 */
	private function default_revoked_connection(): ?Connection {

		$registry = \Uncanny_Automator\App\Infrastructure\automator_connection_registry();

		return null !== $registry ? $registry->lookup_default( $this->platform_slug )->for_v3_dispatch()->revoked_connection() : null;
	}

	/**
	 * Whether the local token is a grant a validated sign-in stored after `$revoked_at`: not the grant the vendor
	 * refused then. False when either time is unknown.
	 *
	 * @param int $revoked_at When the row was revoked, a unix time; 0 when not known.
	 *
	 * @return bool
	 */
	private function local_token_signed_in_after( int $revoked_at ): bool {

		if ( 0 >= $revoked_at || ! $this->holds_local_token() ) {
			return false;
		}

		return (int) ( $this->local_token_signed_in_at )() > $revoked_at;
	}

	/**
	 * The app's default `/v3` row, or null when it has none to dispatch with.
	 *
	 * @return Connection|null
	 */
	public function default_connection(): ?Connection {

		$registry = \Uncanny_Automator\App\Infrastructure\automator_connection_registry();

		if ( null === $registry ) {
			return null;
		}

		$lookup = $registry->lookup_default( $this->platform_slug )->for_v3_dispatch();

		return $lookup->is_found() ? $lookup->connection() : null;
	}
}
