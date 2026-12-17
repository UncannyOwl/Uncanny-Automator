<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Interfaces;

/**
 * A {@see Locked_Option_Store} whose values are shared across the sites of a network (user meta), so the lock that
 * serialises a change to one is named for what the value lives in, not for the current site's table prefix.
 *
 * @since 8.3.0
 */
interface Scoped_Lock_Store {

	/**
	 * A name for where the values live, the same on every site that shares them.
	 *
	 * @return string
	 */
	public function lock_scope(): string;
}
