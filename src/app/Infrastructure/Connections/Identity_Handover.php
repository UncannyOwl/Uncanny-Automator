<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use InvalidArgumentException;

/**
 * The row that gives an identity up to another row of its app, which the
 * platform moved onto it.
 *
 * Two local rows of one app, each with its own connection: the platform lists
 * one by its `connection_id` under an identity the other row holds, and does
 * not list the other row's connection as active. `UNIQUE(integration,
 * identity_id)` lets only one row hold the identity, so the holder retires as
 * the platform no longer holding it ({@see Connection::METADATA_NOT_ON_PLATFORM})
 * and gives the identity up, and the listed row takes it, in one transaction:
 * at no moment does neither row hold it. When the holder was its app's
 * default, the default moves to the listed row: the same account, so recipes
 * keep acting on it (the lead, G10 option A, 2026-11-20; the one exception to
 * nothing automatic switching a default).
 *
 * This names the holder as connection sync read it. The write fences on it
 * (the row, its app, its connection, the identity, `/v3`) and reads the rest
 * (its metadata and default flag) under a lock, so a holder another writer
 * changed meanwhile is never retired.
 *
 * @since 8.3.0
 */
final class Identity_Handover {

	/**
	 * @var int
	 */
	private $local_id;

	/**
	 * @var string
	 */
	private $integration;

	/**
	 * @var string
	 */
	private $connection_id;

	/**
	 * @var string
	 */
	private $identity_id;

	/**
	 * @param int    $local_id      The holder's row.
	 * @param string $integration   Its app.
	 * @param string $connection_id Its own connection.
	 * @param string $identity_id   The identity it gives up.
	 *
	 * @throws InvalidArgumentException When any of them is missing.
	 */
	public function __construct( int $local_id, string $integration, string $connection_id, string $identity_id ) {

		if ( 1 > $local_id || '' === $integration || '' === $connection_id || '' === $identity_id ) {
			throw new InvalidArgumentException( 'A handover names the row, its app, its connection and the identity it gives up.' );
		}

		$this->local_id      = $local_id;
		$this->integration   = $integration;
		$this->connection_id = $connection_id;
		$this->identity_id   = $identity_id;
	}

	/**
	 * The handover of a stored `/v3` row that holds an identity. A legacy
	 * (`/v2`) row dispatches through its own credentials and is never retired
	 * for a `/v3` connection.
	 *
	 * @param Connection $holder The row that holds the identity.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the row is legacy, unsaved or holds no identity.
	 */
	public static function of( Connection $holder ): self {

		if ( $holder->is_legacy() ) {
			throw new InvalidArgumentException( 'A legacy row never gives its identity up to a /v3 connection.' );
		}

		return new self( $holder->id(), $holder->integration(), $holder->connection_id(), (string) $holder->identity_id() );
	}

	/**
	 * @return int The holder's row.
	 */
	public function local_id(): int {
		return $this->local_id;
	}

	/**
	 * @return string The holder's app.
	 */
	public function integration(): string {
		return $this->integration;
	}

	/**
	 * @return string The holder's own connection.
	 */
	public function connection_id(): string {
		return $this->connection_id;
	}

	/**
	 * @return string The identity the holder gives up.
	 */
	public function identity_id(): string {
		return $this->identity_id;
	}

	/**
	 * @return string The status the holder retires to.
	 */
	public function retired_status(): string {
		return Connection::STATUS_EXPIRED;
	}

	/**
	 * The holder's metadata once retired: what it held, marked as the platform
	 * no longer holding it ({@see Connection_Registry::mark_not_on_platform()}).
	 *
	 * @param string|null $stored The metadata as stored; unreadable reads as none, as the registry reads it.
	 *
	 * @return string
	 */
	public function retired_metadata( ?string $stored ): string {

		$metadata = null === $stored ? null : json_decode( $stored, true );
		$metadata = is_array( $metadata ) ? $metadata : array();

		$metadata[ Connection::METADATA_NOT_ON_PLATFORM ] = true;

		return (string) wp_json_encode( $metadata );
	}
}
