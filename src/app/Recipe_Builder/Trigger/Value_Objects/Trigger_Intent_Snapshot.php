<?php
/** Immutable ordered intent and its local retry obligation. @package Uncanny_Automator */
declare( strict_types=1 );

namespace Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape_Registry;

/** @since 8.3.0 */
final class Trigger_Intent_Snapshot {

	public const MAX_SEQUENCE = 9007199254740991;
	private array $data;

	/** @param array<string,mixed> $data Complete internal journal record, not request input. */
	public function __construct( array $data ) {
		$fields     = array( 'binding', 'token', 'generation', 'sequence', 'enabled', 'subscriptions', 'owed', 'attempts', 'next_at' );
		$configured = array_key_exists( 'targets', $data ) || array_key_exists( 'observed_targets', $data );
		if ( $configured ) {
			$fields = array_merge( $fields, array( 'targets', 'observed_targets' ) );
		}
		$refused = array_key_exists( 'refusal', $data );
		if ( $refused ) {
			$fields[] = 'refusal';
		}
		if ( count( $fields ) !== count( $data ) || array_diff( $fields, array_keys( $data ) ) ) {
			throw new \InvalidArgumentException( 'Incomplete trigger intent snapshot.' );
		}
		if ( $refused ) {
			$data['refusal'] = self::canonical_refusal( $data['refusal'], $data['owed'] );
		}
		foreach ( array( 'binding', 'token', 'generation' ) as $key ) {
			if ( ! is_string( $data[ $key ] ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/', $data[ $key ] ) ) {
				throw new \InvalidArgumentException( 'Invalid trigger intent fence.' );
			}
		}
		if ( ( null !== $data['sequence'] && ( ! is_int( $data['sequence'] ) || 1 > $data['sequence'] || self::MAX_SEQUENCE < $data['sequence'] ) )
			|| ! is_bool( $data['enabled'] ) || ! is_bool( $data['owed'] )
			|| ! is_int( $data['attempts'] ) || 0 > $data['attempts'] || 4 < $data['attempts']
			|| ! is_int( $data['next_at'] ) || 0 > $data['next_at']
			|| ( $data['owed'] && ( null === $data['sequence'] || ( ! $configured && ! $data['enabled'] && array() !== $data['subscriptions'] ) ) )
			|| ( ! $data['owed'] && ( 0 !== $data['attempts'] || 0 !== $data['next_at'] ) ) ) {
			throw new \InvalidArgumentException( 'Invalid trigger intent progress.' );
		}
		$data['subscriptions'] = self::canonical_tuples( $data['subscriptions'] );
		if ( $configured ) {
			$data['targets']          = self::canonical_targets( $data['targets'] );
			$data['observed_targets'] = null === $data['observed_targets'] ? null : self::canonical_observed_targets( $data['observed_targets'] );
			if ( ! $data['enabled'] && array() !== $data['targets'] ) {
				throw new \InvalidArgumentException( 'Disabled configured intent requires an empty set.' );
			}
		}
		$this->data = array_replace( array_fill_keys( $fields, null ), $data );
	}

	/** @return string Exact persisted representation used by CAS, with no secrets. */
	public function json(): string {
		return json_encode( $this->data, JSON_THROW_ON_ERROR );
	}

	/** Corrupt or noncanonical bytes are not a missing journal. */
	public static function from_json( string $raw ): self {
		$data = json_decode( $raw, true, 512, JSON_THROW_ON_ERROR );
		if ( ! is_array( $data ) ) {
			throw new \InvalidArgumentException( 'Invalid trigger intent storage.' );
		}
		$snapshot = new self( $data );
		if ( $snapshot->json() !== $raw ) {
			throw new \InvalidArgumentException( 'Noncanonical trigger intent storage.' );
		}
		return $snapshot;
	}

	/**
	 * A new record with `$changes`. A refusal answers one deferred send, so it is kept only when `$changes` name it:
	 * any other change is a new record without it.
	 *
	 * @param array<string,mixed> $changes Validated by the new immutable instance.
	 */
	public function with( array $changes ): self {
		$data = $this->data;
		unset( $data['refusal'] );
		$data = array_replace( $data, $changes );
		if ( array_key_exists( 'refusal', $data ) && null === $data['refusal'] ) {
			unset( $data['refusal'] );
		}
		return new self( $data );
	}

	/**
	 * The platform's refusal of this owed operation's last send, while its retry waits: `status` and `type`. Null when
	 * the last send was not refused.
	 *
	 * @since 8.3.0
	 *
	 * @return array{status:int,type:string}|null
	 */
	public function refusal(): ?array {
		return $this->data['refusal'] ?? null;
	}

	/**
	 * A refusal as the record keeps it: a 4xx status and the platform's error type, on an owed operation only.
	 *
	 * @param mixed $refusal The refusal.
	 * @param mixed $owed    Whether the operation is owed.
	 * @return array{status:int,type:string}
	 */
	private static function canonical_refusal( $refusal, $owed ): array {
		if ( true !== $owed || ! is_array( $refusal ) || 2 !== count( $refusal )
			|| ! is_int( $refusal['status'] ?? null ) || 400 > $refusal['status'] || 499 < $refusal['status']
			|| ! is_string( $refusal['type'] ?? null ) || 1 !== preg_match( '/\A[A-Z][A-Z0-9_]{0,63}\z/', $refusal['type'] ) ) {
			throw new \InvalidArgumentException( 'Invalid trigger intent refusal.' );
		}
		return array(
			'status' => $refusal['status'],
			'type'   => $refusal['type'],
		);
	}
	/** @return string Binding namespace. */
	public function binding_key(): string {
		return $this->data['binding'];
	}
	/** @return string Local observation/CAS token, not the HTTP replay key. */
	public function token(): string {
		return $this->data['token'];
	}
	/** @return string Platform-issued opaque generation. */
	public function generation(): string {
		return $this->data['generation'];
	}
	/** @return int|null Last ordered sequence, or an observed empty floor. */
	public function sequence(): ?int {
		return $this->data['sequence'];
	}
	/** @return bool Current snapshot's switch. An observation does not enable anything. */
	public function enabled(): bool {
		return $this->data['enabled'];
	}
	/** @return list<array{event_type:string,scope_kind:string,scope_id:string}> */
	public function subscriptions(): array {
		return $this->data['subscriptions'];
	}
	/** @return bool Whether the immutable HTTP payload uses configured targets. */
	public function is_configured(): bool {
		return array_key_exists( 'targets', $this->data );
	}
	/** @return array Canonical desired client-key/config/event entries. */
	public function targets(): array {
		return $this->data['targets'] ?? array();
	}
	/** @return array|null Last validated server mapping, never desired-state authority. */
	public function observed_targets(): ?array {
		return $this->data['observed_targets'] ?? null;
	}
	/** @return bool Whether this exact snapshot remains owed. */
	public function is_owed(): bool {
		return $this->data['owed'];
	}
	/** @return int Saturated retry rung. */
	public function attempts(): int {
		return $this->data['attempts'];
	}
	/** @return int Absolute retry time; zero for an observation/settled snapshot. */
	public function next_at(): int {
		return $this->data['next_at'];
	}

	/** @param mixed $tuples Complete protocol tuple list. @return list<array{event_type:string,scope_kind:string,scope_id:string}> */
	public static function canonical_tuples( $tuples ): array {
		if ( ! is_array( $tuples ) || array_values( $tuples ) !== $tuples || 256 < count( $tuples ) ) {
			throw new \InvalidArgumentException( 'Invalid complete trigger intent set.' );
		}
		$canonical = array();
		foreach ( $tuples as $tuple ) {
			if ( ! is_array( $tuple ) || 3 !== count( $tuple ) ) {
				throw new \InvalidArgumentException( 'Invalid trigger intent tuple.' );
			}
			$row = array();
			foreach ( array( 'event_type', 'scope_kind', 'scope_id' ) as $field ) {
				$value = $tuple[ $field ] ?? null;
				if ( ! is_string( $value ) || '' === $value || 255 < strlen( $value ) || 1 === preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
					throw new \InvalidArgumentException( 'Invalid trigger intent identifier.' );
				}
				$row[ $field ] = $value;
			}
			$canonical[ json_encode( $row, JSON_THROW_ON_ERROR ) ] = $row;
		}
		ksort( $canonical, SORT_STRING );
		return array_values( $canonical );
	}

	/**
	 * The complete configured payload, canonical. How many targets it holds, and how many events one target and the
	 * whole set name, are the platform's `trigger_limits`, which each app's target builder keeps to from the listing
	 * ({@see \Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits}): the record
	 * keeps no copy of a figure, so a set saved under a higher one still reads back.
	 *
	 * @param mixed $targets Complete configured payload, not server IDs.
	 * @return array
	 */
	public static function canonical_targets( $targets ): array {
		if ( ! is_array( $targets ) || array_values( $targets ) !== $targets ) {
			throw new \InvalidArgumentException( 'Invalid configured trigger targets.' );
		}
		$canonical = array();
		foreach ( $targets as $target ) {
			if ( ! self::fields( $target, array( 'client_target_key', 'configuration', 'event_types' ) ) || ! self::is_label( $target['client_target_key'] ) ) {
				throw new \InvalidArgumentException( 'Invalid configured trigger targets.' );
			}
			$key = $target['client_target_key'];
			if ( isset( $canonical[ $key ] ) ) {
				throw new \InvalidArgumentException( 'Duplicate configured trigger target key.' );
			}
			$canonical[ $key ] = array(
				'client_target_key' => $key,
				'configuration'     => Trigger_Target_Shape_Registry::canonical( $target['configuration'] ),
				'event_types'       => self::canonical_labels( $target['event_types'], false ),
			);
		}
		ksort( $canonical, SORT_STRING );
		return array_values( $canonical );
	}

	/**
	 * Validated observations remain distinct from desired input. Each target needs its
	 * five keys; any other key the platform adds (a state, a reason) is dropped, so a
	 * stored observation never changes when only a target's state does.
	 *
	 * @param mixed $targets The platform's targets.
	 * @return array
	 */
	public static function canonical_observed_targets( $targets ): array {
		if ( ! is_array( $targets ) || array_values( $targets ) !== $targets ) {
			throw new \InvalidArgumentException( 'Invalid configured trigger observation.' );
		}
		$desired  = array();
		$metadata = array();
		$ids      = array();
		foreach ( $targets as $target ) {
			if ( ! self::has_fields( $target, array( 'client_target_key', 'configuration', 'event_types', 'target_id', 'config_revision' ) )
				|| ! self::is_label( $target['client_target_key'] ) || ! is_string( $target['target_id'] )
				|| 1 !== preg_match( '/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i', $target['target_id'] )
				|| ! is_int( $target['config_revision'] ) || 1 > $target['config_revision']
				|| in_array( strtolower( $target['target_id'] ), $ids, true ) ) {
				throw new \InvalidArgumentException( 'Invalid configured trigger observation.' );
			}
			$ids[]                                    = strtolower( $target['target_id'] );
			$desired[]                                = array_intersect_key( $target, array_flip( array( 'client_target_key', 'configuration', 'event_types' ) ) );
			$metadata[ $target['client_target_key'] ] = array(
				'target_id'       => $target['target_id'],
				'config_revision' => $target['config_revision'],
			);
		}
		return array_map(
			static function ( array $target ) use ( $metadata ): array {
				return $target + $metadata[ $target['client_target_key'] ];
			},
			self::canonical_targets( $desired )
		);
	}

	/** @param mixed $value Exact metadata keys, without permissive input coercion. */
	private static function fields( $value, array $fields ): bool {
		return is_array( $value ) && count( $fields ) === count( $value ) && ! array_diff( $fields, array_keys( $value ) );
	}
	/** @param mixed $value At least these keys; the caller keeps only them. */
	private static function has_fields( $value, array $fields ): bool {
		return is_array( $value ) && ! array_diff( $fields, array_keys( $value ) );
	}
	/**
	 * Bound exact UTF-8 metadata without trimming it: 1 to 255 bytes, no control
	 * character. A shape bounds its own labels with it.
	 *
	 * @param mixed $value The value.
	 * @return bool
	 */
	public static function is_label( $value ): bool {
		return is_string( $value ) && '' !== $value && 255 >= strlen( $value )
			&& 1 === preg_match( '//u', $value ) && 0 === preg_match( '/[\x00-\x1f\x7f]/', $value );
	}
	/**
	 * Canonicalize the bounded set of labels, sorted in byte order. A shape that
	 * holds a set (Sheets' key and watched headers) canonicalizes it with this.
	 *
	 * @param mixed $values The value.
	 * @param bool $reject_duplicates Whether a repeated label is invalid, rather than dropped.
	 * @param int|null $max The most labels the set may hold, a shape's own bound; null for none (a target's events,
	 *                      whose bound is the platform's listed `events_per_target`).
	 * @return array
	 * @throws \InvalidArgumentException When the set is empty, too large or holds what is no label.
	 */
	public static function canonical_labels( $values, bool $reject_duplicates, ?int $max = null ): array {
		if ( ! is_array( $values ) || array_values( $values ) !== $values || array() === $values || ( null !== $max && $max < count( $values ) ) ) {
			throw new \InvalidArgumentException( 'Invalid configured trigger labels.' );
		}
		foreach ( $values as $value ) {
			if ( ! self::is_label( $value ) ) {
				throw new \InvalidArgumentException( 'Invalid configured trigger labels.' );
			}
		}
		$unique = array_values( array_unique( $values ) );
		if ( $reject_duplicates && count( $unique ) !== count( $values ) ) {
			throw new \InvalidArgumentException( 'Duplicate configured trigger labels.' );
		}
		sort( $unique, SORT_STRING );
		return $unique;
	}
}
