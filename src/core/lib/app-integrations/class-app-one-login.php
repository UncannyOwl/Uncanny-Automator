<?php
namespace Uncanny_Automator\App_Integrations;

use Throwable;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Connection_Registry;
use Uncanny_Automator\App\Infrastructure\Connections\Connection_Sync_Result;
use Uncanny_Automator\App\Infrastructure\Connections\Disconnect_Result;
use Uncanny_Automator\App\Infrastructure\Connections\Superseded_Connections;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Atomic_Option_Lock;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;

/**
 * One login of an app per site, until the plugin offers several.
 *
 * The platform adds a connection for every new login of an app (a sign-in, a
 * take-over) and leaves the earlier one active until the site disconnects it.
 * So the login that lands last is kept, and every other connection of the app
 * the platform still holds for this site is ended: an active one, and one a
 * later sign-in could bring back (revoked, or waiting for a new sign-in). A
 * row this copy inherited (quarantined) and a `/v2` row are never sent
 * anywhere.
 *
 * Ending is tried once, at the login, under the app's lock (the lead,
 * 2026-12-02): no retry, no schedule. A login the platform didn't end (only
 * 200 and 404 end one) stays on the app's settings page, named, with a button
 * that sends the same Disconnect once more ({@see still_connected()},
 * {@see end_replaced()}). The page reads the rows as they are now, so a login
 * ended some other way leaves the page with its row.
 *
 * Which login is newest is decided by its registry row, never by the order the
 * requests happen to run in: every login stores a new row, made the app's
 * default, and row ids only grow. The login kept is recorded with its row id.
 * A login is kept only when it is newer than the one recorded (or that one is
 * gone), so a request that runs late, for a login a newer one replaced, keeps
 * nothing and ends nothing new.
 *
 * Every other login is marked superseded ({@see Superseded_Connections}) when
 * the decision is made. From then on it never acts for the site (the registry
 * resolves no default from it, and never makes it the sole default, so the
 * owner's Disconnect of the login kept does not put it back in use), and it is
 * the only kind of row this ends. A marked row is never kept, and the login
 * kept is never marked, so the newest login is never ended.
 *
 * A sign-in inside the platform's grace window restores the same connection,
 * and the platform's Disconnect takes the connection id alone, so a DELETE for
 * an old login could end the login that just came back. A sign-in's store, and
 * each DELETE, are made under the app's lock, never at the same time. A store
 * replaces the row of its connection, and the login is kept only once its new
 * row is read back unmarked, so a DELETE is never sent for the connection of
 * the login kept. A DELETE sent to a connection lately may still have reached
 * the platform after the sign-in restored it: the login is checked against the
 * platform's list, and stays checking until a list read answers.
 *
 * A login's Disconnect ends its watched items on the platform in the same
 * step, so nothing is withdrawn first.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
final class App_One_Login {

	/** The statuses of a connection the platform still holds for this site. */
	const HELD = array( Connection::STATUS_ACTIVE, Connection::STATUS_REVOKED, Connection::STATUS_REQUIRES_REAUTH );

	/** Seconds the lock is held at most: a decision, or one login's disconnect. */
	const LOCK_TTL = 60;

	/** Seconds each disconnect waits for the lock. */
	const END_WAIT = 10;

	/** Seconds a sign-in's store waits for the lock: longer than it is ever held, so it is never refused for a DELETE being sent. */
	const STORE_WAIT = 65;

	/** Seconds a DELETE sent is remembered, for a sign-in that brings its connection back. */
	const SENT_FOR = HOUR_IN_SECONDS;

	/** What a login that landed is: kept and usable. */
	const KEPT = 'kept';

	/** What a login that landed is: ended by a DELETE sent lately; the owner signs in again. */
	const SIGN_IN_AGAIN = 'sign_in_again';

	/** What a login that landed is: a DELETE was sent to it lately, and no list read has answered yet. */
	const CHECKING = 'checking';

	/**
	 * @var string The app's platform slug.
	 */
	private $slug;

	/**
	 * @var string The option that records the login kept, the DELETEs sent and the login being checked.
	 */
	private $record_option;

	/**
	 * @var string The option name of the app's lock.
	 */
	private $lock_name;

	/**
	 * Ends one login on the platform.
	 *
	 * @var callable(Connection): Disconnect_Result
	 */
	private $disconnect;

	/**
	 * @var Superseded_Connections
	 */
	private $superseded;

	/**
	 * @var Atomic_Option_Lock
	 */
	private $lock;

	/**
	 * Reads the platform's list for a login: true while it holds it active,
	 * false when it doesn't, null when no list was read.
	 *
	 * @var callable(Connection): ?bool
	 */
	private $confirm;

	/**
	 * @param string                      $slug          The app's platform slug.
	 * @param string                      $record_option The option that records the login kept.
	 * @param string                      $lock_name     The option name of the app's lock.
	 * @param callable                    $disconnect    Ends one login: `( Connection ): Disconnect_Result`.
	 * @param Superseded_Connections|null $superseded    The marks of the logins replaced.
	 * @param Atomic_Option_Lock|null     $lock          The lock decisions are made under.
	 * @param callable|null               $confirm       The platform's list on a login: `( Connection ): ?bool`. Connection sync by default.
	 */
	public function __construct( string $slug, string $record_option, string $lock_name, callable $disconnect, ?Superseded_Connections $superseded = null, ?Atomic_Option_Lock $lock = null, ?callable $confirm = null ) {
		$this->slug          = strtolower( $slug );
		$this->record_option = $record_option;
		$this->lock_name     = $lock_name;
		$this->disconnect    = $disconnect;
		$this->superseded    = $superseded ?? new Superseded_Connections();
		$this->lock          = $lock ?? new Atomic_Option_Lock();
		$this->confirm       = $confirm ?? array( self::class, 'list_says' );
	}

	/**
	 * Connection sync reads the platform's list for the login (a
	 * `CONNECTION_INACTIVE` repair: a connection the list holds down, or no
	 * longer holds, is marked so), then the row says. A repair that read no
	 * list (paused for a minute after the last, deferred, or the read failed)
	 * answers null: nothing is known, and the login stays checking.
	 *
	 * @param Connection $row The login.
	 *
	 * @return bool|null
	 */
	private static function list_says( Connection $row ) {
		$sync = \Uncanny_Automator\App\Infrastructure\automator_connection_sync();
		if ( null === $sync ) {
			return null;
		}

		$result = $sync->repair( $row->connection_id(), 'CONNECTION_INACTIVE' );
		if ( in_array( $result->status(), array( Connection_Sync_Result::STATUS_FAILED, Connection_Sync_Result::STATUS_DEFERRED ), true ) ) {
			return null;
		}

		$current = automator_connection_registry()->get_by_id( $row->id() );

		return null !== $current && $current->is_active();
	}

	/**
	 * A sign-in landed: store its row, keep it, and end every other login, once.
	 *
	 * The store is made under the app's lock, so it never meets a DELETE being
	 * sent. The login is kept only once its row is read back, unmarked: a
	 * store that left an old row of the connection in place keeps nothing and
	 * ends nothing.
	 *
	 * @param string   $connection_id The connection of the login that landed.
	 * @param callable $store         The sign-in's store of its row: `(): void`.
	 *
	 * @return string self::KEPT; self::SIGN_IN_AGAIN when a newer login replaced
	 *                it, or a DELETE ended it; self::CHECKING while no list read says.
	 * @throws \RuntimeException When the lock can't be taken, or the row isn't stored: nothing is ended.
	 */
	public function keep( $connection_id, callable $store ): string {
		$connection_id = (string) $connection_id;
		if ( '' === $connection_id ) {
			throw new \RuntimeException( 'A sign-in names its connection.' );
		}

		$owner = $this->lock->acquire( $this->lock_name, self::LOCK_TTL, self::STORE_WAIT );
		if ( false === $owner ) {
			throw new \RuntimeException( 'Another change to this app\'s connection is still being made.' );
		}

		try {
			$store();
			$this->stored( $connection_id );
			$this->decide( $connection_id );
			$replaced = $connection_id !== $this->record()['connection_id'];
			$recheck  = $replaced ? null : $this->sent_to( $connection_id );
		} catch ( \RuntimeException $error ) {
			throw $error;
		} catch ( Throwable $error ) {
			throw new \RuntimeException( 'The registry could not be read or written: ' . esc_html( $error->getMessage() ) );
		} finally {
			$this->lock->release( $this->lock_name, $owner );
		}

		$this->end_replaced();

		if ( $replaced ) {
			// A newer login landed while this one was being stored: it was ended in its place.
			return self::SIGN_IN_AGAIN;
		}

		return null === $recheck ? self::KEPT : $this->check( $recheck );
	}

	/**
	 * The login being checked, checked again: for the settings page.
	 *
	 * @return string '' when none is; else self::KEPT (the list holds it
	 *                active: the check is over), self::SIGN_IN_AGAIN or self::CHECKING.
	 */
	public function check_pending(): string {
		try {
			$record = $this->record();
		} catch ( \RuntimeException $unread ) {
			// An unanswered read says nothing about the check: it stays, and the page goes on.
			return '';
		}

		if ( '' === $record['checking'] || $record['checking'] !== $record['connection_id'] ) {
			return '';
		}

		$registry = automator_connection_registry();
		$row      = null !== $registry ? $registry->get_by_id( $record['row_id'] ) : null;
		if ( null === $row || $row->connection_id() !== $record['checking'] ) {
			try {
				$this->forget_check( $record['checking'] );
			} catch ( \RuntimeException $unwritten ) {
				// Left as it is: the next page load forgets it.
				return '';
			}
			return '';
		}

		return $this->check( $row );
	}

	/**
	 * The logins replaced that the platform still holds, as their rows are
	 * now: each one's connection and name (the account's label, the row's
	 * label, or '' when it has neither).
	 *
	 * @return array<int, array{connection_id: string, name: string}>
	 */
	public function still_connected(): array {
		try {
			$rows = $this->replaced();
		} catch ( Throwable $error ) {
			return array();
		}

		return array_map(
			static function ( Connection $row ) {
				return array(
					'connection_id' => $row->connection_id(),
					'name'          => self::name_of( $row ),
				);
			},
			$rows
		);
	}

	/**
	 * End every login replaced the platform still holds, once each, under
	 * the app's lock: at a sign-in, and from the settings page's button.
	 *
	 * @return string[] The names of the logins not ended ('' for one with no name).
	 */
	public function end_replaced(): array {
		try {
			$rows = $this->replaced();
		} catch ( Throwable $error ) {
			return array( '' );
		}

		$left = array();
		foreach ( $rows as $row ) {
			if ( ! $this->end( $row ) ) {
				$left[] = self::name_of( $row );
			}
		}

		return $left;
	}

	/**
	 * A login's name: the account's label, else the row's.
	 *
	 * @param Connection $row The login.
	 *
	 * @return string
	 */
	private static function name_of( Connection $row ): string {
		$label = $row->metadata()['external_user_label'] ?? '';
		if ( is_string( $label ) && '' !== trim( $label ) ) {
			return trim( $label );
		}

		return trim( (string) $row->label() );
	}

	/**
	 * Under the lock, after the store: the connection's row is there, the
	 * app's `/v3` row, and not a login replaced.
	 *
	 * @param string $landed The connection of the login that landed.
	 *
	 * @return void
	 * @throws \RuntimeException When it isn't.
	 */
	private function stored( string $landed ): void {
		$row = $this->registry()->get_by_connection_id( $landed );
		if ( null === $row
			|| $this->slug !== $row->integration()
			|| Connection::PLATFORM_VERSION_V3 !== $row->platform_version()
			|| in_array( $row->id(), $this->superseded->ids( $this->slug, true ), true ) ) {
			throw new \RuntimeException( 'The sign-in\'s connection was not stored.' );
		}
	}

	/**
	 * Under the lock: keep the newest login (the one that landed, or the app's
	 * default, when newer than the one recorded), mark every other login the
	 * platform still holds, and forget the marks of rows that are gone.
	 *
	 * @param string $landed The connection of the login that landed.
	 *
	 * @return void
	 * @throws \RuntimeException When there is no registry, or the marks can't be changed.
	 * @throws \Uncanny_Automator\App\Infrastructure\Connections\Registry_Read_Failed_Exception When it can't be read.
	 */
	private function decide( string $landed ): void {
		$held   = $this->held( $this->registry() );
		$marked = $this->superseded->ids( $this->slug, true );

		// The record changes on what the database holds now: a check forgotten or a DELETE stamped by another
		// request meanwhile is kept, never overwritten by a copy read earlier.
		$kept = null;
		$this->change_record(
			function ( array $record ) use ( $held, $marked, $landed, &$kept ) {
				$kept = $this->newest( $held, $marked, $record, $landed );
				if ( null !== $kept && $kept->id() !== $record['row_id'] ) {
					$record['connection_id'] = $kept->connection_id();
					$record['row_id']        = $kept->id();
					$record['checking']      = '';
				}

				$record['sent'] = array_filter(
					$record['sent'],
					static function ( $sent_at ) {
						return $sent_at >= time() - self::SENT_FOR;
					}
				);

				return $record;
			}
		);

		$present = array();
		$replace = array();
		foreach ( $held as $row ) {
			$present[] = $row->id();
			if ( null !== $kept && $row->id() !== $kept->id() && ! in_array( $row->id(), $marked, true ) ) {
				$replace[] = $row->id();
			}
		}

		if ( array() !== $replace ) {
			$this->superseded->mark( $this->slug, $replace );
		}
		$gone = array_diff( $marked, $present );
		if ( array() !== $gone ) {
			$this->superseded->forget( $this->slug, $gone );
		}
	}

	/**
	 * Under the lock, after a sign-in landed: the login kept, when it is the
	 * connection that landed and a DELETE was sent to it lately. That DELETE
	 * may have reached the platform after the sign-in restored the connection.
	 * The DELETE is forgotten; the login is checked until a list read answers.
	 *
	 * @param string $landed The connection of the login that landed.
	 *
	 * @return Connection|null
	 */
	private function sent_to( string $landed ) {
		$arm    = false;
		$record = $this->change_record(
			static function ( array $record ) use ( $landed, &$arm ) {
				if ( $landed !== $record['connection_id'] || ! isset( $record['sent'][ $landed ] ) ) {
					return $record;
				}

				$arm = true;
				unset( $record['sent'][ $landed ] );
				$record['checking'] = $landed;

				return $record;
			}
		);

		return $arm ? $this->registry()->get_by_id( $record['row_id'] ) : null;
	}

	/**
	 * What the platform's list says of the login being checked. An answer
	 * ends the check; no answer leaves it.
	 *
	 * @param Connection $row The login kept.
	 *
	 * @return string self::KEPT, self::SIGN_IN_AGAIN or self::CHECKING.
	 */
	private function check( Connection $row ): string {
		$active = ( $this->confirm )( $row );
		if ( null === $active ) {
			return self::CHECKING;
		}

		try {
			$this->forget_check( $row->connection_id() );
		} catch ( \RuntimeException $unwritten ) {
			// The answer stands; the check is forgotten on a later page load.
			unset( $unwritten );
		}

		return true === $active ? self::KEPT : self::SIGN_IN_AGAIN;
	}

	/**
	 * The check of a connection is over.
	 *
	 * @param string $connection_id The connection checked.
	 *
	 * @return void
	 */
	private function forget_check( string $connection_id ): void {
		$this->change_record(
			static function ( array $record ) use ( $connection_id ) {
				if ( $connection_id === $record['checking'] ) {
					$record['checking'] = '';
				}

				return $record;
			}
		);
	}

	/**
	 * The login to keep: the one recorded while it is held and not marked, or
	 * a newer one that landed (the connection named, or the app's default,
	 * which every landing makes it). A marked row is never kept.
	 *
	 * @param Connection[] $held   The app's held `/v3` rows.
	 * @param int[]        $marked The app's marked row ids.
	 * @param array        $record The record.
	 * @param string       $landed The connection of the login that landed.
	 *
	 * @return Connection|null
	 */
	private function newest( array $held, array $marked, array $record, string $landed ) {
		$kept = null;
		foreach ( $held as $row ) {
			if ( $row->id() === $record['row_id'] && ! in_array( $row->id(), $marked, true ) ) {
				$kept = $row;
			}
		}

		foreach ( $held as $row ) {
			$landing = $row->connection_id() === $landed || ( $row->is_default() && $row->is_active() );
			if ( ! $landing || in_array( $row->id(), $marked, true ) ) {
				continue;
			}
			if ( null === $kept || $row->id() > $kept->id() ) {
				$kept = $row;
			}
		}

		return $kept;
	}

	/**
	 * The marked logins the platform still holds, read fresh.
	 *
	 * @return Connection[]
	 * @throws \RuntimeException When there is no registry.
	 * @throws \Uncanny_Automator\App\Infrastructure\Connections\Registry_Read_Failed_Exception When it can't be read.
	 */
	private function replaced(): array {
		$marked = $this->superseded->ids( $this->slug, true );

		return array_values(
			array_filter(
				$this->held( $this->registry() ),
				static function ( Connection $row ) use ( $marked ) {
					return in_array( $row->id(), $marked, true );
				}
			)
		);
	}

	/**
	 * Under the lock, end one marked login, unless it changed since it was
	 * read: it is gone, no longer marked, kept, or its connection is the one
	 * kept. A DELETE that reached the platform is remembered by connection
	 * ({@see sent_to()}); one the platform removed, or no longer knows, ends
	 * the mark.
	 *
	 * @param Connection $row The marked login.
	 *
	 * @return bool Whether the login is ended (or no longer one to end).
	 */
	private function end( Connection $row ): bool {
		$owner = $this->lock->acquire( $this->lock_name, self::LOCK_TTL, self::END_WAIT );
		if ( false === $owner ) {
			return false;
		}

		try {
			$record  = $this->record();
			$current = $this->registry()->get_by_id( $row->id() );
			if ( null === $current || ! $this->is_to_end( $current, $record ) ) {
				return true;
			}

			// The DELETE is on the record before it is sent: a stamp lost after the platform answered would let a
			// sign-in that restores this connection go unchecked. No stamp, no DELETE.
			$connection_id = $current->connection_id();
			$sent_at       = time();
			$earlier       = null;
			$this->change_record(
				static function ( array $stored ) use ( $connection_id, $sent_at, &$earlier ) {
					$earlier                          = $stored['sent'][ $connection_id ] ?? null;
					$stored['sent'][ $connection_id ] = $sent_at;
					return $stored;
				}
			);

			$result = $this->disconnect( $current );
			if ( in_array( $result->status(), array( Disconnect_Result::STATUS_NOT_FOUND_LOCAL, Disconnect_Result::STATUS_REMOVED_LOCALLY ), true ) ) {
				// Nothing was sent to the platform: the stamp is taken back (left in place, it only asks for one more check).
				try {
					$this->change_record(
						static function ( array $stored ) use ( $connection_id, $earlier ) {
							// An earlier DELETE to this connection may have reached the platform: its stamp comes back.
							if ( null === $earlier ) {
								unset( $stored['sent'][ $connection_id ] );
							} else {
								$stored['sent'][ $connection_id ] = $earlier;
							}
							return $stored;
						}
					);
				} catch ( \RuntimeException $kept ) {
					unset( $kept );
				}
			}

			if ( ! self::is_done( $result ) ) {
				return false;
			}

			$this->superseded->forget( $this->slug, array( $current->id() ) );

			return true;
		} catch ( Throwable $error ) {
			// The registry or the marks could not be read or written: the login stays on the page.
			return false;
		} finally {
			$this->lock->release( $this->lock_name, $owner );
		}
	}

	/**
	 * Whether a login is still one to end.
	 *
	 * @param Connection $row    The login, as the registry holds it now.
	 * @param array      $record The record.
	 *
	 * @return bool
	 */
	private function is_to_end( Connection $row, array $record ): bool {
		return in_array( $row->id(), $this->superseded->ids( $this->slug, true ), true )
			&& $row->id() !== $record['row_id']
			&& $row->connection_id() !== $record['connection_id'];
	}

	/**
	 * Disconnect one login: the platform's answer.
	 *
	 * @param Connection $row The login.
	 *
	 * @return Disconnect_Result
	 */
	private function disconnect( Connection $row ): Disconnect_Result {
		try {
			$result = ( $this->disconnect )( $row );
		} catch ( Throwable $error ) {
			return Disconnect_Result::retry( $error->getMessage() );
		}

		return $result instanceof Disconnect_Result ? $result : Disconnect_Result::retry( 'The disconnect did not answer.' );
	}

	/**
	 * Whether a disconnect's answer ended the login: removed (200), no longer
	 * known to the platform (404), or no longer held locally. Every other
	 * answer leaves it for the owner's button.
	 *
	 * @param Disconnect_Result $result The answer.
	 *
	 * @return bool
	 */
	private static function is_done( Disconnect_Result $result ): bool {
		return $result->local_row_removed() || Disconnect_Result::STATUS_NOT_FOUND_LOCAL === $result->status();
	}

	/**
	 * The app's `/v3` rows the platform still holds, read by status: a read
	 * that fails throws, where a listing by app reads as none.
	 *
	 * @param Connection_Registry $registry The registry.
	 *
	 * @return Connection[]
	 * @throws \Uncanny_Automator\App\Infrastructure\Connections\Registry_Read_Failed_Exception When it can't be read.
	 */
	private function held( Connection_Registry $registry ): array {
		$held = array();
		foreach ( self::HELD as $status ) {
			foreach ( $registry->list_by_status( $status ) as $row ) {
				if ( $this->slug === $row->integration() && Connection::PLATFORM_VERSION_V3 === $row->platform_version() ) {
					$held[] = $row;
				}
			}
		}

		return $held;
	}

	/**
	 * @return Connection_Registry
	 * @throws \RuntimeException When there is no registry.
	 */
	private function registry(): Connection_Registry {
		$registry = automator_connection_registry();
		if ( null === $registry ) {
			throw new \RuntimeException( 'No connection registry.' );
		}

		return $registry;
	}

	/**
	 * The record: the login kept, by connection and row id; each DELETE sent
	 * lately, by connection, with its time; and the connection being checked.
	 *
	 * The read is strict: a database that does not answer is not an empty record.
	 *
	 * @return array{connection_id: string, row_id: int, sent: array<string, int>, checking: string}
	 * @throws \RuntimeException When the database does not answer.
	 */
	private function record(): array {
		return self::shaped( automator_options()->get_option_strictly( $this->record_option, array() ) );
	}

	/**
	 * A stored value in the record's shape.
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return array{connection_id: string, row_id: int, sent: array<string, int>, checking: string}
	 */
	private static function shaped( $stored ): array {
		$stored = is_array( $stored ) ? $stored : array();

		$sent = array();
		foreach ( is_array( $stored['sent'] ?? null ) ? $stored['sent'] : array() as $connection_id => $sent_at ) {
			if ( is_string( $connection_id ) && is_int( $sent_at ) ) {
				$sent[ $connection_id ] = $sent_at;
			}
		}

		return array(
			'connection_id' => is_string( $stored['connection_id'] ?? null ) ? $stored['connection_id'] : '',
			'row_id'        => is_int( $stored['row_id'] ?? null ) ? $stored['row_id'] : 0,
			'sent'          => $sent,
			'checking'      => is_string( $stored['checking'] ?? null ) ? $stored['checking'] : '',
		);
	}

	/**
	 * Change the record under its option's lock, from what the database holds now.
	 *
	 * The callback takes the record in its shape and returns the new one; nothing in it may call the platform or
	 * change another option through the lock. An unchanged record writes nothing, so a record never stored stays so.
	 *
	 * @param callable $change Takes the record, returns the record.
	 *
	 * @return array{connection_id: string, row_id: int, sent: array<string, int>, checking: string} The record now stored.
	 * @throws \RuntimeException When the database does not answer, the lock stays held, or the write was not kept.
	 */
	private function change_record( callable $change ): array {
		$stored = ( new Locked_Option_Change() )->change(
			$this->record_option,
			static function ( $current ) use ( $change ) {
				$before = self::shaped( $current );
				$after  = $change( $before );

				return $after === $before ? $current : $after;
			},
			array()
		);

		return self::shaped( $stored );
	}
}
