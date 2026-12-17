<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * One of this site's connections as the platform holds it — an entry of
 * `GET /app/v1/connections` (staging-copies contract §3.4), the attachment
 * `POST /app/v1/connections/bind-existing` answers with (§3.3), or the
 * connection `POST /app/v1/connections/adopt` answers with (Facebook Lead Ads
 * signed delivery design, §8).
 *
 * The platform's record is the truth the local `uap_connections` row is
 * repaired from ({@see Connection_Sync}). Every shape describes the account
 * the connection signs in as ({@see External_User}). Only an active
 * connection carries a `connection_signature`, and a signature is never
 * permanent: whenever one is offered it replaces the stored one. Only a list
 * entry that is not active says why it is down ({@see Inactive_Reason},
 * its member `inactive_reason`, platform #1314). A list entry names the
 * connection it took the place of at this site and the account it was bound
 * to before a license move (`replaces_connection_id`, `previous_identity_id`,
 * 2026-12-07, its last two members), each a string or null; what follows from
 * them is the list's applier's ({@see Connection_List_Applier}).
 *
 * @since 8.0.0
 */
final class Platform_Connection {

	public const STATUS_ACTIVE = 'active';

	/**
	 * How this site got the connection: by signing in at the vendor, by
	 * entering an API key here, or by attaching to an account another site
	 * of the same account put on offer.
	 */
	public const ORIGIN_OAUTH   = 'oauth';
	public const ORIGIN_API_KEY = 'api_key';
	public const ORIGIN_SHARED  = 'shared';

	/**
	 * @var string
	 */
	private $connection_id;

	/**
	 * @var string
	 */
	private $integration;

	/**
	 * @var string
	 */
	private $label;

	/**
	 * @var string
	 */
	private $status;

	/**
	 * @var string
	 */
	private $identity_id;

	/**
	 * @var External_User
	 */
	private $external_user;

	/**
	 * @var string
	 */
	private $origin;

	/**
	 * @var bool
	 */
	private $shareable;

	/**
	 * @var string
	 */
	private $connection_signature;

	/**
	 * @var Inactive_Reason|null
	 */
	private $inactive_reason;

	/**
	 * @var int|null
	 */
	private $binding_epoch;

	/**
	 * @var string|null
	 */
	private $replaces_connection_id;

	/**
	 * @var string|null
	 */
	private $previous_identity_id;

	/**
	 * @param string               $connection_id        The platform connection id.
	 * @param string               $integration          The integration slug, lowercase.
	 * @param string               $label                The platform's label.
	 * @param string               $status               The platform's status.
	 * @param string               $identity_id          The account, or '' when not given.
	 * @param External_User        $external_user        The account as the vendor describes it.
	 * @param string               $origin               One of the ORIGIN_* constants, or ''.
	 * @param bool                 $shareable            The per-connection sharing flag.
	 * @param string               $connection_signature The current signature, '' when none.
	 * @param Inactive_Reason|null $inactive_reason      Why it is down; null while active.
	 * @param int|null             $binding_epoch        The platform's binding epoch; null when it gives none.
	 * @param string|null          $replaces             The connection this one took the place of at this site; null when none.
	 * @param string|null          $previous_identity    The account this connection was bound to before a license move; null when none.
	 */
	private function __construct(
		string $connection_id,
		string $integration,
		string $label,
		string $status,
		string $identity_id,
		External_User $external_user,
		string $origin,
		bool $shareable,
		string $connection_signature,
		?Inactive_Reason $inactive_reason,
		?int $binding_epoch = null,
		?string $replaces = null,
		?string $previous_identity = null
	) {
		$this->connection_id          = $connection_id;
		$this->integration            = $integration;
		$this->label                  = $label;
		$this->status                 = $status;
		$this->identity_id            = $identity_id;
		$this->external_user          = $external_user;
		$this->origin                 = $origin;
		$this->shareable              = $shareable;
		$this->connection_signature   = $connection_signature;
		$this->inactive_reason        = $inactive_reason;
		$this->binding_epoch          = $binding_epoch;
		$this->replaces_connection_id = $replaces;
		$this->previous_identity_id   = $previous_identity;
	}

	/**
	 * Read one list entry. An entry that does not say which connection, which
	 * integration and which status it is cannot be matched to anything, so it
	 * is not a connection at all.
	 *
	 * @param mixed $entry One element of the list's `data`.
	 *
	 * @return self|null Null for an entry that cannot be identified.
	 */
	public static function from_list_entry( $entry ): ?self {

		if ( ! is_array( $entry ) ) {
			return null;
		}

		$connection_id = self::text( $entry, 'connection_id' );
		$integration   = strtolower( self::text( $entry, 'integration' ) );
		$status        = self::text( $entry, 'status' );

		if ( '' === $connection_id || '' === $integration || '' === $status ) {
			return null;
		}

		return new self(
			$connection_id,
			$integration,
			self::text( $entry, 'label' ),
			$status,
			self::text( $entry, 'identity_id' ),
			External_User::from_fields( $entry ),
			self::text( $entry, 'origin' ),
			isset( $entry['shareable'] ) && true === $entry['shareable'],
			self::STATUS_ACTIVE === $status ? self::text( $entry, 'connection_signature' ) : '',
			self::STATUS_ACTIVE === $status ? null : Inactive_Reason::from_wire( $entry['inactive_reason'] ?? null ),
			is_int( $entry['binding_epoch'] ?? null ) && 1 <= $entry['binding_epoch'] ? $entry['binding_epoch'] : null,
			self::text_or_null( $entry, 'replaces_connection_id' ),
			self::text_or_null( $entry, 'previous_identity_id' )
		);
	}

	/**
	 * Read a bind-existing attachment (§3.3). It is this site's own, active,
	 * attached connection; without an id and a signature it is not usable.
	 *
	 * @param string               $integration The integration the attachment was asked for.
	 * @param array<string, mixed> $data        The answer's `data`.
	 *
	 * @return self|null Null when the attachment lacks its id or signature.
	 */
	public static function from_attachment( string $integration, array $data ): ?self {

		return self::from_answer( $integration, $data, self::ORIGIN_SHARED );
	}

	/**
	 * Read an adoption (`POST /app/v1/connections/adopt`): this site's own,
	 * active connection to the account whose credential it handed over. It
	 * was not attached from another site, and how the platform classifies its
	 * origin is the list's to say, so the origin is left unknown. Without an
	 * id and a signature it is not usable.
	 *
	 * @since 8.0.0
	 *
	 * @param string               $integration The integration the credential was adopted for.
	 * @param array<string, mixed> $data        The answer's `data`.
	 *
	 * @return self|null Null when the answer lacks its id or signature.
	 */
	public static function from_adoption( string $integration, array $data ): ?self {

		return self::from_answer( $integration, $data, '' );
	}

	/**
	 * @return string
	 */
	public function connection_id(): string {
		return $this->connection_id;
	}

	/**
	 * @return string
	 */
	public function integration(): string {
		return $this->integration;
	}

	/**
	 * @return string
	 */
	public function label(): string {
		return $this->label;
	}

	/**
	 * @return string
	 */
	public function status(): string {
		return $this->status;
	}

	/**
	 * @return string '' when the platform gave none.
	 */
	public function identity_id(): string {
		return $this->identity_id;
	}

	/**
	 * @return string The account as the vendor names it, for example an email address; '' when not given.
	 */
	public function external_user_label(): string {
		return $this->external_user->label();
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string The account's display name; '' when not given.
	 */
	public function external_user_name(): string {
		return $this->external_user->name();
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string The account's photo, an https:// address; '' when not given or not one.
	 */
	public function external_user_avatar_url(): string {
		return $this->external_user->avatar_url();
	}

	/**
	 * The account as the platform describes it, to keep in a row's metadata
	 * ({@see External_User::into()}).
	 *
	 * @since 8.3.0
	 *
	 * @return External_User
	 */
	public function external_user(): External_User {
		return $this->external_user;
	}

	/**
	 * @return string One of the ORIGIN_* constants, or '' when the platform
	 *                does not know it (`null`, contract §9) — never this
	 *                site's own.
	 */
	public function origin(): string {
		return $this->origin;
	}

	/**
	 * @return bool
	 */
	public function is_shareable(): bool {
		return $this->shareable;
	}

	/**
	 * @return string '' unless the connection is active.
	 */
	public function connection_signature(): string {
		return $this->connection_signature;
	}

	/**
	 * Why the platform holds the connection down.
	 *
	 * @since 8.3.0
	 *
	 * @return Inactive_Reason|null Null while it is active; `ended_by_platform`
	 *                              when a down connection names no reason, or
	 *                              one the plugin does not know.
	 */
	public function inactive_reason(): ?Inactive_Reason {
		return $this->inactive_reason;
	}

	/**
	 * The platform's binding epoch (platform #1343): a
	 * number that changes whenever the platform's binding of this connection
	 * changes (its status, license, site or account, or a take-down's reason).
	 * Compared for equality only.
	 *
	 * @since 8.3.0
	 *
	 * @return int|null Null when the platform gives none (a platform without it).
	 */
	public function binding_epoch(): ?int {
		return $this->binding_epoch;
	}

	/**
	 * The connection id this entry took the place of at this site, for the
	 * same app and account: the platform names it only when a site move
	 * exchanged the two itself. Told for as long as the entry exists; a later
	 * exchange names the newer id.
	 *
	 * @since 8.3.0
	 *
	 * @return string|null Null when the platform records none.
	 */
	public function replaces_connection_id(): ?string {
		return $this->replaces_connection_id;
	}

	/**
	 * The account (`identity_id`) this same connection was bound to before a
	 * license move joined it to the one the entry names. Told for as long as
	 * the entry exists; a later move names the account it moved from.
	 *
	 * @since 8.3.0
	 *
	 * @return string|null Null when the platform never changed the account behind this connection.
	 */
	public function previous_identity_id(): ?string {
		return $this->previous_identity_id;
	}

	/**
	 * @return bool
	 */
	public function is_active(): bool {
		return self::STATUS_ACTIVE === $this->status;
	}

	/**
	 * An active connection with a signature: a local row can work with it.
	 *
	 * @return bool
	 */
	public function is_usable(): bool {
		return $this->is_active() && '' !== $this->connection_signature;
	}

	/**
	 * Whether this is the platform's connection for a local row: the same
	 * connection id, the connection that replaced the row's, or the same
	 * account of the same integration.
	 *
	 * @param Connection $row A local row.
	 *
	 * @return bool
	 */
	public function concerns( Connection $row ): bool {

		if ( $this->connection_id === $row->connection_id() || $this->replaces_connection_id === $row->connection_id() ) {
			return true;
		}

		return $this->integration === $row->integration()
			&& '' !== $this->identity_id
			&& $this->identity_id === (string) $row->identity_id();
	}

	/**
	 * An active connection a write answered with: bind-existing and adopt
	 * both answer `{connection_id, connection_signature, identity_id,
	 * external_user_label, external_user_name, external_user_avatar_url}`,
	 * the last two '' when the platform knows no name or photo.
	 *
	 * @param string               $integration The integration the write was for.
	 * @param array<string, mixed> $data        The answer's `data`.
	 * @param string               $origin      One of the ORIGIN_* constants, or '' when unknown.
	 *
	 * @return self|null Null when the answer lacks its id or signature.
	 */
	private static function from_answer( string $integration, array $data, string $origin ): ?self {

		$connection_id = self::text( $data, 'connection_id' );
		$signature     = self::text( $data, 'connection_signature' );

		if ( '' === $connection_id || '' === $signature ) {
			return null;
		}

		return new self(
			$connection_id,
			strtolower( $integration ),
			'',
			self::STATUS_ACTIVE,
			self::text( $data, 'identity_id' ),
			External_User::from_fields( $data ),
			$origin,
			false,
			$signature,
			null
		);
	}

	/**
	 * A member the contract types as a string or null.
	 *
	 * @param array<mixed> $source The decoded object.
	 * @param string       $key    The field.
	 *
	 * @return string|null The field, trimmed; null when it is null, empty or not a string.
	 */
	private static function text_or_null( array $source, string $key ): ?string {

		$value = isset( $source[ $key ] ) && is_string( $source[ $key ] ) ? trim( $source[ $key ] ) : '';

		return '' !== $value ? $value : null;
	}

	/**
	 * @param array<mixed> $source The decoded object.
	 * @param string       $key    The field.
	 *
	 * @return string The field as a string, '' when absent or not scalar.
	 */
	private static function text( array $source, string $key ): string {

		return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? trim( (string) $source[ $key ] ) : '';
	}
}
