<?php
/**
 * Google Forms Event Fanout
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use InvalidArgumentException;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Account;
use Uncanny_Automator\App_Integrations\App_Event_Fanout;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;
use function Uncanny_Automator\App\Infrastructure\automator_google_picked_files;

/**
 * Fires each Google Forms trigger's hook for the events the platform
 * delivers: a new response, an edited response, a changed form.
 *
 * The platform delivers a `vendor_event` in Google Sheets' and Meet's
 * envelope: `data` is `{ schema_version: 1, events: [ … ] }`, each event
 *
 *     [
 *         'event_type' => 'response.submitted',
 *         'form_id'    => '…',
 *         'response'   => [                     // get-response's shape
 *             'response_id'       => '…',
 *             'created_at'        => '2026-11-20T15:04:05.123456Z',
 *             'last_submitted_at' => '2026-11-20T15:04:05.123456Z',
 *             'respondent_email'  => 'a@example.com' | null,
 *             'total_score'       => 7.5 | null,
 *             'answers'           => [ '<question id>' => [ 'question_id', 'value', 'values', 'files', 'grade' ], … ],
 *         ],
 *     ]
 *
 * `response.updated` (a seen response submitted again) has the same shape;
 * `form.changed` carries `form` in get-form's shape instead of `response`
 * (Automator-Platform `app/Integrations/Google/Service/Forms/WebhookEvents.php`
 * and `Triggers/FormsSourcePass.php`). Each event type fires its own hook. A
 * delivery with another `schema_version`, or another event type, is skipped
 * and logged.
 *
 * The hook passes ( $event, $event_id, $connection_id ): an array and two
 * strings, which survive the trigger queue.
 *
 * On the Logs page a delivery counts each kind ("1 response", "2 responses
 * updated", "1 form updated") and names each form once: by its name on Google Forms' list of the connected
 * account's files, else the one a live trigger saved, else its id.
 *
 * @since 8.3.0
 */
final class Google_Forms_Event_Fanout extends App_Event_Fanout {

	/** The event types a Google Forms trigger reads. */
	const EVENTS = array( 'response.submitted', 'response.updated', 'form.changed' );

	/**
	 * @var callable( string ): void
	 */
	private $log;

	/**
	 * The names the site keeps for forms, by form id, read once.
	 *
	 * @var array<string, string>|null
	 */
	private $names = null;

	/**
	 * @param callable|null $log Receives one line for an event that cannot be dispatched.
	 */
	public function __construct( ?callable $log = null ) {
		$this->log = $log ?? static function ( $message ) {
			automator_log( $message, 'Google_Forms_Event_Fanout', true );
		};
	}

	/**
	 * Get integration slug.
	 *
	 * @return string
	 */
	protected function get_integration_slug(): string {
		return 'google_forms';
	}

	/**
	 * The integration code Google Forms' triggers carry.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function get_integration_code(): string {
		return 'GOOGLE_FORMS';
	}

	/**
	 * An event's kind: its event type, when a trigger reads it.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One Forms event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		$type = $event['event_type'] ?? null;

		return in_array( $type, self::EVENTS, true ) ? $type : '';
	}

	/**
	 * "1 response", "3 responses updated", "1 form updated".
	 *
	 * @since 8.3.0
	 *
	 * @param string $kind  An event type.
	 * @param int    $count How many.
	 *
	 * @return string
	 */
	protected function summary_count( string $kind, int $count ): string {
		if ( 'response.submitted' === $kind ) {
			/* translators: %d: How many Google Forms responses were submitted. */
			return sprintf( esc_html( _nx( '%d response', '%d responses', $count, 'Google Forms', 'uncanny-automator' ) ), $count );
		}

		if ( 'response.updated' === $kind ) {
			/* translators: %d: How many Google Forms responses were edited and submitted again. */
			return sprintf( esc_html( _nx( '%d response updated', '%d responses updated', $count, 'Google Forms', 'uncanny-automator' ) ), $count );
		}

		if ( 'form.changed' === $kind ) {
			/* translators: %d: How many Google Forms forms changed. */
			return sprintf( esc_html( _nx( '%d form updated', '%d forms updated', $count, 'Google Forms', 'uncanny-automator' ) ), $count );
		}

		return '';
	}

	/**
	 * The form the event is about.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One Forms event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		$form_id = is_string( $event['form_id'] ?? null ) ? trim( $event['form_id'] ) : '';

		if ( '' === $form_id ) {
			return '';
		}

		/* translators: %s: A Google Forms form's ID. */
		return $this->names()[ $form_id ] ?? sprintf( esc_html_x( 'Form %s', 'Google Forms', 'uncanny-automator' ), $form_id );
	}

	/**
	 * The names the site keeps for forms: the ones on Google Forms' list of
	 * the connected account's files, over the ones the live triggers saved.
	 *
	 * @return array<string, string> Name by form id.
	 */
	private function names() {
		if ( null === $this->names ) {
			$this->names = array_merge( ( new Google_Forms_Trigger_Targets() )->collect_names(), $this->picked_names() );
		}

		return $this->names;
	}

	/**
	 * The forms on Google Forms' list of the connected account's files, by id.
	 * The account is the default connection's, read from the site: the
	 * email, which only joins Google Sheets' list, is left out, so nothing
	 * calls the platform.
	 *
	 * @return array<string, string> Name by form id.
	 */
	private function picked_names() {
		$connection = automator_connection_registry()->lookup_default( $this->get_integration_slug() )->connection();

		if ( null === $connection || '' === (string) $connection->identity_id() ) {
			return array();
		}

		try {
			$files = automator_google_picked_files()->files( Google_Account::for_identity( (string) $connection->identity_id() ), $this->get_integration_slug() );
		} catch ( InvalidArgumentException $e ) {
			return array();
		}

		$names = array();
		foreach ( $files as $file ) {
			$names[ $file->id() ] = $file->name();
		}

		return $names;
	}

	/**
	 * @param array<string, mixed> $event    One Forms event.
	 * @param array<string, mixed> $envelope The delivered payload: event_id, connection_id and data.
	 *
	 * @return void
	 */
	protected function dispatch_event( array $event, array $envelope ): void {

		$event_id      = isset( $envelope['event_id'] ) && is_string( $envelope['event_id'] ) ? $envelope['event_id'] : '';
		$connection_id = isset( $envelope['connection_id'] ) && is_string( $envelope['connection_id'] ) ? $envelope['connection_id'] : '';
		$schema        = $envelope['data']['schema_version'] ?? null;

		if ( 1 !== $schema ) {
			( $this->log )( sprintf( 'Google Forms event %s skipped: schema_version %s is not one this build reads.', $event_id, wp_json_encode( $schema ) ) );
			return;
		}

		$event_type = $event['event_type'] ?? null;

		if ( 'response.submitted' === $event_type ) {
			do_action( 'automator_google_forms_response_submitted', $event, $event_id, $connection_id );
			return;
		}

		if ( 'response.updated' === $event_type ) {
			do_action( 'automator_google_forms_response_updated', $event, $event_id, $connection_id );
			return;
		}

		if ( 'form.changed' === $event_type ) {
			do_action( 'automator_google_forms_form_changed', $event, $event_id, $connection_id );
			return;
		}

		( $this->log )( sprintf( 'Google Forms event %s skipped: event_type %s is not a Google Forms trigger event.', $event_id, wp_json_encode( $event_type ) ) );
	}
}
