<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use RuntimeException;
use Uncanny_Automator\App\Events\Dtos\Connection_Rebound;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

use function Uncanny_Automator\App\Infrastructure\automator_google_picked_files;

/**
 * A Google file app's connection the platform moved to another identity takes
 * the account's picked and created files along.
 *
 * A license change keeps a connection's id and joins it to the new license's
 * own sign-in of the same Google account when there is one (platform decisions
 * 78 to 80, 2026-11-19). The files are kept per identity
 * ({@see Google_Picked_Files}), so connection sync's `connection_rebound` event
 * for Drive, Docs, Slides or Forms with a new identity moves them
 * ({@see Google_Picked_Files::move_identity()}). Every app of the account moves
 * with it (one account is never held across two licenses), and an app that
 * cannot join asks to be connected again, which signs in to the new identity.
 * A Google Sheets rebound moves the account its take-over opens every
 * spreadsheet for
 * (`automator_google_sheets_any_spreadsheet_identity`): one account is never
 * held across two licenses, so every app's data under the old identity moves.
 *
 * A move the list could not take now (its lock was held, or the write was not
 * kept) is owed, never dropped: the moves still owed are kept in their own
 * option and tried again on their own retry ladder ({@see Owed_Work}), by
 * WP-Cron or on an administrator's page once due. A move owed to an identity
 * that moved again goes to the newest one.
 *
 * Several requests can work the queue at once (a rebound while a retry runs),
 * so it is changed only under its own lock, read afresh each time: a rebound
 * adds its move to what is owed now, and a worker takes out only the moves it
 * made, as they still stand. The queue and its retry are settled only once
 * nothing is left in it; a move another request owes stays owed with its retry.
 *
 * @since 8.3.0
 */
final class Google_Account_Move {

	/**
	 * WP-Cron hook that makes the moves still owed.
	 */
	public const CRON_HOOK = 'automator_google_account_move';

	/**
	 * The option the moves still owed are kept in: old identity => new identity.
	 */
	private const OWED_MOVES = 'automator_google_account_moves';

	/**
	 * @var Google_Picked_Files
	 */
	private $files;

	/**
	 * @var Owed_Work
	 */
	private $owed;

	/**
	 * @var Locked_Option_Change
	 */
	private $changes;

	/**
	 * @param Google_Picked_Files|null  $files   The picked files.
	 * @param Owed_Work|null            $owed    Keeps a move the list could not take owed.
	 * @param Locked_Option_Change|null $changes Changes the queue under its lock.
	 */
	public function __construct( ?Google_Picked_Files $files = null, ?Owed_Work $owed = null, ?Locked_Option_Change $changes = null ) {

		$this->files   = $files ?? automator_google_picked_files();
		$this->owed    = $owed ?? new Owed_Work( 'google_account_move', self::CRON_HOOK );
		$this->changes = $changes ?? new Locked_Option_Change();
	}

	/**
	 * Follow every rebound, and retry what is owed. No write happens here.
	 *
	 * @return void
	 */
	public function register(): void {

		add_action( 'automator_event_connection_rebound', array( $this, 'follow' ) );
		add_action( self::CRON_HOOK, array( $this, 'run_owed' ) );
		add_action( 'admin_init', array( $this, 'run_owed_on_admin' ) );
	}

	/**
	 * A Google file app's or Google Sheets' row was rebound to another
	 * identity: its account's files move to it, with any move still owed.
	 *
	 * @param mixed $rebound The `connection_rebound` event.
	 *
	 * @return void
	 */
	public function follow( $rebound ): void {

		if ( ! $rebound instanceof Connection_Rebound || ! ( Google_Account_Apps::is_app( $rebound->integration() ) || 'google_sheets' === $rebound->integration() ) ) {
			return;
		}

		$from = $rebound->previous_identity_id();
		$to   = $rebound->identity_id();

		if ( '' === $from || '' === $to || $from === $to ) {
			return;
		}

		$owed = $this->queued(
			static function ( array $moves ) use ( $from, $to ): array {
				$queue = array();

				foreach ( $moves as $owed_from => $owed_to ) {
					$owed_to = $owed_to === $from ? $to : $owed_to;

					// Owed back to where its files still are: there is nothing to move.
					if ( (string) $owed_from !== $owed_to ) {
						$queue[ (string) $owed_from ] = $owed_to;
					}
				}

				$queue[ $from ] = $to;

				return $queue;
			}
		);

		if ( null === $owed ) {
			// The queue could not take the move now: it is made below all the same, and owed again if it fails.
			$owed = array( $from => $to );
		}

		$this->run( $owed );
	}

	/**
	 * Make the moves still owed.
	 *
	 * @return void
	 */
	public function run_owed(): void {

		if ( $this->owed->is_owed() ) {
			$this->run_queued();
		}
	}

	/**
	 * Make the moves still owed on a wp-admin page load once they are due, so
	 * they never wait on WP-Cron alone. admin-ajax.php is excluded: visitors'
	 * requests reach it.
	 *
	 * @return void
	 */
	public function run_owed_on_admin(): void {

		if ( ! wp_doing_ajax() && $this->owed->is_due() ) {
			$this->run_queued();
		}
	}

	/**
	 * Make the moves the queue holds. A queue the database did not answer for is not an empty one: its worker stays
	 * owed and goes on the retry ladder, so the one cron event it was woken by is never spent for nothing.
	 *
	 * @return void
	 */
	private function run_queued(): void {

		try {
			$moves = $this->owed_moves();
		} catch ( RuntimeException $unread ) {
			automator_log( 'The queue of picked Google file moves could not be read: ' . $unread->getMessage() . ' It is read on the next attempt.', 'Google_Account_Move', false );
			$this->owed->failed();
			return;
		}

		$this->run( $moves );
	}

	/**
	 * Make the moves in order, then take out of the queue only the moves made, as they still stand there. The queue
	 * and its retry settle once it is empty; a move the list could not take, and every move another request added
	 * meanwhile, stay owed on the retry ladder.
	 *
	 * @param array<string, string> $moves Old identity => new identity.
	 *
	 * @return void
	 */
	private function run( array $moves ): void {

		$made   = array();
		$failed = false;

		foreach ( $moves as $from => $to ) {
			try {
				$this->files->move_identity( (string) $from, $to );
				$this->move_sheets_take_over( (string) $from, $to );
				$made[ (string) $from ] = $to;
			} catch ( Google_Picked_Files_Busy_Exception $busy ) {
				automator_log( 'The picked Google files of identity ' . $from . ' could not move to ' . $to . ' yet: ' . $busy->getMessage() . ' The move is retried.', 'Google_Account_Move', false );
				$failed = true;
				break;
			}
		}

		$left = $this->queued(
			static function ( array $queue ) use ( $moves, $made ): array {
				// A move that failed here is owed even when the queue never held it (the queue could not take it).
				$queue = array_merge( array_diff_key( $moves, $made ), $queue );

				foreach ( $made as $from => $to ) {
					if ( ( $queue[ $from ] ?? null ) === $to ) {
						unset( $queue[ $from ] );
					}
				}

				return $queue;
			}
		);

		if ( array() === $left ) {
			$this->owed->settle();
			return;
		}

		// Something is still owed: by this worker (it failed, or the queue could not be read), or by another request.
		if ( $failed || null === $left || ! $this->owed->is_owed() ) {
			$this->owed->failed();
		}
	}

	/**
	 * The account Google Sheets' take-over opens every spreadsheet for
	 * ({@see \Uncanny_Automator\Integrations\Google_Sheet\Google_Sheet_Account_Sheets}) follows the identity the
	 * account moved to. Any other account it names stays.
	 *
	 * @since 8.3.0
	 *
	 * @param string $from The identity the account moved from.
	 * @param string $to   The identity it moved to.
	 *
	 * @return void
	 *
	 * @throws Google_Picked_Files_Busy_Exception When the account could not be read or the write was not kept.
	 */
	private function move_sheets_take_over( string $from, string $to ): void {

		global $wpdb;

		// A read the database did not answer returns the default, as an absent option does.
		$kept = automator_get_option( 'automator_google_sheets_any_spreadsheet_identity', '', true );

		if ( '' !== (string) $wpdb->last_error ) {
			throw new Google_Picked_Files_Busy_Exception( 'The account Google Sheets opens every spreadsheet for could not be read.' );
		}

		if ( $from !== $kept ) {
			return;
		}

		if ( ! automator_update_option( 'automator_google_sheets_any_spreadsheet_identity', $to, false ) ) {
			throw new Google_Picked_Files_Busy_Exception( 'The account Google Sheets opens every spreadsheet for was not kept.' );
		}
	}

	/**
	 * Change the queue under its lock, from a strict read ({@see Locked_Option_Change}): `$change` takes the moves owed
	 * now and returns the moves owed after. An empty queue is deleted. A queue that can't be read is left as it is.
	 *
	 * @param callable(array<string, string>): array<string, string> $change The change.
	 *
	 * @return array<string, string>|null The moves owed after the change; null when the queue could not be read or changed now.
	 */
	private function queued( callable $change ): ?array {

		try {
			$after = $this->changes->change(
				self::OWED_MOVES,
				function ( $stored ) use ( $change ): array {
					return $change( self::moves( $stored ) );
				},
				array()
			);
		} catch ( RuntimeException $unchanged ) {
			automator_log( 'The queue of picked Google file moves could not be changed now: ' . $unchanged->getMessage() . ' It is changed on the next attempt.', 'Google_Account_Move', false );
			return null;
		}

		return $after;
	}

	/**
	 * @return array<string, string> The moves still owed, old identity => new identity.
	 *
	 * @throws RuntimeException When the database did not answer the read.
	 */
	private function owed_moves(): array {

		return self::moves( automator_options()->get_option_strictly( self::OWED_MOVES, array() ) );
	}

	/**
	 * @param mixed $stored The stored queue.
	 *
	 * @return array<string, string> The moves in it, old identity => new identity.
	 */
	private static function moves( $stored ): array {

		$owed = array();

		foreach ( is_array( $stored ) ? $stored : array() as $from => $to ) {
			if ( is_string( $to ) && '' !== $to && '' !== (string) $from && (string) $from !== $to ) {
				$owed[ (string) $from ] = $to;
			}
		}

		return $owed;
	}
}
