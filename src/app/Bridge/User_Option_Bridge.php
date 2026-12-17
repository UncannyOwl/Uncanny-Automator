<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Bridge;

/**
 * A user's own setting on this site: WordPress user options, blog-prefixed
 * on multisite so each site keeps its own (src/app/CLAUDE.md Rule 4).
 *
 * @since 8.0.0
 */
interface User_Option_Bridge {

	/**
	 * @param int    $user_id The user.
	 * @param string $key     The option.
	 *
	 * @return mixed The stored value; false when there is none.
	 */
	public function get( int $user_id, string $key );

	/**
	 * @param int    $user_id The user.
	 * @param string $key     The option.
	 * @param mixed  $value   The value.
	 *
	 * @return void
	 */
	public function update( int $user_id, string $key, $value ): void;

	/**
	 * Change a user's option from what the database holds now, under one lock, written only while it still holds what
	 * was read ({@see \Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change::change_meta()}).
	 *
	 * @param int      $user_id The user.
	 * @param string   $key     The option.
	 * @param callable $change  Takes the stored value (null when none) and returns the new one.
	 *
	 * @return void
	 *
	 * @throws \RuntimeException When the option could not be read or kept; nothing was changed.
	 */
	public function change( int $user_id, string $key, callable $change ): void;
}
