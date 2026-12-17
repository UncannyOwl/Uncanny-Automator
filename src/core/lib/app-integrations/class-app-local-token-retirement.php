<?php
namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Infrastructure\Connections\Owed_Work;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Atomic_Option_Lock;

/**
 * Deletes a taken-over site's local `/v2` token once its app is proven on
 * `/v3`: the token is sensitive, and once the actions are shown to run the way
 * they ran before, it goes (the lead, 2026-11-20).
 *
 * The site's move is the first time {@see App_Platform_Route::uses_v3()} is
 * true while the token is held. From then on the token is deleted as soon as
 * all of these hold:
 *
 * 1. No `/v3` call of the app failed since the clock started (a refusal the
 *    customer caused, such as a missing spreadsheet, counts too).
 * 2. Every resource a live recipe uses passed the read check: the gate reads
 *    it three times on each path, `/v2` then `/v3` in turn, and every answer
 *    is the same; and the `/v3` median of the three is not much slower than
 *    `/v2`'s (more than three times, and over two seconds). Nothing is written.
 * 3. The app keeps the connection the check read once the token is gone: its
 *    default connection is the take-over's (another login as the default
 *    would move every action to it).
 * 4. Every action code a live recipe uses completed on `/v3` since the clock
 *    started, or three days passed since it started. With no live action, only
 *    the three days do.
 *
 * The clock starts at the move. A failure, a check that does not pass, the
 * off-switch or the site leaving `/v3` stops it; the next clean check starts
 * it again. Only the token goes: the app keeps its lists, its picks, its
 * take-over journal and its connection. After that the way back to `/v2` is a
 * new sign-in, whose token needs a proof of its own.
 *
 * The check runs as owed work on its own cron hook (`Owed_Work`), soon after
 * the move and again when it is due, and on an administrator's page when it
 * is due; never on a front-end request. One request at a time runs it (an
 * atomic lock), and it claims the ladder's next rung before it reads
 * anything, so a request that dies in it (a time limit, on a site with many
 * live resources) leaves it for a later attempt, never for every page load.
 * While the off-switch sends the site back to `/v2` it never reads and never
 * deletes.
 *
 * State, in options named `automator_{slug}_local_token_*`: `moved_at`,
 * `clock_at`, `failure`, `checks` (each resource's result and its six read
 * durations), `actions` (each code's last `/v3` completion and its duration)
 * and `deleted_at`.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
final class App_Local_Token_Retirement {

	/** Seconds after the clock starts when the time alone allows the deletion. */
	public const PROOF_SECONDS = 3 * DAY_IN_SECONDS;

	/** Reads of each resource on each path; the median is the path's time. */
	public const READS = 3;

	/** `/v3` is much slower when its median is more than this many times `/v2`'s… */
	public const SLOWER_FACTOR = 3;

	/** …and over this many milliseconds. */
	public const SLOWER_THAN_MS = 2000;

	/** Seconds from the move to the first check. */
	private const FIRST_CHECK_DELAY = 60;

	/** Seconds from a check that did not pass to the next one. */
	private const RECHECK_DELAY = DAY_IN_SECONDS;

	/** Durations kept for each action code. */
	private const RECENT_DURATIONS = 10;

	/** How long a run's lock holds before another request may take it over: longer than any request lives. */
	private const LOCK_SECONDS = 15 * MINUTE_IN_SECONDS;

	/**
	 * @var App_Local_Token
	 */
	private $app;

	/**
	 * @var string
	 */
	private $slug;

	/**
	 * @var Owed_Work
	 */
	private $owed;

	/**
	 * Returns the time in milliseconds, for the read durations.
	 *
	 * @var callable(): float
	 */
	private $milliseconds;

	/**
	 * @param App_Local_Token $app          The app whose token this is.
	 * @param callable|null   $milliseconds Returns the time in milliseconds; the clock when not given.
	 */
	public function __construct( App_Local_Token $app, ?callable $milliseconds = null ) {

		$this->app          = $app;
		$this->slug         = $app->route()->platform_slug();
		$this->owed         = new Owed_Work( $this->slug . '_local_token', $this->cron_hook() );
		$this->milliseconds = $milliseconds ?? static function (): float {
			return microtime( true ) * 1000;
		};
	}

	/**
	 * Register the check's cron hook, the administrator fallback and the
	 * route's word that the site is on `/v3` with its token. No HTTP here.
	 *
	 * @return void
	 */
	public function register(): void {

		add_action( $this->cron_hook(), array( $this, 'run' ) );
		add_action( 'admin_init', array( $this, 'on_admin' ) );
		add_action( 'automator_app_route_on_v3_with_local_token', array( $this, 'on_route' ) );
		add_action( 'automator_' . $this->slug . '_adopted', array( $this, 'start' ) );
	}

	/**
	 * The route sent a call to `/v3` while the site holds its token.
	 *
	 * @param mixed $platform_slug The app's slug on the platform.
	 *
	 * @return void
	 */
	public function on_route( $platform_slug ): void {

		if ( $this->slug === $platform_slug ) {
			$this->note_move();
		}
	}

	/**
	 * The first time: the move, which starts the clock and owes the first
	 * check. Later: owe the check again when nothing is owed (the switch came
	 * back on, the connection came back). Nothing is read here.
	 *
	 * @return void
	 */
	public function note_move(): void {

		if ( ! $this->app->route()->holds_local_token() ) {
			return;
		}

		// A token held after a deletion is a new sign-in's: its proof starts again.
		if ( 0 < $this->deleted_at() ) {
			$this->forget();
		}

		if ( 0 === $this->moved_at() ) {
			$this->write( 'moved_at', time(), true );
			$this->write( 'clock_at', $this->now() );
			$this->schedule( self::FIRST_CHECK_DELAY );
			return;
		}

		if ( ! $this->owed->is_owed() ) {
			$this->schedule( self::FIRST_CHECK_DELAY );
		}
	}

	/**
	 * A `/v3` call of the app failed: the token stays, and the clock stops
	 * until the next clean check. Only the time it failed is kept.
	 *
	 * @return void
	 */
	public function record_failure(): void {

		if ( ! $this->is_pending() ) {
			return;
		}

		$this->write(
			'failure',
			array( 'at' => $this->now() )
		);
		$this->write( 'clock_at', 0 );
	}

	/**
	 * An action completed on `/v3`, in `$ms` from the moment its call went out
	 * to its answer. The last of the live action codes to complete brings the
	 * check forward.
	 *
	 * @param string $code       The action code.
	 * @param int    $ms         Its duration in milliseconds.
	 * @param bool   $background Whether it completed as a background job.
	 *
	 * @return void
	 */
	public function record_action( string $code, int $ms, bool $background = false ): void {

		if ( ! $this->is_pending() ) {
			return;
		}

		// Two actions completing together each add their own entry to what the database holds now; a read that did
		// not answer writes nothing.
		$previous = array();
		$at       = $this->now();
		try {
			( new Locked_Option_Change() )->change(
				$this->option( 'actions' ),
				static function ( $stored ) use ( $code, $ms, $background, $at, &$previous ): array {
					$actions  = (array) $stored;
					$previous = is_array( $actions[ $code ] ?? null ) ? $actions[ $code ] : array();

					$actions[ $code ] = array(
						// A completion that took the lock late never moves the proof back in time.
						'at'         => max( $at, (float) ( $previous['at'] ?? 0 ) ),
						'ms'         => $ms,
						'background' => $background,
						'count'      => (int) ( $previous['count'] ?? 0 ) + 1,
						'recent_ms'  => array_slice( array_merge( (array) ( $previous['recent_ms'] ?? array() ), array( $ms ) ), - self::RECENT_DURATIONS ),
					);

					return $actions;
				},
				array()
			);
		} catch ( \RuntimeException $unrecorded ) {
			// The action is not recorded and the run goes on: the check waits for the next completion.
			unset( $unrecorded );
			return;
		}

		$clock = $this->clock_at();
		if ( 0.0 < $clock && (float) ( $previous['at'] ?? 0 ) < $clock && array() === $this->failure() && $this->every_code_ran( $clock ) ) {
			$this->schedule( 0 );
		}
	}

	/**
	 * The cron hook: the check, when it is due.
	 *
	 * @return void
	 */
	public function run(): void {

		if ( ! $this->owed->is_due() ) {
			return;
		}

		$lock  = new Atomic_Option_Lock();
		$name  = $this->option( 'lock' );
		$owner = $lock->acquire( $name, self::LOCK_SECONDS, 0 );
		if ( false === $owner ) {
			// Another request is running it, or died in it and left the lock. WP-Cron already used up this run's
			// event, so a later one is owed for once the lock can be taken over; a request that is running it sets
			// its own schedule when it ends.
			$this->owed->failed( self::LOCK_SECONDS );
			return;
		}

		try {
			// Read again under the lock: the request that held it may have run it.
			if ( ! $this->owed->is_due() ) {
				return;
			}
			// The next rung first: every outcome of the check sets its own schedule, and a request that dies in it
			// leaves this one.
			$this->owed->failed();
			$this->evaluate();
		} finally {
			$lock->release( $name, $owner );
		}
	}

	/**
	 * A site whose WP-Cron does not run gets the due check on an administrator's page.
	 *
	 * @return void
	 */
	public function on_admin(): void {

		if ( wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$this->start();
		$this->run();
	}

	/**
	 * Start the clock on a site the route never noticed moving: the take-over
	 * just happened, or an administrator's page finds a taken-over site whose
	 * actions haven't run and whose settings page nobody opened (seen on the
	 * lead's site, 2026-11-20; a site with only triggers would have kept its
	 * token for ever). Asking the route notes the move when it is on `/v3`
	 * with the token ({@see note_move()}); once noted, nothing is asked.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function start(): void {

		if ( 0 === $this->moved_at() ) {
			$this->app->route()->uses_v3();
		}
	}

	/**
	 * Run the gate now: the read check, then the deletion when every
	 * condition holds.
	 *
	 * @return string `deleted`, `waiting`, `differs`, `failed`, `kept`, `switched_off`, `not_on_v3` or `no_token`.
	 */
	public function evaluate(): string {

		$route = $this->app->route();

		if ( ! $route->holds_local_token() ) {
			// Gone another way (a disconnect): nothing to prove. A deletion stays on record.
			if ( 0 === $this->deleted_at() ) {
				$this->forget();
			}
			$this->owed->settle();
			return 'no_token';
		}

		$off = $this->pause_when_off( $route );
		if ( '' !== $off ) {
			return $off;
		}

		// The route's hook notes the move; this covers a gate that is not registered.
		if ( 0 === $this->moved_at() ) {
			$this->note_move();
		}

		$started = $this->now();
		$before  = $this->failure( true );

		if ( ! $this->check() ) {
			$this->write( 'clock_at', 0 );
			$this->schedule( self::RECHECK_DELAY );
			return 'differs';
		}

		$after = $this->failure( true );
		if ( array() !== $after && $after !== $before ) {
			// A call failed while the check ran.
			$this->schedule( self::RECHECK_DELAY );
			return 'failed';
		}

		if ( 0.0 === $this->clock_at() || array() !== $after ) {
			// A clean check after a failure or a pause starts the three days again.
			$this->write( 'clock_at', $started );
			automator_delete_option( $this->option( 'failure' ) );
		}

		if ( ! $this->is_proven() ) {
			$this->schedule( max( self::FIRST_CHECK_DELAY, (int) ceil( $this->clock_at() + self::PROOF_SECONDS - $this->now() ) ) );
			return 'waiting';
		}

		return $this->delete( $route );
	}

	/**
	 * The clock the gate times with, in milliseconds: the app times its `/v3`
	 * actions by it too.
	 *
	 * @return float
	 */
	public function now_ms(): float {

		return (float) ( $this->milliseconds )();
	}

	/**
	 * Stop the clock and owe nothing while the off-switch sends the site back
	 * to `/v2`, or the site has no usable connection: the token is then the
	 * only way to the app, or, when the vendor refused the account, no way at
	 * all, and there is nothing to prove.
	 *
	 * @param App_Platform_Route $route The app's route.
	 *
	 * @return string `switched_off`, `not_on_v3`, or '' while the site is on `/v3`.
	 */
	private function pause_when_off( App_Platform_Route $route ): string {

		if ( ! $route->is_switched_on() ) {
			$off = 'switched_off';
		} elseif ( ! $route->uses_v3() || null === $route->connection() ) {
			// A revoked account's calls go to `/v3` without a connection, to be refused there.
			$off = 'not_on_v3';
		} else {
			return '';
		}

		if ( 0 < $this->moved_at() ) {
			$this->write( 'clock_at', 0 );
		}
		$this->owed->settle();

		return $off;
	}

	/**
	 * The last look, then the irreversible step: the token goes only while it
	 * is held, the site is still on `/v3` and no call has failed.
	 *
	 * @param App_Platform_Route $route The app's route.
	 *
	 * @return string
	 */
	private function delete( App_Platform_Route $route ): string {

		$off = $this->pause_when_off( $route );
		if ( '' !== $off ) {
			return $off;
		}

		if ( array() !== $this->failure( true ) || 0.0 === (float) $this->read( 'clock_at', 0, true ) ) {
			$this->schedule( self::RECHECK_DELAY );
			return 'failed';
		}

		if ( ! $this->keeps_its_connection( $route ) ) {
			$this->schedule( self::RECHECK_DELAY );
			return 'switches';
		}

		$this->app->delete_local_token();

		if ( $route->holds_local_token() ) {
			$this->schedule( self::RECHECK_DELAY );
			return 'kept';
		}

		$this->write( 'deleted_at', time(), true );
		$this->owed->settle();

		return 'deleted';
	}

	/**
	 * Whether the app keeps the connection the check read once the token is gone. While the token is held the app
	 * uses the take-over's connection; without it, the app's default connection. With another default row (a second
	 * login), deleting the token would move every action to that login, untested and unasked.
	 *
	 * @param App_Platform_Route $route The app's route.
	 *
	 * @return bool
	 */
	private function keeps_its_connection( App_Platform_Route $route ): bool {

		$checked = $route->connection();
		$after   = $route->default_connection();

		return null !== $checked && null !== $after && $checked->connection_id() === $after->connection_id();
	}

	/**
	 * The read check of every resource live recipes use, kept on record.
	 *
	 * @return bool Whether every resource passed.
	 */
	private function check(): bool {

		$records = array();

		try {
			foreach ( $this->app->live_resources() as $resource_id => $label ) {
				$records[ (string) $resource_id ] = $this->check_resource( (string) $resource_id, (string) $label );
			}
		} catch ( \Throwable $error ) {
			// The live recipes could not be read: nothing is proven. Never the exception's text.
			$this->write(
				'checks',
				array(
					'at'        => time(),
					'resources' => $records,
					'error'     => true,
				)
			);
			return false;
		}

		$this->write(
			'checks',
			array(
				'at'        => time(),
				'resources' => $records,
			)
		);

		foreach ( $records as $record ) {
			if ( 'equal' !== $record['result'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * One resource: three reads on each path in turn, each timed, each answer
	 * compared with the first.
	 *
	 * @param string $resource_id The resource.
	 * @param string $label    Its name.
	 *
	 * @return array{label: string, result: string, part: string, path: string, v2_ms: int[], v3_ms: int[], v2_median: int, v3_median: int}
	 */
	private function check_resource( string $resource_id, string $label ): array {

		$record   = array(
			'label'  => $label,
			'result' => 'equal',
			'part'   => '',
			'path'   => '',
			'v2_ms'  => array(),
			'v3_ms'  => array(),
		);
		$expected = null;

		for ( $round = 0; $round < self::READS; ++$round ) {
			foreach ( array( 'v2', 'v3' ) as $path ) {
				$started = $this->now_ms();

				try {
					$answer = $this->app->read_resource( $resource_id, 'v3' === $path );
				} catch ( \Throwable $error ) {
					$record['result'] = 'failed';
					$record['path']   = $path;
					return $this->with_medians( $record );
				}

				$record[ $path . '_ms' ][] = (int) round( $this->now_ms() - $started );

				$expected = $expected ?? $answer;
				$part     = $this->differing_part( $expected, $answer );
				if ( '' !== $part ) {
					$record['result'] = 'differs';
					$record['part']   = $part;
					return $this->with_medians( $record );
				}
			}
		}

		$record = $this->with_medians( $record );
		if ( $record['v3_median'] > self::SLOWER_THAN_MS && $record['v3_median'] > self::SLOWER_FACTOR * $record['v2_median'] ) {
			$record['result'] = 'slower';
		}

		return $record;
	}

	/**
	 * @param array $record A resource's record.
	 *
	 * @return array The record with each path's median duration.
	 */
	private function with_medians( array $record ): array {

		$record['v2_median'] = $this->median( $record['v2_ms'] );
		$record['v3_median'] = $this->median( $record['v3_ms'] );

		return $record;
	}

	/**
	 * @param int[] $values Durations.
	 *
	 * @return int The middle one; the mean of the middle two for an even count; 0 for none.
	 */
	private function median( array $values ): int {

		$count = count( $values );
		if ( 0 === $count ) {
			return 0;
		}

		sort( $values );
		$middle = intdiv( $count, 2 );

		return 1 === $count % 2 ? (int) $values[ $middle ] : (int) round( ( $values[ $middle - 1 ] + $values[ $middle ] ) / 2 );
	}

	/**
	 * The first named part on which two answers differ, in content or order.
	 *
	 * @param array $expected The first answer.
	 * @param array $answer   Another.
	 *
	 * @return string '' when they are the same.
	 */
	private function differing_part( array $expected, array $answer ): string {

		foreach ( array_unique( array_merge( array_keys( $expected ), array_keys( $answer ) ) ) as $part ) {
			if ( ! array_key_exists( $part, $expected ) || ! array_key_exists( $part, $answer ) || $expected[ $part ] !== $answer[ $part ] ) {
				return (string) $part;
			}
		}

		return '';
	}

	/**
	 * Whether the third condition holds: three days on the clock, or every
	 * live action code completed on `/v3` since it started.
	 *
	 * @return bool
	 */
	private function is_proven(): bool {

		$clock = $this->clock_at();

		if ( 0.0 >= $clock ) {
			return false;
		}

		return $this->now() >= $clock + self::PROOF_SECONDS || $this->every_code_ran( $clock );
	}

	/**
	 * Whether every live action code completed on `/v3` at or after `$clock`.
	 * With no live action nothing proved the actions, so this is false.
	 *
	 * @param float $clock When the clock started.
	 *
	 * @return bool
	 */
	private function every_code_ran( float $clock ): bool {

		$codes = $this->app->live_action_codes();
		if ( array() === $codes ) {
			return false;
		}

		$actions = (array) $this->read( 'actions', array() );
		foreach ( $codes as $code ) {
			if ( (float) ( $actions[ $code ]['at'] ?? 0 ) < $clock ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a proof is under way: the site moved and its token was not deleted.
	 *
	 * @return bool
	 */
	private function is_pending(): bool {

		return 0 < $this->moved_at() && 0 === $this->deleted_at();
	}

	/**
	 * The next check, `$delay` seconds from now, in place of any owed before.
	 *
	 * @param int $delay Seconds.
	 *
	 * @return void
	 */
	private function schedule( int $delay ): void {

		$this->owed->settle();
		$this->owed->owe( max( 0, $delay ) );
	}

	/**
	 * Forget the proof: a new token starts its own.
	 *
	 * @return void
	 */
	private function forget(): void {

		foreach ( array( 'moved_at', 'clock_at', 'failure', 'checks', 'actions', 'deleted_at' ) as $suffix ) {
			automator_delete_option( $this->option( $suffix ) );
		}
	}

	/**
	 * @param bool $fresh Read past the option caches.
	 *
	 * @return array The failure that stopped the clock, or none.
	 */
	private function failure( bool $fresh = false ): array {

		$failure = $this->read( 'failure', array(), $fresh );

		return is_array( $failure ) && isset( $failure['at'] ) ? $failure : array();
	}

	/**
	 * @return int
	 */
	private function moved_at(): int {

		return (int) $this->read( 'moved_at', 0 );
	}

	/**
	 * @return float When the clock started; 0 while it is stopped.
	 */
	private function clock_at(): float {

		return (float) $this->read( 'clock_at', 0 );
	}

	/**
	 * @return int
	 */
	private function deleted_at(): int {

		return (int) $this->read( 'deleted_at', 0 );
	}

	/**
	 * @return float The time in seconds, with its fraction.
	 */
	private function now(): float {

		return microtime( true );
	}

	/**
	 * @param string $suffix        The state's name.
	 * @param mixed  $default_value Returned when it is not stored.
	 * @param bool   $fresh         Read past the option caches.
	 *
	 * @return mixed
	 */
	private function read( string $suffix, $default_value, bool $fresh = false ) {

		return automator_get_option( $this->option( $suffix ), $default_value, $fresh );
	}

	/**
	 * @param string $suffix   The state's name.
	 * @param mixed  $value    The value.
	 * @param bool   $autoload Whether every request loads it.
	 *
	 * @return void
	 */
	private function write( string $suffix, $value, bool $autoload = false ): void {

		automator_update_option( $this->option( $suffix ), $value, $autoload );
	}

	/**
	 * @param string $suffix The state's name.
	 *
	 * @return string
	 */
	private function option( string $suffix ): string {

		return 'automator_' . $this->slug . '_local_token_' . $suffix;
	}

	/**
	 * @return string The check's cron hook.
	 */
	private function cron_hook(): string {

		return 'automator_' . $this->slug . '_local_token_check';
	}
}
