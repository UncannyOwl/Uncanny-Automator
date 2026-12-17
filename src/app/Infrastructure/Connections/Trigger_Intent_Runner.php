<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Binding;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

use function Uncanny_Automator\App\Infrastructure\automator_site_credentials_store;

/**
 * Brings the platform's trigger intent for one connection to a desired complete
 * set, through Trigger_Intent_Journal and Platform_Trigger_Intent_Api, in the
 * form the app's platform policy takes: configured targets ({@see sync()},
 * trigger intent version 2) or subscription tuples ({@see sync_subscriptions()},
 * version 1). A connection's journal holds one form; a sync in the other form
 * sends nothing and is logged as needing attention.
 *
 * Each sync sends at most one write. It reads first when there is no journal
 * or the caller asks it to verify, and after a write the platform refused
 * because the connection's generation moved. It knows no app: the caller
 * supplies the connection, the switch and the complete set, and owns
 * scheduling and retry triggers. No hooks, cron or recipe reads here.
 *
 * The journal is captured before any request. An unchanged settled set sends
 * nothing; an owed set that is not due waits; any other set is saved as one
 * ordered operation and exactly the saved bytes are sent. Every answer but an
 * accepting one leaves the work owed on the journal's own retry ladder, but
 * one: a local site's `409 SITE_IS_LOCAL` (the dispatch guard's answer to its
 * enabling write, or the platform's) leaves it owed and due, unpaced, because
 * no retry changes it and the next sync after the site's address changes
 * should send it at once.
 *
 * A write the platform refuses because the connection's generation moved (it
 * restored or rebound the connection) is rebased: one read of the current
 * state, and the journal carries the intent onto the new generation as its
 * first operation, sent once on the next due run. The old generation is
 * dropped. A settled journal sends nothing, so a generation that moved while
 * the desired set stayed the same is found only by a read: with `$verify` the
 * runner reads first, and a moved generation is rebased and sent in the same
 * sync. Other answers the journal cannot reconcile return needs_attention and
 * are logged.
 *
 * @since 8.3.0
 */
final class Trigger_Intent_Runner {

	/** @var string[] Typed refusals of the desired set: retrying it unchanged cannot succeed. */
	private const REFUSALS = array(
		409 => array( 'TARGET_CONFLICT' ),
		422 => array( 'VALIDATION_ERROR' ),
	);

	private Trigger_Intent_Journal $journal;
	private Platform_Trigger_Intent_Api $api;

	/** @var callable(): ?string */
	private $site_uuid;

	/** @var callable(): int */
	private $clock;

	/** @var callable( string ): void */
	private $log;

	/**
	 * @param Trigger_Intent_Journal|null      $journal   Durable ordering and retry policy.
	 * @param Platform_Trigger_Intent_Api|null $api       Signed intent client.
	 * @param callable|null                    $site_uuid Returns the platform-issued site UUID, or null when the site is not registered.
	 * @param callable|null                    $clock     Returns the current Unix time.
	 * @param callable|null                    $log       Receives one line for work that needs a person.
	 */
	public function __construct( ?Trigger_Intent_Journal $journal = null, ?Platform_Trigger_Intent_Api $api = null, ?callable $site_uuid = null, ?callable $clock = null, ?callable $log = null ) {
		$this->journal   = $journal ?? new Trigger_Intent_Journal();
		$this->api       = $api ?? new Platform_Trigger_Intent_Api();
		$this->site_uuid = $site_uuid ?? static function (): ?string {
			$store = automator_site_credentials_store();
			return null === $store ? null : $store->site_uuid();
		};
		$this->clock     = $clock ?? static function (): int {
			return time();
		};
		$this->log       = $log ?? static function ( string $message ): void {
			automator_log( $message, 'Trigger_Intent_Runner', true );
		};
	}

	/**
	 * Configured targets: the platform maps each `client_target_key` with its
	 * configuration to a registered target of its own.
	 *
	 * @param Connection $connection The connection the intent belongs to.
	 * @param bool       $enabled    Whether the app's triggers are on.
	 * @param array      $targets    The complete desired configured set; ignored, and sent empty, when off.
	 * @param bool       $verify     Read the platform's state first even when the journal holds it, because its generation may have moved (a restored connection).
	 * @return Trigger_Intent_Sync_Result
	 * @throws \RuntimeException When the journal's storage is unavailable or invalid.
	 */
	public function sync( Connection $connection, bool $enabled, array $targets, bool $verify = false ): Trigger_Intent_Sync_Result {
		return $this->reconcile( $connection, $enabled, $targets, true, $verify );
	}

	/**
	 * Subscription tuples (`event_type`, `scope_kind`, `scope_id`): the scopes
	 * are the platform policy's own, and the site registers no target.
	 *
	 * @since 8.3.0
	 *
	 * @param Connection $connection    The connection the intent belongs to.
	 * @param bool       $enabled       Whether the app's triggers are on.
	 * @param array      $subscriptions The complete desired tuple set; ignored, and sent empty, when off.
	 * @param bool       $verify        Read the platform's state first even when the journal holds it, because its generation may have moved (a restored connection).
	 * @return Trigger_Intent_Sync_Result
	 * @throws \RuntimeException When the journal's storage is unavailable or invalid.
	 */
	public function sync_subscriptions( Connection $connection, bool $enabled, array $subscriptions, bool $verify = false ): Trigger_Intent_Sync_Result {
		return $this->reconcile( $connection, $enabled, $subscriptions, false, $verify );
	}

	/**
	 * One sync in either wire form.
	 *
	 * @param Connection $connection The connection the intent belongs to.
	 * @param bool       $enabled    Whether the app's triggers are on.
	 * @param array      $items      The complete desired set in the form `$configured` names.
	 * @param bool       $configured Configured targets, or subscription tuples.
	 * @param bool       $verify     Read the platform's state first.
	 * @return Trigger_Intent_Sync_Result
	 * @throws \RuntimeException When the journal's storage is unavailable or invalid.
	 */
	private function reconcile( Connection $connection, bool $enabled, array $items, bool $configured, bool $verify ): Trigger_Intent_Sync_Result {
		$binding = $this->binding( $connection );
		if ( null === $binding ) {
			return Trigger_Intent_Sync_Result::of( Trigger_Intent_Sync_Result::OUTCOME_UNBOUND );
		}
		try {
			$desired = $enabled ? $this->canonical( $items, $configured ) : array();
		} catch ( \InvalidArgumentException $invalid ) {
			return Trigger_Intent_Sync_Result::of( Trigger_Intent_Sync_Result::OUTCOME_INVALID );
		}

		$before = $this->journal_for( $connection, $binding, $configured, $verify );
		if ( $before instanceof Trigger_Intent_Sync_Result ) {
			return $before;
		}

		$same = $before->enabled() === $enabled && $this->held( $before ) === $desired;
		if ( $same && ! $before->is_owed() ) {
			return Trigger_Intent_Sync_Result::of( Trigger_Intent_Sync_Result::OUTCOME_CURRENT );
		}
		if ( $same && $before->next_at() > ( $this->clock )() ) {
			$refusal = $before->refusal();
			return null === $refusal
				? Trigger_Intent_Sync_Result::of( Trigger_Intent_Sync_Result::OUTCOME_WAITING )
				: Trigger_Intent_Sync_Result::answered_again( $this->classify( $refusal['status'], $refusal['type'] ), $refusal['type'], $refusal['status'] );
		}

		$sent = $configured
			? $this->journal->save_configured( $binding, $before, $enabled, $desired )
			: $this->journal->save( $binding, $before, $enabled, $desired );
		if ( null === $sent ) {
			return Trigger_Intent_Sync_Result::of( Trigger_Intent_Sync_Result::OUTCOME_WAITING );
		}

		$answer = $configured
			? $this->api->write_configured( $connection, $sent->generation(), (int) $sent->sequence(), $sent->enabled(), $sent->targets() )
			: $this->api->write( $connection, $sent->generation(), (int) $sent->sequence(), $sent->enabled(), $sent->subscriptions() );
		if ( $answer->is_known() && ( $this->journal->settle( $binding, $sent, $answer ) || $this->journal->settled_elsewhere( $binding, $sent ) ) ) {
			return Trigger_Intent_Sync_Result::from_answer( Trigger_Intent_Sync_Result::OUTCOME_SETTLED, $answer );
		}

		if ( $this->generation_moved( $sent, $answer ) ) {
			$current = $this->api->read( $connection, $configured );
			if ( null !== $this->journal->rebase( $binding, $sent, $current ) ) {
				return Trigger_Intent_Sync_Result::from_answer( Trigger_Intent_Sync_Result::OUTCOME_REBASED, $answer );
			}
			$answer = $current;
		}

		return $this->owed( $connection, $binding, $sent, $answer );
	}

	/**
	 * The canonical desired set in the form the sync sends.
	 *
	 * @param array $items      The caller's complete set.
	 * @param bool  $configured Configured targets, or subscription tuples.
	 * @return array
	 * @throws \InvalidArgumentException When the set breaks the protocol's bounds.
	 */
	private function canonical( array $items, bool $configured ): array {
		return $configured ? Trigger_Intent_Snapshot::canonical_targets( $items ) : Trigger_Intent_Snapshot::canonical_tuples( $items );
	}

	/**
	 * The set a journal holds, in its own form.
	 *
	 * @param Trigger_Intent_Snapshot $snapshot The journal.
	 * @return array
	 */
	private function held( Trigger_Intent_Snapshot $snapshot ): array {
		return $snapshot->is_configured() ? $snapshot->targets() : $snapshot->subscriptions();
	}

	/**
	 * The journal to decide from, captured before any request. With none, a
	 * first read in the sync's form is observed into one. With `$verify`, a
	 * read finds whether the platform's generation moved, or whether the
	 * platform contradicts the journal at its own generation (a restored site
	 * backup), and the journal is rebased onto either. A journal held in the
	 * other form ends the sync before
	 * any request: nothing here converts one form into the other.
	 *
	 * @param Connection             $connection The connection.
	 * @param Trigger_Intent_Binding $binding    The journal's binding.
	 * @param bool                   $configured The sync's form: configured targets, or subscription tuples.
	 * @param bool                   $verify     Whether to read even when a journal exists.
	 * @return Trigger_Intent_Snapshot|Trigger_Intent_Sync_Result The journal, or the outcome that ends this sync.
	 */
	private function journal_for( Connection $connection, Trigger_Intent_Binding $binding, bool $configured, bool $verify ) {
		$before = $this->journal->capture( $binding );
		if ( null !== $before && $before->is_configured() !== $configured ) {
			( $this->log )( $this->other_form( $connection, $configured ) );
			return Trigger_Intent_Sync_Result::of( Trigger_Intent_Sync_Result::OUTCOME_NEEDS_ATTENTION );
		}
		if ( null !== $before && ! $verify ) {
			return $before;
		}
		$answer = $this->api->read( $connection, $configured );
		if ( ! $answer->is_known() ) {
			return Trigger_Intent_Sync_Result::from_answer( $this->failure( $answer ), $answer );
		}
		if ( null === $before ) {
			$before = $this->journal->observe( $binding, null, $answer );
		} elseif ( $answer->state()['generation'] !== $before->generation() || $this->journal->is_contradicted_by( $before, $answer ) ) {
			$before = $this->journal->rebase( $binding, $before, $answer );
		}
		return $before ?? Trigger_Intent_Sync_Result::of( Trigger_Intent_Sync_Result::OUTCOME_WAITING );
	}

	/**
	 * Whether the platform says the operation was sent under a generation that is
	 * no longer the connection's: a typed refusal, or a state naming another one.
	 *
	 * @param Trigger_Intent_Snapshot $sent   The operation that was sent.
	 * @param Trigger_Intent_Result   $answer The answer that did not settle it.
	 * @return bool
	 */
	private function generation_moved( Trigger_Intent_Snapshot $sent, Trigger_Intent_Result $answer ): bool {
		$state = $answer->state();
		if ( null !== $state ) {
			return $state['generation'] !== $sent->generation();
		}
		return 409 === $answer->http_status() && 'SUBSCRIPTION_GENERATION_CHANGED' === $answer->error_type();
	}

	/**
	 * Keep the sent operation owed, on the journal's ladder unless the answer is
	 * final, and classify the answer.
	 *
	 * @param Connection              $connection The connection.
	 * @param Trigger_Intent_Binding  $binding    The journal's binding.
	 * @param Trigger_Intent_Snapshot $sent       The operation that was sent.
	 * @param Trigger_Intent_Result   $answer     The last answer, which did not settle it.
	 * @return Trigger_Intent_Sync_Result
	 */
	private function owed( Connection $connection, Trigger_Intent_Binding $binding, Trigger_Intent_Snapshot $sent, Trigger_Intent_Result $answer ): Trigger_Intent_Sync_Result {
		$outcome = $answer->is_known() ? Trigger_Intent_Sync_Result::OUTCOME_NEEDS_ATTENTION : $this->failure( $answer );
		// A local site's refusal is final, so there is no retry to pace.
		if ( Trigger_Intent_Sync_Result::OUTCOME_LOCAL_SITE !== $outcome ) {
			// A refusal, or the platform not taking the app's triggers, is the answer to the same set until its retry.
			$refusal = in_array( $outcome, array( Trigger_Intent_Sync_Result::OUTCOME_REFUSED, Trigger_Intent_Sync_Result::OUTCOME_UNAVAILABLE ), true )
				? array(
					'status' => $answer->http_status(),
					'type'   => $answer->error_type(),
				)
				: null;
			$this->journal->defer( $binding, $sent, $answer->retry_after(), $refusal );
		}
		if ( Trigger_Intent_Sync_Result::OUTCOME_NEEDS_ATTENTION === $outcome ) {
			( $this->log )( $this->attention( $connection, $sent, $answer ) );
		}
		return Trigger_Intent_Sync_Result::from_answer( $outcome, $answer );
	}

	/**
	 * The journal's namespace for this connection, or null when it cannot have one.
	 *
	 * @param Connection $connection The connection.
	 * @return Trigger_Intent_Binding|null
	 */
	private function binding( Connection $connection ): ?Trigger_Intent_Binding {
		$site = ( $this->site_uuid )();
		if ( ! is_string( $site ) || '' === $site ) {
			return null;
		}
		try {
			return new Trigger_Intent_Binding( $connection->id(), $connection->integration(), $connection->connection_id(), (string) $connection->identity_id(), $site );
		} catch ( \InvalidArgumentException $unbindable ) {
			return null;
		}
	}

	/**
	 * Classify an answer that carries no known state.
	 *
	 * @param Trigger_Intent_Result $answer The unknown answer.
	 * @return string One of Trigger_Intent_Sync_Result's OUTCOME_* constants.
	 */
	private function failure( Trigger_Intent_Result $answer ): string {
		return $this->classify( $answer->http_status(), $answer->error_type() );
	}

	/**
	 * The outcome of an answer's status and error type.
	 *
	 * @param int    $status The answer's status.
	 * @param string $type   The platform's error.type.
	 * @return string One of the OUTCOME_* constants.
	 */
	private function classify( int $status, string $type ): string {
		if ( 409 === $status && 'TRIGGER_INTENT_UNAVAILABLE' === $type ) {
			return Trigger_Intent_Sync_Result::OUTCOME_UNAVAILABLE;
		}
		if ( 409 === $status && 'SITE_IS_LOCAL' === $type ) {
			return Trigger_Intent_Sync_Result::OUTCOME_LOCAL_SITE;
		}
		if ( in_array( $type, self::REFUSALS[ $status ] ?? array(), true ) ) {
			return Trigger_Intent_Sync_Result::OUTCOME_REFUSED;
		}
		// A typed 4xx this runner cannot act on: a sequence it cannot reconcile, or a missing connection.
		if ( 400 <= $status && 500 > $status && 401 !== $status && 429 !== $status && '' !== $type ) {
			return Trigger_Intent_Sync_Result::OUTCOME_NEEDS_ATTENTION;
		}
		return Trigger_Intent_Sync_Result::OUTCOME_UNREACHABLE;
	}

	/**
	 * One log line for a journal held in the other form, never the connection's proof.
	 *
	 * @param Connection $connection The connection.
	 * @param bool       $configured The form the sync asked for.
	 * @return string
	 */
	private function other_form( Connection $connection, bool $configured ): string {
		return sprintf(
			'Trigger intent for %s connection %s needs attention: its journal holds %s, and this sync sends %s. Nothing was sent.',
			$connection->integration(),
			$connection->connection_id(),
			$configured ? 'subscription tuples' : 'configured targets',
			$configured ? 'configured targets' : 'subscription tuples'
		);
	}

	/**
	 * One log line naming the operation, never the connection's proof.
	 *
	 * @param Connection              $connection The connection.
	 * @param Trigger_Intent_Snapshot $sent       The operation that was sent.
	 * @param Trigger_Intent_Result   $answer     The answer that could not settle it.
	 * @return string
	 */
	private function attention( Connection $connection, Trigger_Intent_Snapshot $sent, Trigger_Intent_Result $answer ): string {
		$state = $answer->state();
		return sprintf(
			'Trigger intent for %s connection %s needs attention: sent sequence %d of generation %s, answered %d %s (known: %s, superseded: %s, sequence: %s). It stays owed and is retried.',
			$connection->integration(),
			$connection->connection_id(),
			(int) $sent->sequence(),
			substr( $sent->generation(), 0, 12 ),
			$answer->http_status(),
			'' === $answer->error_type() ? '-' : $answer->error_type(),
			null === $state ? 'no' : 'yes',
			null !== $state && true === $state['superseded'] ? 'yes' : 'no',
			null === $state || null === $state['client_sequence'] ? '-' : (string) $state['client_sequence']
		);
	}
}
