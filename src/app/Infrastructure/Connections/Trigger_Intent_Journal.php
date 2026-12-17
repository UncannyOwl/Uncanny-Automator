<?php
/** Dormant ordering and retry policy for complete trigger intent. @package Uncanny_Automator */
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Infrastructure\Database\Database;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Trigger_Intent_Store;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Binding;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/** No HTTP, cron, hooks, sequence recovery or implicit desired-state producer. @since 8.3.0 */
final class Trigger_Intent_Journal {

	private Trigger_Intent_Store $store;
	private $clock;
	private $jitter;
	private const LADDER = array( 60, 300, 900, 3600 );

	/** Injectable clock and inclusive bounded jitter; the future runner owns scheduling. */
	public function __construct( ?Trigger_Intent_Store $store = null, ?callable $clock = null, ?callable $jitter = null ) {
		$this->store  = $store ?? Database::get_trigger_intent_store();
		$this->clock  = $clock ?? static function (): int {
			return time();
		};
		$this->jitter = $jitter ?? static function ( int $min, int $max ): int {
			return random_int( $min, $max );
		};
	}

	/** Capture BEFORE the status request. This token fences its eventual observation. */
	public function capture( Trigger_Intent_Binding $binding ): ?Trigger_Intent_Snapshot {
		return $this->store->read( $binding );
	}

	/** Initial observation sends nothing; conflicts/owed work require later producer reconciliation. */
	public function observe( Trigger_Intent_Binding $binding, ?Trigger_Intent_Snapshot $before, Trigger_Intent_Result $result ): ?Trigger_Intent_Snapshot {
		if ( ! $result->is_known() ) {
			return null;
		}
		if ( null !== $before ) {
			return ! $before->is_owed() && $this->matches( $before, $result ) ? $this->current( $binding, $before ) : null;
		}
		$state = $result->state();
		$data  = array(
			'binding'       => $binding->key(),
			'token'         => $this->token(),
			'generation'    => $state['generation'],
			'sequence'      => $state['client_sequence'],
			'enabled'       => $state['enabled'],
			'subscriptions' => $state['subscriptions'],
			'owed'          => false,
			'attempts'      => 0,
			'next_at'       => 0,
		);
		if ( $result->is_configured() ) {
			$data['targets']          = $this->desired_targets( $result->targets() );
			$data['observed_targets'] = $result->targets();
		}
		$after = new Trigger_Intent_Snapshot( $data );
		return $this->store->compare_exchange( $binding, null, $after ) ? $after : null;
	}

	/** Save once against the captured token; a losing old on is never renumbered. */
	public function save( Trigger_Intent_Binding $binding, Trigger_Intent_Snapshot $before, bool $enabled, array $subscriptions ): ?Trigger_Intent_Snapshot {
		if ( $before->is_configured() ) {
			throw new \InvalidArgumentException( 'Configured trigger intent requires an explicit configured save.' );
		}
		$tuples = Trigger_Intent_Snapshot::canonical_tuples( $subscriptions );
		if ( ! $enabled && array() !== $tuples ) {
			throw new \InvalidArgumentException( 'Disabled trigger intent requires an empty set.' );
		}
		return $this->save_intent( $binding, $before, $enabled, array( 'subscriptions' => $tuples ) );
	}

	/**
	 * Save configured desired payload without replacing the last server observation.
	 *
	 * @param Trigger_Intent_Binding $binding Exact current binding.
	 * @param Trigger_Intent_Snapshot $before Captured CAS predecessor.
	 * @param bool $enabled Desired switch.
	 * @param array $targets Complete client-key/config/event set.
	 * @return Trigger_Intent_Snapshot|null
	 * @since 8.3.0
	 */
	public function save_configured( Trigger_Intent_Binding $binding, Trigger_Intent_Snapshot $before, bool $enabled, array $targets ): ?Trigger_Intent_Snapshot {
		$targets = Trigger_Intent_Snapshot::canonical_targets( $targets );
		if ( ! $enabled && array() !== $targets ) {
			throw new \InvalidArgumentException( 'Disabled configured trigger intent requires an empty set.' );
		}
		return $this->save_intent(
			$binding,
			$before,
			$enabled,
			array(
				'targets'          => $targets,
				'observed_targets' => $before->observed_targets(),
			)
		);
	}
	/**
	 * Allocate one operation against captured bytes; never renumber a CAS loser.
	 *
	 * @param Trigger_Intent_Binding $binding The binding.
	 * @param Trigger_Intent_Snapshot $before The before.
	 * @param bool $enabled Whether enabled.
	 * @param array $payload The payload.
	 * @return Trigger_Intent_Snapshot|null
	 */
	private function save_intent( Trigger_Intent_Binding $binding, Trigger_Intent_Snapshot $before, bool $enabled, array $payload ): ?Trigger_Intent_Snapshot {
		$configured = array_key_exists( 'targets', $payload );
		$same       = $configured === $before->is_configured() && ( $configured ? $before->targets() === $payload['targets'] : $before->subscriptions() === $payload['subscriptions'] );
		if ( $before->is_owed() && $before->enabled() === $enabled && $same ) {
			return $this->current( $binding, $before );
		}
		if ( Trigger_Intent_Snapshot::MAX_SEQUENCE === $before->sequence() ) {
			throw new \OverflowException( 'Trigger intent sequence is exhausted; reconciliation is required.' );
		}
		$after = $before->with(
			array_merge(
				array(
					'token'    => $this->token(),
					'sequence' => ( $before->sequence() ?? 0 ) + 1,
					'enabled'  => $enabled,
					'owed'     => true,
					'attempts' => 0,
					'next_at'  => $this->now(),
				),
				$payload
			)
		);
		return $this->store->compare_exchange( $binding, $before, $after ) ? $after : null;
	}

	/** A known response alone never settles work. Only this exact sent snapshot can. */
	public function settle( Trigger_Intent_Binding $binding, Trigger_Intent_Snapshot $sent, Trigger_Intent_Result $result ): bool {
		if ( ! $sent->is_owed() || ! $this->matches( $sent, $result ) ) {
			return false;
		}
		$changes = array(
			'token'    => $this->token(),
			'owed'     => false,
			'attempts' => 0,
			'next_at'  => 0,
		);
		if ( $sent->is_configured() ) {
			$changes['observed_targets'] = $result->targets();
			$changes['subscriptions']    = $result->state()['subscriptions'];
		}
		$after = $sent->with( $changes );
		return $this->store->compare_exchange( $binding, $sent, $after );
	}

	/**
	 * Whether another run already settled exactly this sent operation: the journal holds it, no longer owed, at
	 * the same generation and sequence, with the same switch and set. Two runs can send one operation at once
	 * (an explicit run and the scheduled one); the one whose settle loses the compare-and-swap asks this instead
	 * of reporting settled work as owed. Newer work saved over it is never this.
	 *
	 * @since 8.3.0
	 *
	 * @param Trigger_Intent_Binding  $binding Exact current binding.
	 * @param Trigger_Intent_Snapshot $sent    The operation this run sent.
	 * @return bool
	 */
	public function settled_elsewhere( Trigger_Intent_Binding $binding, Trigger_Intent_Snapshot $sent ): bool {
		$current = $this->store->read( $binding );
		if ( null === $current || $current->is_owed() || $binding->key() !== $sent->binding_key() ) {
			return false;
		}

		return $current->generation() === $sent->generation()
			&& $current->sequence() === $sent->sequence()
			&& $current->enabled() === $sent->enabled()
			&& $current->is_configured() === $sent->is_configured()
			&& ( $sent->is_configured() ? $current->targets() === $sent->targets() : $current->subscriptions() === $sent->subscriptions() );
	}

	/**
	 * The platform's generation moved under this binding (it restored or rebound
	 * the connection, which starts its intent again): carry the captured intent
	 * onto the generation a read made after the capture observed. The old
	 * generation and its sequence are dropped. The intent is saved as one new
	 * operation, the first sequence above the new generation's accepted floor,
	 * owed and due now, so the next send carries it once and a lost reply resends
	 * the same bytes. One CAS against the captured snapshot: a writer that moved
	 * the journal first wins. A read of the same generation is no rebase, unless
	 * it contradicts the journal ({@see is_contradicted_by()}).
	 *
	 * @param Trigger_Intent_Binding  $binding  Exact current binding.
	 * @param Trigger_Intent_Snapshot $before   Captured CAS predecessor.
	 * @param Trigger_Intent_Result   $observed The platform's current state, read after the capture.
	 * @return Trigger_Intent_Snapshot|null The rebased operation; null when there is nothing to rebase or another writer won.
	 * @since 8.3.0
	 */
	public function rebase( Trigger_Intent_Binding $binding, Trigger_Intent_Snapshot $before, Trigger_Intent_Result $observed ): ?Trigger_Intent_Snapshot {
		$state = $observed->state();
		if ( null === $state || $before->is_configured() !== $observed->is_configured() ) {
			return null;
		}
		if ( $state['generation'] === $before->generation() && ! $this->is_contradicted_by( $before, $observed ) ) {
			return null;
		}
		if ( Trigger_Intent_Snapshot::MAX_SEQUENCE === $state['client_sequence'] ) {
			throw new \OverflowException( 'Trigger intent sequence is exhausted; reconciliation is required.' );
		}
		$changes = array(
			'token'      => $this->token(),
			'generation' => $state['generation'],
			'sequence'   => ( $state['client_sequence'] ?? 0 ) + 1,
			'owed'       => true,
			'attempts'   => 0,
			'next_at'    => $this->now(),
		);
		// A configured journal keeps the server's last observation beside its desired targets.
		if ( $before->is_configured() ) {
			$changes['subscriptions']    = $state['subscriptions'];
			$changes['observed_targets'] = $observed->targets();
		}
		$after = $before->with( $changes );
		return $this->store->compare_exchange( $binding, $before, $after ) ? $after : null;
	}

	/**
	 * Same HTTP key/payload, new local token. No lost ACK can clear a newer retry obligation. A send the platform
	 * refused keeps its refusal beside the wait, so the same work asked for again before it is due is refused again
	 * rather than read as waiting; a new operation, a settle or a rebase drops it.
	 *
	 * @param Trigger_Intent_Binding                $binding     Exact current binding.
	 * @param Trigger_Intent_Snapshot               $sent        The operation that was sent.
	 * @param int                                   $retry_after The platform's wait, in seconds.
	 * @param array{status:int,type:string}|null    $refusal     The platform's refusal of this send, or null.
	 * @return Trigger_Intent_Snapshot|null
	 */
	public function defer( Trigger_Intent_Binding $binding, Trigger_Intent_Snapshot $sent, int $retry_after, ?array $refusal = null ): ?Trigger_Intent_Snapshot {
		if ( 0 > $retry_after ) {
			throw new \InvalidArgumentException( 'Invalid trigger retry pacing.' );
		}
		if ( ! $sent->is_owed() ) {
			return null;
		}
		$attempts = min( count( self::LADDER ), $sent->attempts() + 1 );
		$base     = self::LADDER[ $attempts - 1 ];
		$delay    = ( $this->jitter )( intdiv( $base, 2 ), $base );
		if ( ! is_int( $delay ) || intdiv( $base, 2 ) > $delay || $base < $delay ) {
			throw new \UnexpectedValueException( 'Invalid trigger retry jitter.' );
		}
		$delay = max( $delay, $retry_after );
		$now   = $this->now();
		if ( PHP_INT_MAX - $now < $delay ) {
			throw new \OverflowException( 'Trigger retry pacing cannot be represented safely.' );
		}
		$after = $sent->with(
			array(
				'token'    => $this->token(),
				'attempts' => $attempts,
				'next_at'  => max( $sent->next_at(), $now + $delay ),
				'refusal'  => $refusal,
			)
		);
		return $this->store->compare_exchange( $binding, $sent, $after ) ? $after : null;
	}

	/**
	 * Whether a read of the journal's own generation contradicts it: the platform accepted a sequence the journal
	 * never sent (a site backup restored an older journal, or another writer), a journal with nothing owed holds
	 * another switch or set than the platform at its own sequence, or a journal with nothing owed holds an accepted
	 * set that is on while the platform holds no accepted intent at all. The last is a connection the site
	 * disconnected and got back inside the platform's grace window: the disconnect ended its triggers, and it came
	 * back under its old id with `client_sequence` null, to be sent the complete set again from sequence 1. Such a
	 * journal is rebased onto the read ({@see rebase()}), never reported current. An off journal agrees with a
	 * platform that holds nothing.
	 *
	 * @since 8.3.0
	 *
	 * @param Trigger_Intent_Snapshot $before   The captured journal.
	 * @param Trigger_Intent_Result   $observed The platform's state, read after the capture.
	 * @return bool
	 */
	public function is_contradicted_by( Trigger_Intent_Snapshot $before, Trigger_Intent_Result $observed ): bool {
		$state = $observed->state();
		if ( null === $state || $state['generation'] !== $before->generation() || $before->is_configured() !== $observed->is_configured() ) {
			return false;
		}
		if ( null === $state['client_sequence'] ) {
			return ! $before->is_owed() && null !== $before->sequence() && $before->enabled();
		}
		if ( null === $before->sequence() || $state['client_sequence'] > $before->sequence() ) {
			return true;
		}
		return ! $before->is_owed() && ! $state['superseded'] && $state['client_sequence'] === $before->sequence() && ! $this->matches( $before, $observed );
	}
	/**
	 * A repeated signal retains progress only while the complete captured bytes still match.
	 *
	 * @param Trigger_Intent_Binding $binding Current binding.
	 * @param Trigger_Intent_Snapshot $before Captured progress.
	 * @return Trigger_Intent_Snapshot|null
	 */
	private function current( Trigger_Intent_Binding $binding, Trigger_Intent_Snapshot $before ): ?Trigger_Intent_Snapshot {
		if ( $binding->key() !== $before->binding_key() ) {
			return null;
		}
		$current = $this->store->read( $binding );
		return null !== $current && $before->json() === $current->json() ? $current : null;
	}
	/**
	 * Matches.
	 *
	 * @param Trigger_Intent_Snapshot $snapshot The snapshot.
	 * @param Trigger_Intent_Result $result The result.
	 * @return bool
	 */
	private function matches( Trigger_Intent_Snapshot $snapshot, Trigger_Intent_Result $result ): bool {
		$state = $result->state();
		if ( null === $state || $state['superseded'] || $state['generation'] !== $snapshot->generation()
			|| $state['client_sequence'] !== $snapshot->sequence() || $state['enabled'] !== $snapshot->enabled()
			|| $snapshot->is_configured() !== $result->is_configured() ) {
			return false;
		}
		return $snapshot->is_configured() ? $this->desired_targets( $result->targets() ) === $snapshot->targets()
			: Trigger_Intent_Snapshot::canonical_tuples( $state['subscriptions'] ) === $snapshot->subscriptions();
	}
	/**
	 * Extract requested identity/configuration without promoting server metadata.
	 *
	 * @param array $observed The observed.
	 * @return array
	 */
	private function desired_targets( array $observed ): array {
		return Trigger_Intent_Snapshot::canonical_targets(
			array_map(
				static function ( array $target ): array {
					return array_intersect_key( $target, array_flip( array( 'client_target_key', 'configuration', 'event_types' ) ) );
				},
				$observed
			)
		);
	}
	/**
	 * Token.
	 *
	 * @return string
	 */
	private function token(): string {
		return bin2hex( random_bytes( 32 ) );
	}
	/**
	 * Now.
	 *
	 * @return int
	 */
	private function now(): int {
		$now = ( $this->clock )();
		if ( ! is_int( $now ) || 0 > $now ) {
			throw new \UnexpectedValueException( 'Invalid trigger intent clock.' );
		}
		return $now;
	}
}
