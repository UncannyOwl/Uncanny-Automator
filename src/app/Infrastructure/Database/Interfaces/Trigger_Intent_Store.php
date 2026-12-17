<?php
/** Atomic persistence for dormant trigger intent. @package Uncanny_Automator */
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Interfaces;

use Uncanny_Automator\App\Infrastructure\Connections\Identity_Handover;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Binding;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/** @since 8.3.0 */
interface Trigger_Intent_Store {

	/** Fresh active-binding/site-scoped read; null means absent/ineligible, failures throw. */
	public function read( Trigger_Intent_Binding $binding ): ?Trigger_Intent_Snapshot;

	/** Exact prior bytes and current binding arbitrate once. Null before means insert only. */
	public function compare_exchange( Trigger_Intent_Binding $binding, ?Trigger_Intent_Snapshot $before, Trigger_Intent_Snapshot $after ): bool;

	/**
	 * The platform moved the connection to another identity and kept its id:
	 * the row exactly at `$from` takes `$to`'s identity in the same statement
	 * that carries its journal, when it has one, from `$from` to `$to`, bytes
	 * unchanged but for the binding and a fresh token. At no moment does the
	 * row's binding read no journal. True once the row is at `$to`; false when
	 * it is at neither (another writer moved it). Failures throw.
	 *
	 * With a handover, another row of the app holds the new identity: in the
	 * store's own transaction that row retires, not on the platform, and gives
	 * the identity up (and its default flag, to this row) before this row takes
	 * it, so no other session sees both rows or neither holding it. True only
	 * once both happened; false, with nothing changed, when the holder no
	 * longer holds the identity as named or the row is no longer at `$from`.
	 *
	 * @param Trigger_Intent_Binding $from     The row's binding now.
	 * @param Trigger_Intent_Binding $to       The same binding with the new identity.
	 * @param Identity_Handover|null $handover The row of the same app that holds the new identity, if one does.
	 * @return bool
	 * @throws \InvalidArgumentException When `$to` differs from `$from` in anything but the identity, or the handover is not another row of the app giving up `$to`'s identity.
	 * @throws \RuntimeException When storage is unavailable or a caller transaction is open.
	 * @since 8.3.0
	 */
	public function rebind_identity( Trigger_Intent_Binding $from, Trigger_Intent_Binding $to, ?Identity_Handover $handover = null ): bool;
}
