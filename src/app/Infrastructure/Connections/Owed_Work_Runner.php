<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * Whatever performs a kind of owed work ({@see Owed_Work}) on every request, without the app that owes it being loaded.
 *
 * A runner is built with no arguments, by the class name {@see Owed_Work_Runners} keeps while the work is owed, and
 * only when the work is due.
 *
 * @since 8.3.0
 */
interface Owed_Work_Runner {

	/**
	 * Perform the owed work: the WP-Cron event's run.
	 *
	 * @return void
	 */
	public function run();

	/**
	 * Perform the owed work on an administrator's page, for a site whose WP-Cron does not run. The runner decides
	 * whether the request may.
	 *
	 * @return void
	 */
	public function on_admin();
}
