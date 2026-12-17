<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use RuntimeException;

/**
 * The list of picked Google files could not take a change now
 * ({@see Google_Picked_Files}): another request held it longer than a write
 * waits, or the database did not keep the write. Nothing was changed; trying
 * again can.
 *
 * @since 8.3.0
 */
final class Google_Picked_Files_Busy_Exception extends RuntimeException {
}
