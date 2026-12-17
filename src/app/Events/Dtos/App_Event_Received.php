<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Events\Dtos;

use InvalidArgumentException;

/**
 * The `app_event_received` payload: the platform delivered an app's event to
 * this site.
 *
 * Dispatched by `Infrastructure/Async_Jobs/Inbox_Drainer` for each vendor
 * event it drains, before the app's own `automator_{integration}_event_received`
 * hook and the triggers it queues: something changed at the app (a tag
 * applied, a list created, a field added), so what the site keeps read from
 * the app is read again before anything acts on the event.
 *
 * @since 8.3.0
 */
final class App_Event_Received implements Event_Dto {

	/**
	 * The platform's slug for the app, as the inbox row stores it.
	 *
	 * @var string
	 */
	private string $integration;

	/**
	 * The event's name; '' when the delivery gave none.
	 *
	 * @var string
	 */
	private string $event_name;

	/**
	 * Build the payload.
	 *
	 * @param string $integration The platform's slug for the app.
	 * @param string $event_name  The event's name, '' when none.
	 *
	 * @throws InvalidArgumentException When the integration is missing.
	 */
	public function __construct( string $integration, string $event_name ) {
		if ( '' === $integration ) {
			throw new InvalidArgumentException( 'A received app event names its integration.' );
		}

		$this->integration = $integration;
		$this->event_name  = $event_name;
	}

	/**
	 * The platform's slug for the app.
	 *
	 * @return string
	 */
	public function integration(): string {
		return $this->integration;
	}

	/**
	 * The event's name, '' when none.
	 *
	 * @return string
	 */
	public function event_name(): string {
		return $this->event_name;
	}

	/**
	 * The payload as an array.
	 *
	 * @return array{integration: string, event_name: string}
	 */
	public function to_array(): array {
		return array(
			'integration' => $this->integration,
			'event_name'  => $this->event_name,
		);
	}
}
