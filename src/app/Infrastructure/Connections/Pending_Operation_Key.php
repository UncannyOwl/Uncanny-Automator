<?php
declare( strict_types=1 );

// phpcs:disable WordPress.DB.PreparedSQL -- The one query runs through $wpdb->prepare(); the only interpolated token is the table name.
namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

/**
 * The Idempotency-Key of a platform write that is under way.
 *
 * The platform's IdempotencyKey middleware records the answer to a key for
 * 24 hours, and replays it to every later request with that key and the
 * same body (the same key with another body is refused, 422
 * VALIDATION_ERROR). So a key must name one logical operation, never a
 * subject: a key derived from the connection or the token answers the next
 * registration or adoption of the same subject with the first one's answer,
 * however much changed in between (an unregister, a disconnect).
 *
 * A key is minted when the operation starts, `{operation}_` + 32 random hex
 * characters, and reused for its retries while the outcome is unknown, so a
 * retry after a timeout gets the answer of the attempt that ran instead of
 * running it (and charging for it) twice. Once the platform answered for
 * good the key is settled ({@see conclude()}): the next operation on the
 * subject gets a new one.
 *
 * A pending key belongs to one body. The caller fingerprints the request
 * fields that can change while the operation is pending; a different
 * fingerprint is a different operation and gets a new key.
 *
 * One option per pending operation, never autoloaded, holding the key, its
 * subject, its fingerprint and when it was minted. A key older than the
 * platform's 24 hours is never reused, and minting prunes every such key.
 *
 * An operation is ended one subject at a time ({@see settle()}), or every one
 * of a kind at once ({@see settle_every()}) when what ends it covers more than
 * one subject — Dropbox's "Enable triggers" switch is the integration's, so
 * turning it off ends every Dropbox registration under way, whichever
 * connection it was for and whether or not that connection can be resolved
 * right now.
 *
 * @since 8.0.0
 */
final class Pending_Operation_Key {

	/**
	 * Prefix of every pending key's option.
	 */
	private const PREFIX = 'automator_platform_operation_key_';

	/**
	 * How long the platform remembers a key.
	 */
	public const TTL_SECONDS = DAY_IN_SECONDS;

	/**
	 * Statuses under 500 that do not say how the operation ended: a timeout
	 * (408), the key still in progress or the request in conflict with one
	 * (409), locked (423), the vendor not answering (424), too early (425),
	 * throttled (429). The platform records none of them as the key's answer.
	 */
	private const UNKNOWN_OUTCOME_STATUSES = array( 408, 409, 423, 424, 425, 429 );

	/**
	 * The key for an operation on a subject: the pending one when its body
	 * is the same, otherwise a new one.
	 *
	 * @param string $operation        What is done, e.g. `adopt`, `register_webhooks`. Also the key's prefix.
	 * @param string $subject          What it is done to, e.g. `dropbox:{connection_id}`.
	 * @param string $body_fingerprint A hash of the request fields that can change while the operation is pending.
	 *
	 * @return string
	 * @throws \RuntimeException When the stored key cannot be read or written: no key is made up, so the operation is not sent under a new one.
	 */
	public function key_for( string $operation, string $subject, string $body_fingerprint ): string {

		$option = $this->option( $operation, $subject );
		$minted = false;
		$key    = sanitize_key( $operation ) . '_' . bin2hex( random_bytes( 16 ) );

		// Decided on the record the database holds now: a pending key another request minted is reused, so one
		// operation never goes out under two keys, and a read that did not answer mints nothing.
		$stored = ( new Locked_Option_Change() )->change(
			$option,
			static function ( $pending ) use ( $body_fingerprint, $subject, $key, &$minted ) {
				if ( is_array( $pending )
					&& isset( $pending['key'], $pending['fingerprint'], $pending['minted_at'] )
					&& $body_fingerprint === $pending['fingerprint']
					&& time() - (int) $pending['minted_at'] < self::TTL_SECONDS
				) {
					return $pending;
				}

				$minted = true;

				return array(
					'key'         => $key,
					'subject'     => $subject,
					'fingerprint' => $body_fingerprint,
					'minted_at'   => time(),
				);
			},
			array(),
			false
		);

		if ( $minted ) {
			$this->prune();
		}

		return (string) $stored['key'];
	}

	/**
	 * The operation is over: forget its key.
	 *
	 * @param string $operation What was done.
	 * @param string $subject   What it was done to.
	 *
	 * @return void
	 */
	public function settle( string $operation, string $subject ): void {

		automator_delete_option( $this->option( $operation, $subject ) );
	}

	/**
	 * Forget the key of an operation, only while it is the key given: an answer to an older key never ends the
	 * retry state of a newer one for the same subject.
	 *
	 * @param string $operation What was done.
	 * @param string $subject   What it was done to.
	 * @param string $key       The key the answer was for.
	 *
	 * @return void
	 */
	private function settle_key( string $operation, string $subject, string $key ): void {

		try {
			( new Locked_Option_Change() )->change(
				$this->option( $operation, $subject ),
				static function ( $pending ) use ( $key ) {
					return is_array( $pending ) && ( $pending['key'] ?? null ) === $key ? null : $pending;
				},
				array(),
				false
			);
		} catch ( \RuntimeException $unsettled ) {
			// The key stays: the next request for the same body reuses it, and the platform answers it again.
			unset( $unsettled );
		}
	}

	/**
	 * Every operation of a kind is over: forget the key of each one whose
	 * subject starts with `$subject_prefix`.
	 *
	 * The option name holds only a hash of the subject, so the subject is
	 * read from the stored value. A key stored before subjects were recorded
	 * carries none and is forgotten too: forgetting a key only makes the
	 * operation's next request a new one, never answered from another's
	 * record, so ending one too many is safe where ending one too few is not.
	 *
	 * @param string $operation      What was done, e.g. `register_webhooks`.
	 * @param string $subject_prefix Whose operations end, e.g. `dropbox:`.
	 *
	 * @return void
	 */
	public function settle_every( string $operation, string $subject_prefix ): void {

		$name_prefix = self::PREFIX . sanitize_key( $operation ) . '_';

		foreach ( $this->stored( $name_prefix ) as $name => $pending ) {
			// The name is exactly {prefix}{operation}_{md5}: an operation whose
			// name extends this one (`register_webhooks_v2`) is another kind.
			if ( 1 !== preg_match( '/\A[0-9a-f]{32}\z/', substr( $name, strlen( $name_prefix ) ) ) ) {
				continue;
			}

			// A key nobody could read ($pending null) ends with the rest: ending one too many is safe, one too few is not.
			$subject = is_array( $pending ) ? ( $pending['subject'] ?? null ) : null;
			if ( null === $subject || 0 === strpos( (string) $subject, $subject_prefix ) ) {
				automator_delete_option( $name );
			}
		}
	}

	/**
	 * Settle the operation when the platform's answer is definitive; keep its
	 * key for the retry otherwise.
	 *
	 * @param string $operation What was done.
	 * @param string $subject   What it was done to.
	 * @param int    $status    The answer's HTTP status, 0 when none arrived.
	 * @param string $key       The key the request was sent with; '' settles whatever key is pending.
	 *
	 * @return void
	 */
	public function conclude( string $operation, string $subject, int $status, string $key = '' ): void {

		if ( ! self::is_definitive( $status ) ) {
			return;
		}

		if ( '' === $key ) {
			$this->settle( $operation, $subject );
			return;
		}

		$this->settle_key( $operation, $subject, $key );
	}

	/**
	 * Whether an answer says how the operation ended: a 2xx, or a 4xx the
	 * platform gives for the request itself. Not a missing answer, a 5xx, or
	 * a 4xx that only says "not now".
	 *
	 * @param int $status The answer's HTTP status, 0 when none arrived.
	 *
	 * @return bool
	 */
	public static function is_definitive( int $status ): bool {

		if ( 200 <= $status && $status < 300 ) {
			return true;
		}

		return 400 <= $status && $status < 500 && ! in_array( $status, self::UNKNOWN_OUTCOME_STATUSES, true );
	}

	/**
	 * Remove every key the platform has forgotten.
	 *
	 * @return void
	 */
	private function prune(): void {

		foreach ( array_keys( $this->stored( self::PREFIX ) ) as $name ) {
			// Judged again on the row as it is under its lock: a key minted since the listing is not an expired one.
			try {
				( new Locked_Option_Change() )->change(
					$name,
					static function ( $pending ) {
						return ! is_array( $pending ) || time() - (int) ( $pending['minted_at'] ?? 0 ) >= self::TTL_SECONDS ? null : $pending;
					},
					array(),
					false
				);
			} catch ( \RuntimeException $unpruned ) {
				// Left for the next prune.
				unset( $unpruned );
			}
		}
	}

	/**
	 * Every pending key whose option name starts with `$name_prefix`.
	 *
	 * @param string $name_prefix An option-name prefix, at least {@see self::PREFIX}.
	 *
	 * @return array<string, mixed> Option name => stored value.
	 */
	private function stored( string $name_prefix ): array {

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; live state read, must not be cached.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->prefix}uap_options WHERE option_name LIKE %s",
				$wpdb->esc_like( $name_prefix ) . '%'
			)
		);

		$stored = array();
		foreach ( $names as $name ) {
			try {
				$stored[ (string) $name ] = automator_options()->get_option_strictly( (string) $name, array() );
			} catch ( \RuntimeException $unread ) {
				// Listed with no value: prune leaves it, a teardown ends it.
				$stored[ (string) $name ] = null;
				unset( $unread );
			}
		}

		return $stored;
	}

	/**
	 * @param string $operation What is done.
	 * @param string $subject   What it is done to.
	 *
	 * @return string The pending operation's option.
	 */
	private function option( string $operation, string $subject ): string {

		return self::PREFIX . sanitize_key( $operation ) . '_' . md5( $subject );
	}
}
