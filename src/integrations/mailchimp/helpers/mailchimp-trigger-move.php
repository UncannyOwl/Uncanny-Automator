<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Trigger_Intent_Api;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;

/**
 * Which route runs the three released triggers, per audience and event (the
 * contract's section 6): the hand-pasted webhook until the audience's target
 * reads `watching` for that event, then the platform's delivery. Exactly one
 * route runs each event.
 *
 * What moved is read from the platform's trigger intent with its targets: an
 * event is moved on an audience while the audience's target is `watching` and
 * names that event on the connection the site uses. Anything else (starting,
 * waiting, stopped, no target, another connection, the triggers off) leaves
 * the hand-pasted route running it. A read that fails keeps what was last read.
 *
 * The read is polled, so one event Mailchimp sends as the state changes could
 * reach each route on a different side of the change. Each copy is noted for
 * six hours by what names one event on both routes
 * ({@see Mailchimp_Trigger_Events::copy_key()}), in one atomic step
 * ({@see Mailchimp_Copy_Note}): a copy the route not running the event received
 * is held, and the other copy runs it whichever route then runs the event; a
 * copy of an event that already ran runs nothing. On an audience the site's
 * webhook is known not to be on, the platform's copy is the only one and runs.
 * Every read, and every heartbeat, clears the notes past their life.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Mailchimp_Trigger_Move {

	/** The hand-pasted webhook. */
	const ROUTE_SITE = 'site';

	/** The platform's delivery. */
	const ROUTE_PLATFORM = 'platform';

	/** What moved, as last read. Disconnect deletes it with the other `automator_mailchimp_` options. */
	const OPTION = 'automator_mailchimp_trigger_move';

	/** The cron event that reads what moved. */
	const CRON_HOOK = 'automator_mailchimp_trigger_move';

	/** The read while an audience is still moving, and the read once every one is settled. */
	const SOON_SECONDS    = 5 * MINUTE_IN_SECONDS;
	const SETTLED_SECONDS = HOUR_IN_SECONDS;

	/** The fewest seconds between two reads a delivery asks for. */
	const DELIVERY_READ_SECONDS = MINUTE_IN_SECONDS;

	/**
	 * Returns the connection the site's Mailchimp uses, or null.
	 *
	 * @var callable(): ?Connection
	 */
	private $connection;

	/**
	 * @var Platform_Trigger_Intent_Api
	 */
	private $api;

	/**
	 * @var callable(): int
	 */
	private $now;

	/**
	 * Whether the platform takes Mailchimp's triggers, from its cached listing.
	 *
	 * @var callable(): bool
	 */
	private $available;

	/**
	 * @var Mailchimp_Copy_Note
	 */
	private $note;

	/**
	 * @param callable|null                    $connection Returns the connection the site's Mailchimp uses.
	 * @param Platform_Trigger_Intent_Api|null $api        Reads the platform's intent.
	 * @param callable|null                    $now        Returns the time.
	 * @param callable|null                    $available  Whether the platform takes Mailchimp's triggers.
	 * @param Mailchimp_Copy_Note|null         $note       The note of each event's copies.
	 */
	public function __construct( $connection = null, $api = null, $now = null, $available = null, $note = null ) {
		$this->connection = $connection ?? static function () {
			return ( new Mailchimp_App_Helpers( Mailchimp_Integration::get_config() ) )->route()->connection();
		};
		$this->api        = $api ?? new Platform_Trigger_Intent_Api();
		$this->now        = $now ?? 'time';
		$this->available  = $available ?? static function () {
			return 0 < ( new Capability_Discovery() )->trigger_intent_version( 'mailchimp' );
		};
		$this->note       = $note ?? new Mailchimp_Copy_Note();
	}

	/**
	 * The cron event, and the reads a heartbeat and a fresh take-over ask for.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'automator_mailchimp_trigger_move', array( $this, 'refresh' ) );
		add_action( 'automator_platform_site_heartbeat', array( $this, 'refresh' ), 30 );
		add_action( 'automator_mailchimp_adopted', array( $this, 'schedule_soon' ) );
		if ( Mailchimp_Trigger_Intent::is_switch_on() && false === wp_next_scheduled( self::CRON_HOOK ) && null !== $this->connection_id() ) {
			$this->schedule_soon();
		}
	}

	/**
	 * Whether a route runs a released trigger's copy of an event, and note the copy.
	 *
	 * @param string $route    self::ROUTE_SITE or self::ROUTE_PLATFORM.
	 * @param string $type     The event type.
	 * @param string $list_id  The audience.
	 * @param string $fired_at Mailchimp's `fired_at`.
	 * @param array  $data     Mailchimp's `data`.
	 *
	 * @return bool
	 */
	public function arrive( $route, $type, $list_id, $fired_at, array $data ) {
		$runs          = $this->source( $list_id, $type ) === $route;
		$connection_id = $this->connection_id();
		// With no platform connection no second copy can come: nothing is noted.
		if ( null === $connection_id ) {
			return $runs;
		}

		// On an audience the site's webhook is known not to be on, no hand-pasted copy comes: the platform's copy is
		// the only one, also before a read sees its target `watching`.
		if ( ! $runs && self::ROUTE_PLATFORM === $route && ! Mailchimp_Audiences::may_hold_site_webhook( $connection_id, $list_id ) ) {
			$runs = true;
		}

		$key = Mailchimp_Trigger_Events::copy_key( $type, (string) $list_id, (string) $fired_at, $data );
		if ( '' === $key ) {
			return $runs;
		}

		return $this->note->claim( $key, $route, $runs );
	}

	/**
	 * The route that runs an event on an audience now.
	 *
	 * @param string $list_id The audience.
	 * @param string $type    The event type.
	 *
	 * @return string self::ROUTE_SITE or self::ROUTE_PLATFORM.
	 */
	public function source( $list_id, $type ) {
		$moved = $this->moved();

		return in_array( $type, $moved[ (string) $list_id ] ?? array(), true ) ? self::ROUTE_PLATFORM : self::ROUTE_SITE;
	}

	/**
	 * The released events moved on each audience, on the connection the site uses now.
	 *
	 * @return array<string, string[]>
	 */
	public function moved() {
		$kept          = automator_get_option( self::OPTION, array() );
		$connection_id = $this->connection_id();

		if ( ! is_array( $kept ) || null === $connection_id || ( $kept['connection'] ?? '' ) !== $connection_id || ! is_array( $kept['moved'] ?? null ) ) {
			return array();
		}

		return $kept['moved'];
	}

	/**
	 * Read what moved now when the last read is older than a minute: a platform copy of a released event on an
	 * audience not moved yet hints that its target may be `watching`.
	 *
	 * @return void
	 */
	public function refresh_for_delivery() {
		$kept = automator_get_option( self::OPTION, array() );
		$at   = is_array( $kept ) ? (int) ( $kept['read_at'] ?? 0 ) : 0;

		if ( ( $this->now )() - $at >= self::DELIVERY_READ_SECONDS ) {
			$this->refresh();
		}
	}

	/**
	 * Read what moved from the platform, keep it, and plan the next read.
	 *
	 * @return void
	 */
	public function refresh() {
		// Notes are written whenever the site has a platform connection, whether or not the triggers moved.
		$this->note->clear_expired();

		$connection = ( $this->connection )();
		if ( ! $connection instanceof Connection || ! Mailchimp_Trigger_Intent::is_switch_on() ) {
			automator_delete_option( self::OPTION );
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return;
		}

		// While the platform doesn't take Mailchimp's triggers nothing can move: no read, and a check again later.
		if ( true !== ( $this->available )() ) {
			$this->schedule( self::SETTLED_SECONDS );
			return;
		}

		$result   = $this->api->read( $connection, true );
		$id       = $connection->connection_id();
		$read     = null;
		$moving   = true;
		$failures = 0;

		if ( $result->is_known() ) {
			$state  = (array) $result->state();
			$read   = $this->read_moved( true === ( $state['enabled'] ?? false ) ? (array) $result->targets() : array(), $result->target_states() );
			$moving = $read['moving'];
		}

		// The HTTP read is done: the stored value is read and written back under the option's lock, so a failed read
		// never writes (the `moved` list it holds is kept) and a change made meanwhile is not lost.
		try {
			( new Locked_Option_Change() )->change(
				self::OPTION,
				function ( $stored ) use ( $id, $read, &$failures ) {
					$kept  = is_array( $stored ) && ( $stored['connection'] ?? '' ) === $id ? $stored : array();
					$moved = is_array( $kept['moved'] ?? null ) ? $kept['moved'] : array();

					if ( null !== $read ) {
						$moved = $read['moved'];
					} else {
						$failures = (int) ( $kept['failures'] ?? 0 ) + 1;
					}

					return array(
						'connection' => $id,
						'moved'      => $moved,
						'failures'   => $failures,
						'read_at'    => ( $this->now )(),
					);
				},
				array(),
				false,
				false
			);
		} catch ( \RuntimeException $error ) {
			// Nothing was written and the kept list stays; the next read tries again, sooner.
			unset( $error );
			$failures = max( 1, $failures );
			$moving   = true;
		}

		// A read that fails waits twice as long each time, up to the settled hour.
		$soon = (int) min( self::SETTLED_SECONDS, self::SOON_SECONDS * ( 2 ** min( $failures, 4 ) ) );
		$this->schedule( $moving ? $soon : self::SETTLED_SECONDS );
	}

	/**
	 * Plan a read in a few minutes, as after a take-over or a change to what the site asks for.
	 *
	 * @return void
	 */
	public function schedule_soon() {
		$this->schedule( self::SOON_SECONDS );
	}

	/**
	 * Forget what moved: the triggers were switched off or Mailchimp was disconnected.
	 *
	 * @return void
	 */
	public function forget() {
		automator_delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * The audiences whose released events moved and that hold this site's hand-pasted webhook: the notice asks the
	 * owner to delete it there.
	 *
	 * @return string[]
	 */
	public function retired_webhooks() {
		$connection_id = $this->connection_id();
		if ( null === $connection_id ) {
			return array();
		}

		return array_values( array_intersect( Mailchimp_Audiences::with_site_webhook( $connection_id ), array_map( 'strval', array_keys( $this->moved() ) ) ) );
	}

	/**
	 * The released events each `watching` target names, by its audience, and whether a target is still moving.
	 *
	 * @param array                                $targets  The observed targets.
	 * @param array<string, Trigger_Target_Status> $statuses Their statuses, by key.
	 *
	 * @return array{moved: array<string, string[]>, moving: bool}
	 */
	private function read_moved( array $targets, array $statuses ) {
		$moved  = array();
		$moving = false;
		foreach ( $targets as $target ) {
			$list_id  = $target['configuration']['list_id'] ?? null;
			$released = array_values( array_filter( (array) ( $target['event_types'] ?? array() ), array( Mailchimp_Trigger_Events::class, 'is_released' ) ) );
			if ( ! is_string( $list_id ) || array() === $released ) {
				continue;
			}

			$status = $statuses[ (string) ( $target['client_target_key'] ?? '' ) ] ?? null;
			if ( $status instanceof Trigger_Target_Status && Trigger_Target_Status::STATE_WATCHING === $status->state() ) {
				sort( $released, SORT_STRING );
				$moved[ $list_id ] = $released;
				continue;
			}

			$moving = $moving || ! $status instanceof Trigger_Target_Status || Trigger_Target_Status::STATE_STOPPED !== $status->state();
		}

		return array(
			'moved'  => $moved,
			'moving' => $moving,
		);
	}

	/**
	 * Plan the next read, replacing a later one.
	 *
	 * @param int $seconds In how long.
	 *
	 * @return void
	 */
	private function schedule( $seconds ) {
		$at   = ( $this->now )() + $seconds;
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( false !== $next && $next <= $at ) {
			return;
		}

		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_single_event( $at, self::CRON_HOOK );
	}

	/**
	 * The id of the connection the site uses, null when none.
	 *
	 * @return string|null
	 */
	private function connection_id() {
		try {
			$connection = ( $this->connection )();
		} catch ( \Throwable $error ) {
			return null;
		}

		return $connection instanceof Connection ? $connection->connection_id() : null;
	}
}
