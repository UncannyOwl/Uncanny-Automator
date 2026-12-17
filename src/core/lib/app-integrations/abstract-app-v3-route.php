<?php
namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure_Message;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Connection_Not_Found_Exception;
use Uncanny_Automator\App\Infrastructure\Connections\Copy_Quarantine_State;
use Uncanny_Automator\App\Infrastructure\Connections\Default_Connection_Lookup;
use Uncanny_Automator\App\Infrastructure\Connections\Registry_Read_Failed_Exception;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;

/**
 * Which platform connection an app moving from `/v2` to `/v3` holds, and where
 * its calls go.
 *
 * An app moves one of two ways (`app/Integrations/README-v3.md` on the
 * platform, "Moving a `/v2` integration onto the platform", step 1): its
 * `/v2` sign-in is taken over with no new sign-in ({@see App_Account_Adoption}),
 * or, when its triggers need a permission the `/v2` sign-in never asked for,
 * its owner signs in again through the platform's own sign-in.
 *
 * | The site holds    | An app with a take-over                                  | An app whose owner signs in again        |
 * |-------------------|----------------------------------------------------------|------------------------------------------|
 * | the local token   | the take-over's connection alone ({@see App_Account_Adoption::connection()}) | its default row with an identity |
 * | no local token    | its default row with an identity; none while a take-over's cancellation is owed | its default row with an identity |
 *
 * The local token is an `access_token` or `refresh_token` in the app's
 * option ({@see self::has_local_token()}; an app that stores it another way
 * says so).
 *
 * Where the calls go is {@see App_Platform_Route}'s rule, with the app's
 * off-switch `automator_{platform_slug}_v3_actions`.
 *
 * | The app supplies       | What it is                                              |
 * |------------------------|---------------------------------------------------------|
 * | `platform_slug()`      | its slug on the platform, for example `google_sheets`   |
 * | `local_token_option()` | the option its `/v2` token is stored in                  |
 * | `new_adoption()`       | its take-over; none by default (its owner signs in again) |
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class App_V3_Route {

	/**
	 * Returns the take-over's connection, or null.
	 *
	 * @var callable(): ?Connection
	 */
	private $take_over;

	/**
	 * Whether the take-over's connection comes from the constructor's resolver, which {@see strict_connection()} then
	 * asks as it is.
	 *
	 * @var bool
	 */
	private $custom_take_over;

	/**
	 * The shared rule.
	 *
	 * @var App_Platform_Route
	 */
	private $route;

	/**
	 * @param callable|null $take_over Returns the connection the site uses while it holds the token, or null: the
	 *                                 take-over's when not given, or the default row an app with none signed in to.
	 */
	public function __construct( ?callable $take_over = null ) {

		$this->custom_take_over = null !== $take_over;
		$this->take_over        = $take_over ?? function (): ?Connection {
			$adoption = $this->new_adoption();

			return null !== $adoption ? $adoption->connection() : $this->signed_in_connection();
		};

		$this->route = new App_Platform_Route(
			$this->platform_slug(),
			function (): bool {
				return $this->has_local_token();
			},
			function (): ?Connection {
				return $this->resolve();
			},
			function (): int {
				$adoption = $this->new_adoption();

				return null !== $adoption ? $adoption->signed_in_at() : 0;
			},
			function (): ?Connection {
				return $this->used_revoked_connection();
			}
		);
	}

	/**
	 * The app's slug on the platform, for example `google_sheets`.
	 *
	 * @return string
	 */
	abstract protected function platform_slug(): string;

	/**
	 * The option the app's `/v2` token is stored in.
	 *
	 * @return string
	 */
	abstract public function local_token_option(): string;

	/**
	 * The app's take-over; null for an app with none, whose owner signs in again through the platform's sign-in.
	 *
	 * @return App_Account_Adoption|null
	 */
	protected function new_adoption(): ?App_Account_Adoption {

		return null;
	}

	/**
	 * Whether the site holds the app's `/v2` token: a stored access or refresh token.
	 *
	 * @return bool
	 */
	public function has_local_token(): bool {

		return $this->holds_token( automator_get_option( $this->local_token_option(), array() ) );
	}

	/**
	 * Whether a stored grant is the app's `/v2` token: an access or refresh token. An app that stores it another way
	 * says so here.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $grant The option's value.
	 *
	 * @return bool
	 */
	protected function holds_token( $grant ): bool {

		return is_array( $grant ) && ( ! empty( $grant['access_token'] ) || ! empty( $grant['refresh_token'] ) );
	}

	/**
	 * {@see has_local_token()}, read fresh from the database.
	 *
	 * @return bool
	 *
	 * @throws \RuntimeException When the option can't be read.
	 */
	private function has_local_token_strictly(): bool {

		return $this->holds_token( automator_options()->get_option_strictly( $this->local_token_option(), array() ) );
	}

	/**
	 * Whether the app's calls go to `/v3`.
	 *
	 * @return bool
	 */
	public function uses_v3(): bool {

		return $this->route->uses_v3();
	}

	/**
	 * Whether the vendor refused the account the app's connection is on
	 * ({@see App_Platform_Route::is_revoked()}).
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function is_revoked(): bool {

		return $this->route->is_revoked();
	}

	/**
	 * The shared rule this route answers with, for the gate that deletes the
	 * token once `/v3` is proven ({@see App_Local_Token_Retirement}).
	 *
	 * @return App_Platform_Route
	 */
	public function platform_route(): App_Platform_Route {

		return $this->route;
	}

	/**
	 * The platform connection the app's `/v3` calls carry, or null.
	 *
	 * @return Connection|null
	 */
	public function connection(): ?Connection {

		return $this->route->connection();
	}

	/**
	 * The connection {@see connection()} resolves, for a caller that must not take an unreadable store for no
	 * connection: a disconnect, which removes the site's credentials after it. The same rule, read strictly.
	 *
	 * @since 8.3.0
	 *
	 * @return Connection|null Null only when every read answered and no usable connection resolves.
	 *
	 * @throws Registry_Read_Failed_Exception When the connection registry does not answer.
	 * @throws \RuntimeException             When the `/v2` token, the site's stored state or the take-over's state
	 *                                       can't be read.
	 */
	public function strict_connection(): ?Connection {

		if ( $this->has_local_token_strictly() ) {
			$row = $this->custom_take_over ? ( $this->take_over )() : $this->strict_take_over();
		} else {
			$adoption = $this->new_adoption();
			if ( null !== $adoption && $adoption->is_cancelling() ) {
				return null;
			}
			$row = $this->strict_default();
		}

		return $row instanceof Connection && $this->is_usable( $row ) ? $row : null;
	}

	/**
	 * The take-over's confirmed row, read strictly; an app with no take-over uses its default row.
	 *
	 * @return Connection|null
	 */
	private function strict_take_over(): ?Connection {

		$adoption = $this->new_adoption();
		if ( null === $adoption ) {
			return $this->strict_default();
		}

		$id = $adoption->strict_confirmed_connection_id();

		return '' === $id ? null : $this->strict_registry()->read_by_connection_id( $id );
	}

	/**
	 * The app's default `/v3` row, read strictly.
	 *
	 * @return Connection|null
	 */
	private function strict_default(): ?Connection {

		if ( ( new Copy_Quarantine_State() )->is_blocking_strictly() ) {
			return null;
		}

		$lookup = $this->strict_registry()->lookup_default( $this->platform_slug() )->for_v3_dispatch();
		if ( Default_Connection_Lookup::STATE_LOOKUP_FAILED === $lookup->state() ) {
			throw new Registry_Read_Failed_Exception( esc_html( sprintf( 'Reading the %s default connection failed.', $this->platform_slug() ) ) );
		}

		return $lookup->is_found() ? $lookup->connection() : null;
	}

	/**
	 * @return \Uncanny_Automator\App\Infrastructure\Connections\Connection_Registry
	 */
	private function strict_registry() {

		$registry = automator_connection_registry();
		if ( null === $registry ) {
			throw new Registry_Read_Failed_Exception( 'The connection registry is unavailable.' );
		}

		return $registry;
	}

	/**
	 * What {@see connection()} accepts: an active, signed `/v3` row of this app with an identity.
	 *
	 * @param Connection $row The row.
	 *
	 * @return bool
	 */
	private function is_usable( Connection $row ): bool {

		return $this->platform_slug() === $row->integration() && $row->is_active()
			&& Connection::PLATFORM_VERSION_V3 === $row->platform_version()
			&& '' !== (string) $row->connection_signature() && '' !== (string) $row->identity_id();
	}

	/**
	 * The envelope a `/v3` call is sent with.
	 *
	 * @param string $app_name The app's name, for the sentence when there is no connection.
	 *
	 * @return array{connection_id: string, connection_signature: string}
	 * @throws Connection_Not_Found_Exception When the site holds no connection to send with.
	 */
	public function credentials( string $app_name ): array {

		$connection = $this->connection();

		if ( null === $connection ) {
			$not_found = Platform_Failure_Message::for_lookup( $this->missing(), $app_name )->to_connection_not_found_exception();
			throw $not_found;
		}

		return array(
			'connection_id'        => $connection->connection_id(),
			'connection_signature' => (string) $connection->connection_signature(),
		);
	}

	/**
	 * The take-over's connection on a site with the token, else the app's
	 * default row while no take-over's cancellation is owed. An app with no
	 * take-over uses its default row either way. A token that can't be read
	 * resolves no connection: the default row may be another login.
	 *
	 * @return Connection|null
	 */
	private function resolve(): ?Connection {

		try {
			$holds_token = $this->holds_token( automator_options()->get_option_or_fail( $this->local_token_option(), array() ) );
		} catch ( \RuntimeException $error ) {
			// An unread token is neither held nor absent: the default row may be another login. No connection.
			return null;
		}

		if ( $holds_token ) {
			return ( $this->take_over )();
		}

		$adoption = $this->new_adoption();
		if ( null !== $adoption && $adoption->is_cancelling() ) {
			return null;
		}

		return $this->signed_in_connection();
	}

	/**
	 * The row of the connection the site uses, when the vendor refused its account; null otherwise. With the `/v2`
	 * token and a take-over that confirmed its connection, that connection, by its id: the default row may be another
	 * login, whose revocation says nothing about this one. Otherwise the default row, as before: without the token it
	 * is the row actions use, and with the token and no take-over a revoked default row still sends the site to `/v3`
	 * to be told to reconnect. A registry that can't answer says nothing. {@see App_Platform_Route::is_revoked()}
	 * then lets a local token a sign-in stored after that revocation through.
	 *
	 * @return Connection|null
	 */
	private function used_revoked_connection(): ?Connection {

		$registry = automator_connection_registry();
		if ( null === $registry ) {
			return null;
		}

		$adoption      = $this->has_local_token() ? $this->new_adoption() : null;
		$connection_id = null === $adoption ? '' : $adoption->confirmed_connection_id();
		if ( '' === $connection_id ) {
			return $registry->lookup_default( $this->platform_slug() )->for_v3_dispatch()->revoked_connection();
		}

		try {
			$row = $registry->read_by_connection_id( $connection_id );
		} catch ( Registry_Read_Failed_Exception $error ) {
			return null;
		}

		return null !== $row && $row->is_revoked() ? $row : null;
	}

	/**
	 * The app's default row, with its identity: the account is an identity,
	 * so a row without one is no account to use.
	 *
	 * @return Connection|null
	 */
	private function signed_in_connection(): ?Connection {

		$row = $this->route->default_connection();

		return null !== $row && '' !== (string) $row->identity_id() ? $row : null;
	}

	/**
	 * Why there is no connection: the default row's state, or none when a
	 * row resolves but is not this site's to use.
	 *
	 * @return Default_Connection_Lookup
	 */
	private function missing(): Default_Connection_Lookup {

		$registry = automator_connection_registry();

		if ( null === $registry ) {
			return Default_Connection_Lookup::lookup_failed();
		}

		$lookup = $registry->lookup_default( $this->platform_slug() )->for_v3_dispatch();

		return $lookup->is_found() ? Default_Connection_Lookup::none() : $lookup;
	}
}
