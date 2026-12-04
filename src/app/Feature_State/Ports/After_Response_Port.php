<?php
/**
 * After-response work port.
 *
 * @package Uncanny_Automator
 * @since 8.1.2
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Feature_State\Ports;

/**
 * Runs work once the visitor has received the whole page.
 *
 * Not every host can send the page and keep the request running. A caller asks
 * can_run() first and does the work during the page when the answer is no.
 */
interface After_Response_Port {

	/**
	 * Check whether this host can send the page before running more work.
	 *
	 * @return bool
	 */
	public function can_run(): bool;

	/**
	 * Run the work after the page has been sent.
	 *
	 * @param callable $work Work that produces no output.
	 *
	 * @return void
	 *
	 * @throws \LogicException When can_run() is false.
	 */
	public function run( callable $work ): void;
}
