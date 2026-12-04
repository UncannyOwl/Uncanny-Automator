<?php
/**
 * Allocation observation port.
 *
 * @package Uncanny_Automator
 * @since 8.1.2
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Feature_State\Ports;

/**
 * Tells the application how old the stored allocation observation is.
 *
 * The application decides when a new observation is due. It reads only the
 * age through this port, so it needs neither WordPress nor the cache layout.
 */
interface Allocation_Observation_Port {

	/**
	 * Get the age of the observation stored for the selected license.
	 *
	 * @return int|null Seconds since this site stored it, or null when there is
	 *                  no observation the feature policy could read.
	 */
	public function age_in_seconds(): ?int;
}
