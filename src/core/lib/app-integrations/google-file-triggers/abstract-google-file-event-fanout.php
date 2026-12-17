<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Infrastructure\Connections\Google_Account;
use Uncanny_Automator\App\Infrastructure\Connections\Google_Picked_Files_Busy_Exception;

/**
 * Class Google_File_Event_Fanout
 *
 * Turns each file event the platform delivers to a Google file app (Drive, Docs, Slides) into the hook of the trigger
 * it runs; each app's subclass fires its own hooks.
 *
 * The platform sends one event a callback: the delivery's `data` is the event itself, not a list of events, so this
 * listens on the app's `automator_{slug}_event_received` with receive() rather than App_Event_Fanout::fanout(), and
 * hands any other shape (a list of events, or envelope drift, which it logs) to fanout(). An event is:
 *
 *     [
 *         'event_type'         => 'file.updated',   // one of the manifest's ten
 *         'folder_id'          => null,             // the watched folder it was found in; null for a picked file
 *         'entry'              => [ 'id', 'name', 'mime_type', 'parent_id', 'drive_id', 'trashed',
 *                                   'explicitly_trashed', 'owned_by_account', 'created_at', 'modified_at' ],
 *         'previous_name'      => null,             // on file.renamed only
 *         'previous_folder_id' => null,             // on file.moved only
 *         'available'          => true,             // false on file.deleted, file.purged and file.access_lost
 *         'observed_at'        => '2026-11-20T15:04:05.123Z',
 *     ]
 *
 * Every hook passes ( $event, $event_id, $connection_id ): an array and two strings, which survive the trigger queue.
 * An event no trigger takes (`file.purged`, which "is deleted" does not take: decision 88), or one that names no file,
 * fires nothing and writes a forced log line.
 *
 * The site's picked lists follow what Google Drive tells, before any hook fires: a renamed file takes its new name; a
 * file moved to the trash leaves every field but stays watched, since it can be restored; a restored file comes back;
 * a file deleted for good (`file.deleted`, or `file.purged` from the trash) leaves the lists. A file "no longer
 * available" (`file.access_lost`, a file another account owns) stays: Google does not say whether it was deleted or
 * only unshared, and its owner can share it again, which no event tells.
 *
 * On the Logs page a delivery counts its events by what each is about, in the app's words ("1 document updated"), and
 * names each file by the name its event carries.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class Google_File_Event_Fanout extends App_Event_Fanout {

	/**
	 * @var callable( string ): void
	 */
	private $log;

	/**
	 * @param callable|null $log Receives one line for an event that cannot be dispatched.
	 */
	public function __construct( ?callable $log = null ) {
		$this->log = $log ?? function ( $message ) {
			automator_log( $message, static::class, true );
		};
	}

	/**
	 * Fire the app's hook for what an event is about.
	 *
	 * @param string $kind          A key of Google_File_Trigger_Targets::KIND_EVENTS.
	 * @param array  $event         The event.
	 * @param string $event_id      The platform's event id.
	 * @param string $connection_id The connection it was delivered for.
	 *
	 * @return void
	 */
	abstract protected function fire( $kind, array $event, $event_id, $connection_id );

	/**
	 * Listen for the app's deliveries, and add the app to the site's app event sources.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( $this->event_action_name(), array( $this, 'receive' ), 10, 2 );

		automator_app_event_sources()->register( $this );
	}

	/**
	 * One delivery: its `data` is one event when it names a file; any other shape goes to fanout().
	 *
	 * @param mixed  $delivery   The delivered payload: event_type, integration, connection_id, event_id and data.
	 * @param string $event_name Unused.
	 *
	 * @return void
	 */
	public function receive( $delivery, $event_name = '' ) {
		$event = self::delivered_event( $delivery );

		if ( null !== $event ) {
			$this->dispatch_event( $event, $delivery );
			return;
		}

		$this->fanout( $delivery, $event_name );
	}

	/**
	 * The delivery's events, as receive() reads them: the one file event the delivery carries, or its list.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $data A stored payload's `data`: the delivery.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function summary_events( array $data ): array {
		$event = self::delivered_event( $data );

		return null !== $event ? array( $event ) : parent::summary_events( $data );
	}

	/**
	 * The one file event a delivery carries in its `data`, or null when it carries none (a list goes to fanout()).
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $delivery The delivery.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function delivered_event( $delivery ) {
		$event = is_array( $delivery ) && isset( $delivery['data'] ) && is_array( $delivery['data'] ) ? $delivery['data'] : null;

		return null !== $event && array_key_exists( 'entry', $event ) ? $event : null;
	}

	/**
	 * What an event is about: a key of Google_File_Trigger_Targets::KIND_EVENTS, '' for an event no trigger takes.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One file event.
	 *
	 * @return string
	 */
	protected function summary_kind( array $event ): string {
		return Google_File_Trigger_Targets::kind_of_event( $event['event_type'] ?? null );
	}

	/**
	 * The file's name, as the event carries it.
	 *
	 * @since 8.3.0
	 *
	 * @param array<string, mixed> $event One file event.
	 *
	 * @return string
	 */
	protected function summary_item( array $event ): string {
		$entry = isset( $event['entry'] ) && is_array( $event['entry'] ) ? $event['entry'] : array();

		return is_string( $entry['name'] ?? null ) ? trim( $entry['name'] ) : '';
	}

	/**
	 * @param array<string, mixed> $event    One file event.
	 * @param array<string, mixed> $envelope The delivered payload.
	 *
	 * @return void
	 */
	protected function dispatch_event( array $event, array $envelope ): void {
		$event_id      = isset( $envelope['event_id'] ) && is_string( $envelope['event_id'] ) ? $envelope['event_id'] : '';
		$connection_id = isset( $envelope['connection_id'] ) && is_string( $envelope['connection_id'] ) ? $envelope['connection_id'] : '';
		$event_type    = $event['event_type'] ?? null;
		$kind          = Google_File_Trigger_Targets::kind_of_event( $event_type );
		$names_a_file  = isset( $event['entry'] ) && is_array( $event['entry'] ) && is_string( $event['entry']['id'] ?? null ) && '' !== $event['entry']['id'];

		if ( $names_a_file ) {
			$this->remember( (string) $event_type, $event['entry'], $connection_id );
		}

		if ( '' === $kind ) {
			( $this->log )( sprintf( '%s event %s skipped: event_type %s is not a trigger\'s event.', $this->get_integration_slug(), $event_id, wp_json_encode( $event_type ) ) );
			return;
		}

		if ( ! $names_a_file ) {
			( $this->log )( sprintf( '%s event %s skipped: it names no file.', $this->get_integration_slug(), $event_id ) );
			return;
		}

		$this->fire( $kind, $event, $event_id, $connection_id );
	}

	/**
	 * Make the site's picked lists follow an event Google Drive told, so the settings pages and every Google app's
	 * fields show the file as it is now (seen on a site, 2026-11-21: the watched line kept a renamed file's old name;
	 * QA, 2026-12-07: a file deleted in Google Drive stayed in the trigger's file list). Its account is the delivery's
	 * connection's; a list that can't take the change now keeps the file as it was and the miss is logged, and the
	 * event still runs its recipes. Any other event leaves the lists alone.
	 *
	 * @since 8.3.0
	 *
	 * @param string $event_type    The event's type.
	 * @param array  $entry         The event's file: `id`, and `name` on a rename.
	 * @param string $connection_id The connection the delivery came on.
	 *
	 * @return void
	 */
	private function remember( $event_type, array $entry, $connection_id ) {
		$name     = is_string( $entry['name'] ?? null ) ? trim( $entry['name'] ) : '';
		$registry = '' !== $connection_id ? \Uncanny_Automator\App\Infrastructure\automator_connection_registry() : null;
		$row      = null !== $registry ? $registry->get_by_connection_id( $connection_id ) : null;

		if ( null === $row || '' === (string) $row->identity_id() ) {
			return;
		}

		$store   = \Uncanny_Automator\App\Infrastructure\automator_google_picked_files();
		$account = Google_Account::for_identity( (string) $row->identity_id() );
		$file_id = (string) $entry['id'];

		try {
			switch ( $event_type ) {
				case 'file.renamed':
					if ( '' !== $name ) {
						$store->rename( $account, $file_id, $name );
					}
					break;
				case 'file.trashed':
					$store->move_to_trash( $account, $file_id );
					break;
				case 'file.restored':
					$store->take_out_of_trash( $account, $file_id );
					break;
				case 'file.deleted':
				case 'file.purged':
					$store->remove_everywhere( $account, $file_id );
					break;
			}
		} catch ( Google_Picked_Files_Busy_Exception $e ) {
			( $this->log )( sprintf( '%s %s of %s not remembered: %s', $this->get_integration_slug(), $event_type, $file_id, $e->getMessage() ) );
		} catch ( \InvalidArgumentException $e ) {
			( $this->log )( sprintf( '%s %s of %s not remembered: %s', $this->get_integration_slug(), $event_type, $file_id, $e->getMessage() ) );
		}
	}
}
