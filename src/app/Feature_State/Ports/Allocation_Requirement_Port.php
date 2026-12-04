<?php
/**
 * Allocation requirement port.
 *
 * @package Uncanny_Automator
 * @since 8.1.2
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Feature_State\Ports;

/**
 * Tells the application whether this site's license reads an allocation.
 *
 * Some license situations are decided from local facts alone. A site in one of
 * them has no use for an allocation observation, however old the last one is.
 */
interface Allocation_Requirement_Port {

	/**
	 * Check whether the feature policy reads an allocation for this site.
	 *
	 * @return bool
	 *
	 * @throws \RuntimeException When the local license facts cannot be read.
	 */
	public function reads_allocation(): bool;
}
