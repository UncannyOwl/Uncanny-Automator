<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;

/**
 * Current platform intent, or typed evidence of an unanswered request.
 *
 * This transport result does not decide retries or clear locally owed work.
 * A known state can supersede the caller's write. `enabled` says whether
 * intent is on; `status` is the platform's word for it (today `pending` or
 * `off`, later others such as `seeding`), shown and never decided on. Neither
 * means that a provider watch exists or a scan has succeeded.
 *
 * A configured target may carry more than its five keys. Its `status` (whether
 * the platform watches it, and why not) is reported by target_states() for
 * display; no extra key ever enters targets(), so the journal's stored
 * observation does not change when only a target's status does.
 *
 * @since 8.3.0
 */
final class Trigger_Intent_Result {

	/** @var array<string, mixed>|null */
	private $state;

	/** @var int */
	private $status;

	/** @var string */
	private $error_type;

	/** @var int */
	private $retry_after;

	/** @var array<string, Trigger_Target_Status> */
	private $target_states;

	/**
	 * @param array<string, mixed>|null $state Validated wire state.
	 * @param int                      $status Envelope status, zero when unknown.
	 * @param string                   $error_type Typed failure only, never description matching.
	 * @param int                      $retry_after Retry-After seconds supplied by the transport.
	 * @param array<string, Trigger_Target_Status> $target_states Display-only statuses of a known configured answer, by client_target_key.
	 */
	private function __construct( ?array $state, int $status, string $error_type, int $retry_after, array $target_states = array() ) {
		$this->state         = $state;
		$this->status        = $status;
		$this->error_type    = $error_type;
		$this->retry_after   = $retry_after;
		$this->target_states = $target_states;
	}

	/**
	 * @param array<string, mixed> $response Platform_Http envelope.
	 * @param bool $include_targets Require the explicitly requested configured observation.
	 * @return self
	 */
	public static function from_response( array $response, bool $include_targets = false ): self {
		$status   = isset( $response['statusCode'] ) && is_int( $response['statusCode'] ) ? $response['statusCode'] : 0;
		$state    = 200 === $status && isset( $response['data'] ) && is_array( $response['data'] ) ? self::validated_state( $response['data'] ) : null;
		$statuses = array();
		if ( null !== $state && $include_targets ) {
			$state    = self::configured_state( $state, $response['data']['targets'] ?? null );
			$statuses = null === $state ? array() : self::statuses( $response['data']['targets'] );
		}
		$type  = $response['error']['type'] ?? $response['data']['error']['type'] ?? '';
		$retry = $response['retryAfter'] ?? 0;
		return new self( $state, $status, is_string( $type ) ? $type : '', is_int( $retry ) ? max( 0, $retry ) : 0, $statuses );
	}

	/** @return bool Whether the platform supplied a complete current state. */
	public function is_known(): bool {
		return null !== $this->state;
	}

	/** @return array<string, mixed>|null Current state, including nullable client_sequence and superseded. */
	public function state(): ?array {
		return $this->state;
	}
	/** @return bool Whether this known result includes an explicitly requested mapping. */
	public function is_configured(): bool {
		return null !== $this->state && array_key_exists( 'targets', $this->state );
	}
	/** @return array|null Bounded server observation, never a resource access proof. */
	public function targets(): ?array {
		return $this->state['targets'] ?? null;
	}

	/**
	 * The `status` the platform gave each target, for display only, keyed by
	 * client_target_key. A target without a readable status (none sent, or a
	 * state this release does not know) is absent.
	 *
	 * @since 8.3.0
	 * @return array<string, Trigger_Target_Status>
	 */
	public function target_states(): array {
		return $this->target_states;
	}

	/** @return int Envelope status, zero when unknown. */
	public function http_status(): int {
		return $this->status;
	}

	/** @return string Platform error type, empty when absent. */
	public function error_type(): string {
		return $this->error_type;
	}

	/** @return int Nonnegative retry pacing; the caller owns scheduling. */
	public function retry_after(): int {
		return $this->retry_after;
	}

	/**
	 * @param array<string, mixed> $data Untrusted decoded state.
	 * @return array<string, mixed>|null
	 */
	private static function validated_state( array $data ): ?array {
		$fields = array( 'generation', 'client_sequence', 'revision', 'enabled', 'status', 'subscriptions', 'superseded' );
		foreach ( $fields as $field ) {
			if ( ! array_key_exists( $field, $data ) ) {
				return null;
			}
		}
		if ( ! is_string( $data['generation'] ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/', $data['generation'] )
			|| ( null !== $data['client_sequence'] && ( ! is_int( $data['client_sequence'] ) || 1 > $data['client_sequence'] || 9007199254740991 < $data['client_sequence'] ) )
			|| ! is_int( $data['revision'] ) || 0 > $data['revision']
			|| ! is_bool( $data['enabled'] ) || ! is_bool( $data['superseded'] )
			|| ! self::word( $data['status'] )
			|| ! self::valid_subscriptions( $data['subscriptions'] ) ) {
			return null;
		}

		// Off can retain tuples after a legacy override; report the platform's truth.
		return array_intersect_key( $data, array_flip( $fields ) );
	}

	/**
	 * A status or state word: what the platform names it, never what this release decides by.
	 *
	 * @param mixed $value Untrusted decoded value.
	 * @return bool
	 */
	private static function word( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/\A[a-z_]{1,64}\z/', $value );
	}

	/**
	 * The readable `status` of each target of an answer already validated as known.
	 *
	 * @param array $targets Raw decoded targets, each holding the five known keys.
	 * @return array<string, Trigger_Target_Status>
	 */
	private static function statuses( array $targets ): array {
		$statuses = array();
		foreach ( $targets as $target ) {
			$status = Trigger_Target_Status::from_wire( $target['status'] ?? null );
			if ( null !== $status ) {
				$statuses[ $target['client_target_key'] ] = $status;
			}
		}
		return $statuses;
	}

	/**
	 * @param mixed $subscriptions Untrusted decoded tuple list.
	 * @return bool
	 */
	private static function valid_subscriptions( $subscriptions ): bool {
		if ( ! is_array( $subscriptions ) || array_values( $subscriptions ) !== $subscriptions || 256 < count( $subscriptions ) ) {
			return false;
		}
		foreach ( $subscriptions as $tuple ) {
			if ( ! is_array( $tuple ) || 3 !== count( $tuple ) ) {
				return false;
			}
			foreach ( array( 'event_type', 'scope_kind', 'scope_id' ) as $field ) {
				$value = $tuple[ $field ] ?? null;
				if ( ! is_string( $value ) || '' === $value || 255 < strlen( $value ) || 1 === preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
					return false;
				}
			}
		}
		return true;
	}
	/**
	 * Configured state.
	 *
	 * @param array $state The state.
	 * @param mixed $targets The target.
	 * @return array|null
	 */
	private static function configured_state( array $state, $targets ): ?array {
		try {
			$targets = Trigger_Intent_Snapshot::canonical_observed_targets( $targets );
			if ( ! $state['enabled'] && array() !== $targets ) {
				return null;
			}
			if ( $state['enabled'] && ! $state['superseded'] ) {
				$tuples = array();
				foreach ( $targets as $target ) {
					foreach ( $target['event_types'] as $event ) {
						$tuples[] = array(
							'event_type' => $event,
							'scope_kind' => 'registered_target',
							'scope_id'   => $target['target_id'],
						);
					}
				}
				if ( Trigger_Intent_Snapshot::canonical_tuples( $tuples ) !== Trigger_Intent_Snapshot::canonical_tuples( $state['subscriptions'] ) ) {
					return null;
				}
			}
			return $state + array( 'targets' => $targets );
		} catch ( \InvalidArgumentException $failure ) {
			return null;
		}
	}
}
