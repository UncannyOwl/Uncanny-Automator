<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Model_Context_Protocol\Hosted_Bridge;

use RuntimeException;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use Uncanny_Automator\App\Transient\Application\Hosted_Read_Cache;
use Uncanny_Automator\App\Infrastructure\Database\Database;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Hosted_Read_Credential_Option_Store;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Atomic_Option_Lock;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Internal_Token_Configuration;

/**
 * The read credentials the hosted Uncanny Automator service delivered to this site.
 *
 * One entry per hosted sign-in, keyed by the WordPress user and refresh family
 * whose token delivered it, never by an identifier the caller supplies. The
 * secret is encrypted with strong wp-config.php key material, and the
 * encryption binds it to this blog, this site address, its family and its
 * version, so a copy moved anywhere else reads as no credential.
 */
final class Hosted_Read_Credential_Store {

	public const SAVED = 'saved';

	public const UNCHANGED = 'unchanged';

	public const CONFLICT = 'conflict';

	public const BUSY = 'busy';

	public const UNAVAILABLE = 'unavailable';

	public const REVOKED = 'revoked';

	private const OPTION = 'automator_mcp_hosted_read_credentials_v1';

	/** A little longer than the hosted 30-day lifetime, after which the hosted service refuses it anyway. */
	private const RETENTION = 31 * DAY_IN_SECONDS;

	private Hosted_Secret_Box $box;

	private Atomic_Option_Lock $lock;

	private Hosted_Read_Cache $cache;

	private Hosted_Read_Credential_Option_Store $option_store;

	/**
	 * Constructor.
	 */
	public function __construct( ?Internal_Token_Configuration $keys = null, ?Atomic_Option_Lock $lock = null, ?Hosted_Read_Cache $cache = null, ?Hosted_Read_Credential_Option_Store $option_store = null ) {
		$this->box          = new Hosted_Secret_Box( 'uncanny-automator:mcp:hosted-read-credential:v1', $keys );
		$this->lock         = $lock ?? new Atomic_Option_Lock();
		$this->cache        = $cache ?? new Hosted_Read_Cache();
		$this->option_store = $option_store ?? Database::get_hosted_read_credential_option_store();
	}

	/**
	 * Whether strong wp-config.php key material is available to protect a secret.
	 */
	public function is_available(): bool {
		return $this->box->is_available();
	}

	/**
	 * Save one delivery. Versions only move forward; repeating the stored
	 * version with the same secret is a completed delivery, not an error.
	 *
	 * @param callable|null $still_live Checked again under the lock, so a sign-in
	 *                                  revoked while the delivery waited stores nothing.
	 *
	 * @return array{status:string,stored_version:int}
	 */
	public function save( int $user_id, string $family_id, string $client_id, int $version, string $secret, ?callable $still_live = null ): array {
		if ( ! $this->box->is_available() ) {
			return $this->result( self::UNAVAILABLE, 0 );
		}

		$owner = $this->lock->acquire( self::OPTION . '_lock', 15, 2 );
		if ( false === $owner ) {
			return $this->result( self::BUSY, 0 );
		}

		try {
			if ( null !== $still_live && ! $still_live() ) {
				return $this->result( self::REVOKED, 0 );
			}

			$entry_id = $this->entry_id( $user_id, $family_id );
			$hash     = hash( 'sha256', $secret );
			$outcome  = null;

			$saved = $this->change_entries(
				function ( array $stored ) use ( $entry_id, $user_id, $family_id, $client_id, $version, $secret, $hash, &$outcome ): array {
					$entries  = $this->valid_entries( $stored );
					$existing = $entries[ $entry_id ] ?? null;

					if ( is_array( $existing ) ) {
						$stored_version = (int) $existing['version'];
						if ( $version < $stored_version || ( $version === $stored_version && ! hash_equals( (string) $existing['secret_hash'], $hash ) ) ) {
							$outcome = $this->result( self::CONFLICT, $stored_version );

							return $stored;
						}
						if ( $version === $stored_version && null !== $this->decrypt( $existing ) ) {
							$outcome = $this->result( self::UNCHANGED, $stored_version );

							return $stored;
						}
					}

					$envelope = $this->box->seal( $secret, array( $user_id, $family_id, $client_id, $version ) );
					if ( null === $envelope ) {
						$outcome = $this->result( self::UNAVAILABLE, 0 );

						return $stored;
					}

					$entries[ $entry_id ] = array(
						'user_id'     => $user_id,
						'family_id'   => $family_id,
						'client_id'   => $client_id,
						'version'     => $version,
						'secret_hash' => $hash,
						'envelope'    => $envelope,
						'expires_at'  => time() + self::RETENTION,
					);
					$outcome              = $this->result( self::SAVED, $version );

					return $entries;
				}
			);
			if ( ! $saved ) {
				return $this->result( self::BUSY, 0 );
			}

			// A repeated delivery is a reconnect and a new one a connection: the Dashboard must show either at
			// once, not after the cached reads expire.
			if ( self::SAVED === $outcome['status'] || self::UNCHANGED === $outcome['status'] ) {
				$this->cache->clear();
			}

			return $outcome;
		} finally {
			$this->lock->release( self::OPTION . '_lock', $owner );
		}
	}

	/**
	 * The version stored for one sign-in, or 0 when none can be read here.
	 */
	public function stored_version( int $user_id, string $family_id ): int {
		$entry = $this->read_entries()[ $this->entry_id( $user_id, $family_id ) ] ?? null;

		return is_array( $entry ) && null !== $this->decrypt( $entry ) ? (int) $entry['version'] : 0;
	}

	/**
	 * Remove one sign-in's credential.
	 *
	 * @return bool|null Whether a credential was removed, or null when the store was busy.
	 */
	public function delete( int $user_id, string $family_id ): ?bool {
		$owner = $this->lock->acquire( self::OPTION . '_lock', 15, 2 );
		if ( false === $owner ) {
			return null;
		}

		try {
			$entry_id = $this->entry_id( $user_id, $family_id );
			$found    = false;

			$saved = $this->change_entries(
				static function ( array $stored ) use ( $entry_id, &$found ): array {
					if ( ! isset( $stored[ $entry_id ] ) ) {
						return $stored;
					}

					$found = true;
					unset( $stored[ $entry_id ] );

					return $stored;
				}
			);
			if ( ! $saved ) {
				// Not confirmed either way: the caller retries, never reports the credential as already gone.
				return null;
			}
			if ( ! $found ) {
				return false;
			}

			$this->cache->clear();

			return true;
		} finally {
			$this->lock->release( self::OPTION . '_lock', $owner );
		}
	}

	/**
	 * Remove only the credential the hosted service confirmed is no longer usable.
	 * A delivery during the HTTP request must not lose its newer version.
	 *
	 * @since 8.0.0
	 * @param array $credential Credential sent to the hosted service.
	 * @return bool Whether that exact credential is confirmed absent.
	 */
	public function delete_if_matches( array $credential ): bool {
		$owner = $this->lock->acquire( self::OPTION . '_lock', 15, 2 );
		if ( false === $owner ) {
			return false;
		}
		try {
			$id      = $this->entry_id( $credential['user_id'], $credential['family_id'] );
			$retired = false;

			$saved = $this->change_entries(
				static function ( array $entries ) use ( $id, $credential, &$retired ): array {
					if ( ! array_key_exists( $id, $entries ) ) {
						$retired = true;

						return $entries;
					}
					$entry = $entries[ $id ];
					if ( ! is_array( $entry ) || ( $entry['client_id'] ?? null ) !== $credential['client_id']
						|| ( $entry['version'] ?? null ) !== $credential['version']
						|| ( $entry['secret_hash'] ?? null ) !== hash( 'sha256', $credential['secret'] ) ) {
						return $entries;
					}

					$retired = true;
					unset( $entries[ $id ] );

					return $entries;
				}
			);
			if ( ! $saved || ! $retired ) {
				return false;
			}

			$this->cache->clear();

			return true;
		} finally {
			$this->lock->release( self::OPTION . '_lock', $owner );
		}
	}

	/**
	 * Every credential that can be read here, for the outbound client.
	 *
	 * @return list<array{user_id:int,family_id:string,client_id:string,version:int,secret:string}>
	 */
	public function readable(): array {
		$credentials = array();
		foreach ( $this->read_entries() as $entry ) {
			$credential = $this->credential( $entry );
			if ( null !== $credential ) {
				$credentials[] = $credential;
			}
		}

		return $credentials;
	}

	/**
	 * Whether any retained credential is available to inspect later.
	 *
	 * @since 8.0.0
	 */
	public function has_retained_entries(): bool {
		return array() !== $this->read_entries();
	}

	/**
	 * Confirm that a scan covered every retained, readable credential in the
	 * current database value. A failed, changed or malformed read is unproven.
	 *
	 * @since 8.0.0
	 *
	 * @param list<array{user_id:int,family_id:string,client_id:string,version:int,secret:string}> $credentials Previously scanned credentials.
	 */
	public function scan_is_confirmed( array $credentials ): bool {
		$stored = $this->option_store->read_confirmed();
		if ( null === $stored ) {
			return false;
		}
		$fresh = array();
		foreach ( $stored as $entry ) {
			if ( ! is_array( $entry ) || ! is_numeric( $entry['expires_at'] ?? null ) ) {
				return false;
			}
			if ( (int) $entry['expires_at'] <= time() ) {
				continue;
			}
			if (
				! is_int( $entry['user_id'] ?? null )
				|| ! is_string( $entry['family_id'] ?? null ) || ! is_string( $entry['client_id'] ?? null )
				|| ! is_int( $entry['version'] ?? null ) || ! is_string( $entry['secret_hash'] ?? null )
				|| ! is_string( $entry['envelope'] ?? null )
			) {
				return false;
			}
			$credential = $this->credential( $entry );
			if ( null === $credential ) {
				return false;
			}
			$fresh[] = $credential;
		}

		return $fresh === $credentials;
	}

	/**
	 * Open the credential bound to one retained entry.
	 *
	 * @since 8.0.0
	 *
	 * @return array{user_id:int,family_id:string,client_id:string,version:int,secret:string}|null
	 */
	private function credential( array $entry ): ?array {
		$secret = $this->decrypt( $entry );
		if ( null === $secret ) {
			return null;
		}

		return array(
			'user_id'   => (int) $entry['user_id'],
			'family_id' => (string) $entry['family_id'],
			'client_id' => (string) $entry['client_id'],
			'version'   => (int) $entry['version'],
			'secret'    => $secret,
		);
	}

	/**
	 * Read entries that are still within retention and well formed.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function read_entries(): array {
		wp_cache_delete( self::OPTION, 'options' );
		// A failed read can leave a cached absence; allow a later retry to see the option.
		$notoptions = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $notoptions ) && isset( $notoptions[ self::OPTION ] ) ) {
			unset( $notoptions[ self::OPTION ] );
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}

		return $this->valid_entries( get_option( self::OPTION, array() ) );
	}

	/**
	 * The entries a stored value holds that are still within retention and well formed.
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function valid_entries( $stored ): array {
		$entries = array();
		foreach ( is_array( $stored ) ? $stored : array() as $entry_id => $entry ) {
			if (
				is_array( $entry )
				&& is_int( $entry['user_id'] ?? null )
				&& is_string( $entry['family_id'] ?? null )
				&& is_string( $entry['client_id'] ?? null )
				&& is_int( $entry['version'] ?? null )
				&& is_string( $entry['secret_hash'] ?? null )
				&& is_string( $entry['envelope'] ?? null )
				&& (int) ( $entry['expires_at'] ?? 0 ) > time()
			) {
				$entries[ (string) $entry_id ] = $entry;
			}
		}

		return $entries;
	}

	/**
	 * Change the entries from what the database holds now, under the option's lock.
	 *
	 * The caller holds the store's lock, which orders its decisions. This is the write: the stored entries are read
	 * from the database, never from a cache, and a read that failed changes nothing: it never reads as "no
	 * credential", which would write back a list without every other user's credential. The option stays a map,
	 * `array()` when empty, and is created without autoload.
	 *
	 * @param callable $change Takes the stored entries as they are and returns the ones to store; the same map stores nothing.
	 *
	 * @return bool Whether the change was made (or needed none). False when the read failed, the lock stayed held or the write was not kept.
	 */
	private function change_entries( callable $change ): bool {
		try {
			Locked_Option_Change::for_wordpress()->change(
				self::OPTION,
				static function ( $stored ) use ( $change ): array {
					if ( ! is_array( $stored ) ) {
						// Never written over: what is stored is not a map of credentials.
						throw new RuntimeException( 'The stored credentials are not a list.' );
					}

					return $change( $stored );
				},
				array(),
				false,
				false
			);
		} catch ( RuntimeException $not_changed ) {
			return false;
		}

		return true;
	}

	/**
	 * The storage key for one sign-in.
	 */
	private function entry_id( int $user_id, string $family_id ): string {
		return hash( 'sha256', $user_id . "\0" . $family_id );
	}

	/**
	 * Decrypt an entry, or null when it was moved, edited or has no key here.
	 */
	private function decrypt( array $entry ): ?string {
		$secret = $this->box->open( (string) $entry['envelope'], array( (int) $entry['user_id'], (string) $entry['family_id'], (string) $entry['client_id'], (int) $entry['version'] ) );

		return null !== $secret && hash_equals( (string) $entry['secret_hash'], hash( 'sha256', $secret ) ) ? $secret : null;
	}

	/**
	 * @return array{status:string,stored_version:int}
	 */
	private function result( string $status, int $stored_version ): array {
		return array(
			'status'         => $status,
			'stored_version' => $stored_version,
		);
	}
}
