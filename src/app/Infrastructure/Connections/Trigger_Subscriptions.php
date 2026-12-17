<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Local_Site_Status;
use Throwable;
use Uncanny_Automator\App\Events\Dispatcher;

/**
 * Trigger subscriptions for connections whose `connection_id` changed —
 * staging-copies handoff R6.
 *
 * The platform keys an app trigger's subscription on the connection. A row
 * that attaches to an account (adoption) or is rebound to another connection
 * (sync) therefore has no subscription on the platform, even though the
 * integration's "Enable triggers" switch is on locally. Whoever changes a
 * row's `connection_id` marks it owed ({@see mark_owed()}); {@see
 * restore_owed()} then asks the row's integration to register, through the
 * filter `automator_platform_trigger_subscription_restore`:
 *
 *     add_filter( 'automator_platform_trigger_subscription_restore', function ( $outcome, Connection $connection ) {
 *         // Not mine, or my triggers are off: leave the outcome alone / 'not_needed'.
 *         // Registered: 'registered'. Could not: 'failed'.
 *     }, 10, 2 );
 *
 * The flag lives on the row, so it survives requests and is cleared only by
 * an answer that settles it — registered, not needed, or no integration that
 * subscribes (the default). A failure, an exception or an answer this class
 * does not know leaves it owed, and the next sync asks again. Asking happens
 * once per change: a settled row is never asked again until its
 * `connection_id` changes again.
 *
 * The integration may record what it registered on the row while it answers
 * (Facebook Lead Ads keeps the subscription it made there), so the flag is
 * cleared from the row as it is after the answer, not as it was read. An
 * answer settles only the connection it was asked about: a row given another
 * connection meanwhile stays owed, and a row removed meanwhile owes nothing.
 *
 * Only an integration's answer settles a debt, so nothing is asked before the
 * integrations have registered their answers (they do while they are added,
 * `automator_after_add_integrations`): a sync that runs earlier
 * (the settings page's read, at `init` priority 0) leaves every debt owed for
 * the next sync, instead of taking the filter's default for "no integration
 * subscribes".
 *
 * @since 8.0.0
 */
final class Trigger_Subscriptions {

	public const OUTCOME_REGISTERED     = 'registered';
	public const OUTCOME_NOT_NEEDED     = 'not_needed';
	public const OUTCOME_NOT_APPLICABLE = 'not_applicable';
	public const OUTCOME_FAILED         = 'failed';

	/**
	 * The metadata key that marks a row owed.
	 */
	private const OWED = 'trigger_subscription_owed';

	/**
	 * Answers that settle the debt.
	 */
	private const SETTLED = array( self::OUTCOME_REGISTERED, self::OUTCOME_NOT_NEEDED, self::OUTCOME_NOT_APPLICABLE );

	/**
	 * @var Connection_Registry
	 */
	private $registry;

	/**
	 * @var callable(): bool
	 */
	private $listeners_ready;

	/**
	 * @param Connection_Registry $registry        Local uap_connections store.
	 * @param callable|null       $listeners_ready Returns whether the integrations have registered their answers; once
	 *                                             they are added when not given.
	 */
	public function __construct( Connection_Registry $registry, ?callable $listeners_ready = null ) {

		$this->registry        = $registry;
		$this->listeners_ready = $listeners_ready ?? static function (): bool {
			// Not `automator_configuration_complete`: Automator's bootstrap fires it once while the plugin loads, before
			// any integration is added.
			return 0 < did_action( 'automator_after_add_integrations' );
		};
	}

	/**
	 * Whether the integrations have registered their answers, so an owed debt can be asked about now.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function can_restore(): bool {

		return (bool) ( $this->listeners_ready )();
	}

	/**
	 * Whether any active row is owed a subscription.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 *
	 * @throws Registry_Read_Failed_Exception When the rows cannot be read.
	 */
	public function owes_any(): bool {

		foreach ( $this->registry->list_by_status( Connection::STATUS_ACTIVE ) as $connection ) {
			if ( self::is_owed( $connection ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Mark a row's metadata owed a subscription. For callers that are about to
	 * write a row with a new `connection_id`.
	 *
	 * @param array<string, mixed> $metadata The row's metadata.
	 *
	 * @return array<string, mixed>
	 */
	public static function mark_owed( array $metadata ): array {

		$metadata[ self::OWED ] = true;

		return $metadata;
	}

	/**
	 * @param Connection $connection A row.
	 *
	 * @return bool Whether the row is owed a subscription.
	 */
	public static function is_owed( Connection $connection ): bool {

		return ! empty( $connection->metadata()[ self::OWED ] );
	}

	/**
	 * Ask the integration of every active row owed a subscription to
	 * register it.
	 *
	 * @return int How many rows are still owed afterwards.
	 *
	 * @throws Registry_Read_Failed_Exception When the rows cannot be read.
	 */
	public function restore_owed(): int {

		$still_owed = 0;
		$can_ask    = $this->can_restore();

		foreach ( $this->registry->list_by_status( Connection::STATUS_ACTIVE ) as $connection ) {

			if ( ! self::is_owed( $connection ) ) {
				continue;
			}

			if ( ! $can_ask || ! $this->restore( $connection ) ) {
				++$still_owed;
			}
		}

		return $still_owed;
	}

	/**
	 * @param Connection $connection An active row owed a subscription.
	 *
	 * @return bool Whether the debt is settled.
	 */
	private function restore( Connection $connection ): bool {

		// L247 — nothing is delivered to a local site: there is no subscription
		// to restore, and asking would only be refused. The debt is settled.
		if ( ( new Local_Site_Status() )->is_local() ) {
			return true;
		}

		try {
			$outcome = Dispatcher::filter( 'automator_platform_trigger_subscription_restore', self::OUTCOME_NOT_APPLICABLE, $connection );
		} catch ( Throwable $e ) {
			automator_log( 'Registering app triggers for the ' . $connection->integration() . ' connection failed and will be retried: ' . $e->getMessage(), 'Trigger_Subscriptions', false );
			return false;
		}

		if ( ! in_array( $outcome, self::SETTLED, true ) ) {
			return false;
		}

		$current = $this->registry->get_by_id( $connection->id() );

		if ( null === $current ) {
			return true;
		}

		if ( $current->connection_id() !== $connection->connection_id() ) {
			return false;
		}

		$metadata = $current->metadata();
		unset( $metadata[ self::OWED ] );

		return $this->registry->replace_metadata( $current->id(), $metadata );
	}
}
