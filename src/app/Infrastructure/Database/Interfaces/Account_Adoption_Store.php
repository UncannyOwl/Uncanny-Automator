<?php
/** Durable local intent for account adoption. @package Uncanny_Automator */
declare(strict_types=1);

namespace Uncanny_Automator\App\Infrastructure\Database\Interfaces;

interface Account_Adoption_Store {

	/** Existing intent only; unlike operation(), this never starts adoption. */
	public function operation_id( string $app ): ?string;

	/** Start once, or recover the same operation. A stopped or changed context returns null. */
	public function operation( string $app, string $fingerprint ): ?string;

	/** Record a proved result only while its original intent still owns this app. */
	public function confirm( string $app, string $operation, string $fingerprint, string $connection ): bool;

	/** Read the locally authorized connection, bypassing all option caches. */
	public function connection( string $app, string $fingerprint ): ?string;

	/** Disable local adoption before sending cancellation, keeping the connection it named; return the operation to cancel. */
	public function cancel( string $app ): string;

	/**
	 * Fence only the original intent after a terminal answer or a context change.
	 * A terminal answer's outcome is kept as the stop's reason; a context change
	 * gives none. An intent already fenced keeps the reason it has.
	 *
	 * @param string $reason The answer's outcome, a lowercase name; '' for none.
	 */
	public function stop( string $app, string $operation, string $fingerprint, string $reason = '' ): bool;

	/**
	 * Why the platform ended this context's intent: the reason its stop kept.
	 * Null while the intent is live, when it ended without one (a disconnect, a
	 * context change), or for another context. It authorizes nothing.
	 *
	 * @since 8.3.0
	 */
	public function stop_reason( string $app, string $fingerprint ): ?string;

	/** The operation whose remote cancellation is still owed, if any. */
	public function cancellation( string $app ): ?string;

	/**
	 * A pending or confirmed operation, which a disconnect must cancel on the
	 * platform. Never starts or replaces one.
	 *
	 * @since 8.3.0
	 */
	public function live_operation( string $app ): ?string;

	/**
	 * The connection a cancelling or cancelled intent had confirmed, if any. It
	 * authorizes nothing; it names the row the cancellation retires.
	 *
	 * @since 8.3.0
	 */
	public function fenced_connection( string $app ): ?string;

	/**
	 * Connection sync moved the intent's connection to a new id for the same
	 * account: a confirmed or fenced intent naming exactly the old id names the
	 * new one. Anything else is left as it is. Connection sync calls it before
	 * the row takes the new id, so a follow that throws leaves the row on the
	 * old one for the next sync.
	 *
	 * @since 8.3.0
	 *
	 * @return bool Whether the intent named the old id and now names the new one.
	 *
	 * @throws \RuntimeException When storage is unavailable or invalid, or the intent kept changing.
	 * @throws \InvalidArgumentException When the new connection id is empty or the app slug is not one.
	 */
	public function follow( string $app, string $previous_connection, string $connection ): bool;

	/**
	 * Lift the fence of a cancelling operation the platform answered it did not
	 * cancel: back to confirmed with the connection it named, or to pending when
	 * it named none. Only the same operation, still cancelling, and never one a
	 * platform answer stopped (it keeps a reason). Anything else returns false.
	 *
	 * @since 8.3.0
	 */
	public function reopen( string $app, string $operation ): bool;
	/** Settle only the cancellation acknowledged by the platform. */
	public function acknowledge_cancel( string $app, string $operation ): bool;

	/**
	 * Count one cancellation request for the operation, before it is sent.
	 *
	 * @since 8.3.0
	 */
	public function note_cancel_sent( string $app, string $operation ): bool;

	/**
	 * One cancellation request was refused (it applied nothing); the operation reopens only when `$reopen` asks and
	 * every request sent for it was refused.
	 *
	 * @since 8.3.0
	 *
	 * @return bool Whether the operation was reopened.
	 */
	public function note_cancel_refused( string $app, string $operation, bool $reopen ): bool;

	/** Explicit reconnect only: replace a confirmed cancellation with a new intent. */
	public function restart( string $app, string $cancelled_operation, string $fingerprint ): ?string;

	/** After a stale answer only: replace that pending operation with a fresh pending one. Anything else returns null. */
	public function renew( string $app, string $stale_operation, string $fingerprint ): ?string;

	/**
	 * A validated sign-in to the account of a revoked connection, which left that
	 * connection's take-over live: replace that pending or confirmed operation
	 * with a fresh pending one for the new grant, with no cancellation, so the
	 * platform restores the revoked account's connections to it. A fenced
	 * operation is never superseded; anything else returns null.
	 *
	 * @since 8.3.0
	 */
	public function supersede( string $app, string $live_operation, string $fingerprint ): ?string;
}
