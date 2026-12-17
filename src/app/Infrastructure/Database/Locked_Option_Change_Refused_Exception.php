<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database;

/**
 * A change was refused by the filters WordPress runs before it saves a value, or by the caller's own check of the
 * filtered value ({@see Locked_Option_Change::change()}). Nothing was written, and the call never returns as if it had:
 * a caller that treats a normal return as a confirmed write stays right. It is a {@see Locked_Option_Change_Busy_Exception},
 * so every caller that handles "not changed now" handles it.
 *
 * @since 8.3.0
 */
class Locked_Option_Change_Refused_Exception extends Locked_Option_Change_Busy_Exception {
}
