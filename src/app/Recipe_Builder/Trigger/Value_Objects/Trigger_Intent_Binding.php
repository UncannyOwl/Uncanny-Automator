<?php
/** Exact non-secret local binding of a trigger-intent journal. @package Uncanny_Automator */
declare( strict_types=1 );

namespace Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects;

/** @since 8.3.0 */
final class Trigger_Intent_Binding {

	private array $values;

	/**
	 * No signature belongs here: rotating proof does not change a binding. The integration is the platform's slug,
	 * by the platform's own rule, hyphen included (`constant-contact`).
	 */
	public function __construct( int $local_id, string $integration, string $connection_id, string $identity_id, string $site_uuid ) {
		if ( 1 > $local_id || 1 !== preg_match( '/\A[a-z][a-z0-9_-]{0,63}\z/', $integration ) ) {
			throw new \InvalidArgumentException( 'Invalid trigger intent binding.' );
		}
		foreach ( array( $connection_id, $identity_id, $site_uuid ) as $value ) {
			if ( '' === $value || 255 < strlen( $value ) || 1 === preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
				throw new \InvalidArgumentException( 'Invalid trigger intent binding identifier.' );
			}
		}
		$this->values = array(
			'local_id' => $local_id,
			'integration' => $integration,
			'connection_id' => $connection_id,
			'identity_id' => $identity_id,
			'site_uuid' => $site_uuid,
		);
		json_encode( $this->values, JSON_THROW_ON_ERROR );
	}

	/** @return int Local registry row. */
	public function local_id(): int {
		return $this->values['local_id'];
	}

	/** @return array{local_id:int,integration:string,connection_id:string,identity_id:string,site_uuid:string} */
	public function values(): array {
		return $this->values;
	}

	/** @return string Stable exact-binding namespace, never an authorization proof. */
	public function key(): string {
		return hash( 'sha256', json_encode( $this->values, JSON_THROW_ON_ERROR ) );
	}
}
