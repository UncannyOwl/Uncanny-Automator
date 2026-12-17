<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Events\Dtos;

use InvalidArgumentException;

/**
 * The `connection_revoked` payload: a local `/v3` row went `revoked`, because
 * the vendor refused the account it is on.
 *
 * Dispatched once the row is written, by
 * `Infrastructure/Connections/Connection_Error_Handler` (an IDENTITY_REVOKED
 * answer, or a 409 CONNECTION_INACTIVE whose reason is `revoked_at_vendor`)
 * and by `Infrastructure/Connections/Connection_List_Applier` (a refused call
 * the platform's list confirms is down as `revoked_at_vendor`). Not for a row
 * that was revoked already. Connection sync listens: a new sign-in to the
 * account at any site of the license restores the connection, and only the
 * list tells this site.
 *
 * @since 8.3.0
 */
final class Connection_Revoked implements Event_Dto {

	/**
	 * The integration slug.
	 *
	 * @var string
	 */
	private string $integration;

	/**
	 * The row's connection.
	 *
	 * @var string
	 */
	private string $connection_id;

	/**
	 * Build the payload.
	 *
	 * @param string $integration   The integration slug.
	 * @param string $connection_id The row's connection.
	 *
	 * @throws InvalidArgumentException When the integration or the connection is missing.
	 */
	public function __construct( string $integration, string $connection_id ) {
		if ( '' === $integration || '' === $connection_id ) {
			throw new InvalidArgumentException( 'A revocation names the integration and the connection.' );
		}

		$this->integration   = $integration;
		$this->connection_id = $connection_id;
	}

	/**
	 * The integration slug.
	 *
	 * @return string
	 */
	public function integration(): string {
		return $this->integration;
	}

	/**
	 * The row's connection.
	 *
	 * @return string
	 */
	public function connection_id(): string {
		return $this->connection_id;
	}

	/**
	 * The payload as an array.
	 *
	 * @return array{integration: string, connection_id: string}
	 */
	public function to_array(): array {
		return array(
			'integration'   => $this->integration,
			'connection_id' => $this->connection_id,
		);
	}
}
