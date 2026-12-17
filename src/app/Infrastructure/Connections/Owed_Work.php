<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * Work the site still owes itself — a connection sync, an adoption — kept
 * until it succeeds, and retried on its own.
 *
 * Durable (three options, so it survives the request and a cache flush) and
 * self-driving: while the work is owed it owns exactly one WP-Cron single
 * event on its hook, due now the first time and further out after each
 * failure (1, 5, 15 minutes, then hourly), or when the failed answer said to
 * try again, never sooner than a minute. Work that did its attempt but
 * watches for a change is owed again an hour on, as no failure
 * ({@see again_later()}). A signal that the work is owed
 * again never brings a backed-off retry forward, so a burst of signals costs
 * one attempt, not one per signal. The ladder starts again only once the work
 * settles.
 *
 * When the next attempt is due is also kept in an option ({@see is_due()}), so
 * work is never left to WP-Cron alone: a request that can afford the work (a
 * wp-admin page load) runs it when it is due, on a site whose WP-Cron is
 * disabled or never spawned too.
 *
 * The event is cleared before it is re-added rather than left alone:
 * `wp_schedule_single_event()` refuses a duplicate within 10 minutes of an
 * identical one, which is wider than the first rungs.
 *
 * @since 8.0.0
 */
final class Owed_Work {

	/**
	 * Seconds to wait after the 1st, 2nd, 3rd and every later failure.
	 */
	private const LADDER = array( 60, 300, 900, 3600 );

	/**
	 * @var string
	 */
	private $name;

	/**
	 * @var string
	 */
	private $cron_hook;

	/**
	 * @var string|null
	 */
	private $runner;

	/**
	 * @param string      $name      Names the work's options: `automator_platform_{$name}_*`.
	 * @param string      $cron_hook The WP-Cron hook that performs the work.
	 * @param string|null $runner    The class of the work's {@see Owed_Work_Runner}, which core registers on every
	 *                               request while the work is owed ({@see Owed_Work_Runners}), for work whose app may
	 *                               not be loaded when it is due. Null for work whose hook is always registered.
	 */
	public function __construct( string $name, string $cron_hook, ?string $runner = null ) {

		$this->name      = $name;
		$this->cron_hook = $cron_hook;
		$this->runner    = $runner;
	}

	/**
	 * Record that the work is owed and make sure an attempt is scheduled —
	 * now (or after the caller's initial delay), unless a retry is already waiting.
	 *
	 * @param int $initial_delay Seconds of first-attempt jitter; existing debt keeps its deadline.
	 * @return void
	 */
	public function owe( int $initial_delay = 0 ): void {

		if ( ! $this->is_owed() ) {
			automator_update_option( $this->option( 'owed_at' ), time() );
			automator_update_option( $this->option( 'attempts' ), 0 );
			automator_update_option( $this->option( 'next_at' ), time() + max( 0, $initial_delay ) );
		}

		// No event is scheduled for a runner that is not enrolled: the next time the work is owed enrolls it again.
		if ( ! $this->enroll() ) {
			return;
		}

		if ( false === wp_next_scheduled( $this->cron_hook ) ) {
			$this->schedule( max( time(), $this->next_at() ) );
		}
	}

	/**
	 * An attempt failed: the work stays owed and the next attempt waits the
	 * next rung of the ladder. When the answer said when to try again (its
	 * `Retry-After`), the next attempt waits that instead, sooner or later than
	 * the rung, but never sooner than the ladder's first rung. Either way the
	 * attempt counts.
	 *
	 * @param int $retry_after Seconds the answer said to wait; 0 when it named none.
	 * @return void
	 */
	public function failed( int $retry_after = 0 ): void {

		if ( ! $this->is_owed() ) {
			automator_update_option( $this->option( 'owed_at' ), time() );
		}

		$attempts = (int) automator_get_option( $this->option( 'attempts' ), 0 ) + 1;
		$wait     = 0 < $retry_after ? max( self::LADDER[0], $retry_after ) : self::LADDER[ min( $attempts, count( self::LADDER ) ) - 1 ];
		$next_at  = time() + $wait;

		automator_update_option( $this->option( 'attempts' ), $attempts );
		automator_update_option( $this->option( 'next_at' ), $next_at );

		if ( $this->enroll() ) {
			$this->schedule( $next_at );
		}
	}

	/**
	 * The attempt did its work, but the work is owed again: what it watches
	 * for has not happened yet. The next attempt waits the ladder's last rung
	 * (an hour) and counts no failure, so the work never reads as overdue
	 * while it watches, and a later failure starts on the first rung.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function again_later(): void {

		$next_at = time() + self::LADDER[ count( self::LADDER ) - 1 ];

		if ( ! $this->is_owed() ) {
			automator_update_option( $this->option( 'owed_at' ), time() );
		}

		automator_update_option( $this->option( 'attempts' ), 0 );
		automator_update_option( $this->option( 'next_at' ), $next_at );

		if ( $this->enroll() ) {
			$this->schedule( $next_at );
		}
	}

	/**
	 * A person is waiting on the work (turning triggers on): a first attempt
	 * that only its initial jitter or a watch's hour holds back is due now,
	 * and its one event moves to now, so WP-Cron runs it too, not only the
	 * next request that runs due work. A failed attempt's wait, the ladder's
	 * or the one the answer named, is never shortened, so a person retrying a
	 * refused save never hurries the platform past its own Retry-After. Work
	 * nobody owes stays unowed.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function hurry(): void {

		if ( ! $this->is_owed() || 0 < (int) automator_get_option( $this->option( 'attempts' ), 0 ) ) {
			return;
		}

		$now = time();

		automator_update_option( $this->option( 'next_at' ), $now );

		$this->schedule( $now );
	}

	/**
	 * The work is done: forget it and its event.
	 *
	 * @return void
	 */
	public function settle(): void {

		automator_delete_option( $this->option( 'owed_at' ) );
		automator_delete_option( $this->option( 'attempts' ) );
		automator_delete_option( $this->option( 'next_at' ) );
		( new Owed_Work_Runners() )->dismiss( $this->name );
		wp_clear_scheduled_hook( $this->cron_hook );
	}

	/**
	 * @return bool
	 */
	public function is_owed(): bool {

		return 0 < (int) automator_get_option( $this->option( 'owed_at' ), 0 );
	}

	/**
	 * Whether the work is owed and has failed through the ladder's quick rungs
	 * (1, 5 and 15 minutes): retrying on its own has not done it, and it now
	 * waits an hour between attempts.
	 *
	 * @since 8.0.0
	 *
	 * @return bool
	 */
	public function is_overdue(): bool {

		return $this->is_owed() && (int) automator_get_option( $this->option( 'attempts' ), 0 ) >= count( self::LADDER ) - 1;
	}

	/**
	 * Whether the work is owed and its next attempt is due: at once when it was
	 * first owed, after the rung of the ladder once an attempt failed. Read
	 * from the option, never from WP-Cron.
	 *
	 * @return bool
	 */
	public function is_due(): bool {

		return $this->is_owed() && time() >= $this->next_at();
	}

	/**
	 * @return int When the next attempt is due, as a unix timestamp; 0 when unknown.
	 */
	private function next_at(): int {

		return (int) automator_get_option( $this->option( 'next_at' ), 0 );
	}

	/**
	 * Keep the work's runner registered on every request while the work is owed.
	 *
	 * @return bool Whether the runner is enrolled (true when the work has none).
	 */
	private function enroll(): bool {

		return null === $this->runner || ( new Owed_Work_Runners() )->enroll( $this->name, $this->cron_hook, $this->runner );
	}

	/**
	 * @param int $when Unix timestamp.
	 *
	 * @return void
	 */
	private function schedule( int $when ): void {

		wp_clear_scheduled_hook( $this->cron_hook );
		wp_schedule_single_event( $when, $this->cron_hook );
	}

	/**
	 * @param string $suffix The option's role.
	 *
	 * @return string
	 */
	private function option( string $suffix ): string {

		return 'automator_platform_' . $this->name . '_' . $suffix;
	}
}
