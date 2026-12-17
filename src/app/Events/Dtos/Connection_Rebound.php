<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Events\Dtos;

use InvalidArgumentException;

/**
 * The `connection_rebound` payload: connection sync rebound a local `/v3` row
 * to the binding the platform lists for it.
 *
 * Dispatched by `Infrastructure/Connections/Connection_List_Applier` once the
 * row is written, when the binding the platform holds moved: the row took a
 * new `connection_id` (it was matched by its account), the platform moved the
 * same connection to another identity (a license change joined it to the new
 * license's own sign-in of the account), or the row came back on with both
 * unchanged. Whatever an integration keeps under the old connection id or the
 * old identity follows from here.
 *
 * @since 8.3.0
 */
final class Connection_Rebound implements Event_Dto {

	/**
	 * The integration slug.
	 *
	 * @var string
	 */
	private string $integration;

	/**
	 * The row's connection before the rebind.
	 *
	 * @var string
	 */
	private string $previous_connection_id;

	/**
	 * The row's connection now; the same when only the identity moved or the row came back on.
	 *
	 * @var string
	 */
	private string $connection_id;

	/**
	 * The row's identity before the rebind, '' when it had none.
	 *
	 * @var string
	 */
	private string $previous_identity_id;

	/**
	 * The row's identity now, '' when it has none.
	 *
	 * @var string
	 */
	private string $identity_id;

	/**
	 * Build the payload.
	 *
	 * @param string $integration            The integration slug.
	 * @param string $previous_connection_id The row's connection before.
	 * @param string $connection_id          The row's connection now.
	 * @param string $previous_identity_id   The row's identity before, '' when none.
	 * @param string $identity_id            The row's identity now, '' when none.
	 *
	 * @throws InvalidArgumentException When the integration or either connection id is missing.
	 */
	public function __construct( string $integration, string $previous_connection_id, string $connection_id, string $previous_identity_id, string $identity_id ) {
		if ( '' === $integration || '' === $previous_connection_id || '' === $connection_id ) {
			throw new InvalidArgumentException( 'A rebound names the integration and the connection before and after.' );
		}

		$this->integration            = $integration;
		$this->previous_connection_id = $previous_connection_id;
		$this->connection_id          = $connection_id;
		$this->previous_identity_id   = $previous_identity_id;
		$this->identity_id            = $identity_id;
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
	 * The row's connection before the rebind.
	 *
	 * @return string
	 */
	public function previous_connection_id(): string {
		return $this->previous_connection_id;
	}

	/**
	 * The row's connection now.
	 *
	 * @return string
	 */
	public function connection_id(): string {
		return $this->connection_id;
	}

	/**
	 * The row's identity before the rebind, '' when it had none.
	 *
	 * @return string
	 */
	public function previous_identity_id(): string {
		return $this->previous_identity_id;
	}

	/**
	 * The row's identity now, '' when it has none.
	 *
	 * @return string
	 */
	public function identity_id(): string {
		return $this->identity_id;
	}

	/**
	 * The payload as an array.
	 *
	 * @return array{integration: string, previous_connection_id: string, connection_id: string, previous_identity_id: string, identity_id: string}
	 */
	public function to_array(): array {
		return array(
			'integration'            => $this->integration,
			'previous_connection_id' => $this->previous_connection_id,
			'connection_id'          => $this->connection_id,
			'previous_identity_id'   => $this->previous_identity_id,
			'identity_id'            => $this->identity_id,
		);
	}
}
