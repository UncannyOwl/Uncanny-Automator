<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Events\Dtos;

use InvalidArgumentException;

/**
 * The `adoption_open` payload: a capability refresh read the platform's
 * listing (`GET /app/v1/integrations`) with the integration's take-over open
 * (`adoption: "open"`) for this site's license.
 *
 * Dispatched by `Infrastructure/Automator_Platform/Capability_Discovery` on
 * every refresh that reads it open, not only when it changes: a take-over that
 * waits for the listing is never left waiting on a listing that already read
 * open when it began to wait. The listing is cached before the event fires,
 * so a listener reads the state it was told of.
 *
 * @since 8.3.0
 */
final class Adoption_Open implements Event_Dto {

	/**
	 * The integration slug, as the listing keys it.
	 *
	 * @var string
	 */
	private string $integration;

	/**
	 * Build the payload.
	 *
	 * @param string $integration The integration slug.
	 *
	 * @throws InvalidArgumentException When the integration is missing.
	 */
	public function __construct( string $integration ) {
		if ( '' === $integration ) {
			throw new InvalidArgumentException( 'An open take-over names its integration.' );
		}

		$this->integration = $integration;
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
	 * The payload as an array.
	 *
	 * @return array{integration: string}
	 */
	public function to_array(): array {
		return array( 'integration' => $this->integration );
	}
}
