<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database;

use RuntimeException;

/**
 * An option could not be changed now ({@see Locked_Option_Change}): another request held its lock longer than a
 * change waits, the change was started inside another change, or the database did not keep the write. Nothing was
 * changed; trying again can.
 *
 * @since 8.3.0
 */
class Locked_Option_Change_Busy_Exception extends RuntimeException {
}
