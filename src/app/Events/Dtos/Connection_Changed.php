<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Events\Dtos;

use InvalidArgumentException;

/**
 * The `connection_changed` payload: a write to `uap_connections` changed an
 * app's connections.
 *
 * Dispatched by `Infrastructure/Connections/Connection_Registry` once the
 * write is done, for every write that changes what an app's calls go through:
 * a sign-in or take-over stored, a connection rebound, handed an identity or
 * dropped for the one that replaced it, a default chosen, a status marked
 * (needs re-authorization, expired, not on the platform, revoked,
 * quarantined), a legacy row promoted to `/v3`, metadata replaced, a row
 * deleted. Not for a row's last-used time. What a site keeps read through the
 * app's connections (its pickers' remote options) follows from here.
 *
 * @since 8.3.0
 */
final class Connection_Changed implements Event_Dto {

	/**
	 * The integration slug, as `uap_connections` stores it.
	 *
	 * @var string
	 */
	private string $integration;

	/**
	 * The connection the write changed; '' when it changed the app's
	 * connections as a set (the sole connection made the default).
	 *
	 * @var string
	 */
	private string $connection_id;

	/**
	 * Build the payload.
	 *
	 * @param string $integration   The integration slug.
	 * @param string $connection_id The connection, '' for the app's connections as a set.
	 *
	 * @throws InvalidArgumentException When the integration is missing.
	 */
	public function __construct( string $integration, string $connection_id ) {
		if ( '' === $integration ) {
			throw new InvalidArgumentException( 'A connection change names its integration.' );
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
	 * The connection, '' for the app's connections as a set.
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
