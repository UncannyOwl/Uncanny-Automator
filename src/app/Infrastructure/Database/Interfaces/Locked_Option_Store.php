<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Interfaces;

/**
 * Where an option {@see \Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change} changes is stored: Automator's own `uap_options` table
 * ({@see \Uncanny_Automator\App\Infrastructure\Database\Stores\Automator_Option_Store}) or WordPress's `wp_options` ({@see \Uncanny_Automator\App\Infrastructure\Database\Stores\Wp_Option_Store}).
 *
 * Every method works on the stored text (the serialized value), never on a cache. A store never takes a lock: the
 * change does.
 *
 * @since 8.3.0
 */
interface Locked_Option_Store {

	public const INSERT = 'insert';

	public const UPDATE = 'update';

	public const DELETE = 'delete';

	/**
	 * The stored text, from the database.
	 *
	 * @param string $option The option name.
	 *
	 * @return string|null The stored text; null when nothing is stored.
	 *
	 * @throws \RuntimeException When the database did not answer.
	 */
	public function read( string $option ): ?string;

	/**
	 * The value the stored text holds.
	 *
	 * @param string $raw    The stored text.
	 * @param string $option The option name.
	 *
	 * @return mixed
	 *
	 * @throws \RuntimeException When the text can't be read as a value, so nothing is written over it.
	 */
	public function decode( string $raw, string $option );

	/**
	 * The text a value is stored as.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	public function encode( $value ): string;

	/**
	 * The value WordPress would store for an update, after the filters it runs before it saves one (`pre_update_*`),
	 * run in its order with its arguments. {@see Locked_Option_Change} runs it inside the change, with the value read
	 * under the lock, and writes nothing when the result equals what is stored.
	 *
	 * @param string $option The option name.
	 * @param mixed  $value  The new value.
	 * @param mixed  $old    The stored value; false when none is stored, as core passes it.
	 *
	 * @return mixed The value to store; `$old` when a filter kept it as it was.
	 */
	public function filter_update( string $option, $value, $old );

	/**
	 * Store a value for an option nothing was stored for; fails when a row exists now.
	 *
	 * @param string $option   The option name.
	 * @param mixed  $value    The value to store.
	 * @param bool   $autoload Whether the option autoloads.
	 *
	 * @return bool Whether a row was added.
	 */
	public function insert( string $option, $value, bool $autoload ): bool;

	/**
	 * Replace the stored text only while it is still the text read.
	 *
	 * @param string $option The option name.
	 * @param mixed  $value  The value to store.
	 * @param string $raw    The stored text read.
	 *
	 * @return bool Whether a row was changed.
	 */
	public function update_if_unchanged( string $option, $value, string $raw ): bool;

	/**
	 * Delete the option only while it still holds the text read.
	 *
	 * @param string $option The option name.
	 * @param string $raw    The stored text read.
	 *
	 * @return bool Whether a row was deleted.
	 */
	public function delete_if_unchanged( string $option, string $raw ): bool;

	/**
	 * Drop every cached copy of the option.
	 *
	 * @param string $option The option name.
	 *
	 * @return void
	 */
	public function forget( string $option ): void;

	/**
	 * Tell the plugin a change was kept. {@see Locked_Option_Change} calls it after the change's lock is released, so
	 * a listener may change options itself.
	 *
	 * @param string $option The option name.
	 * @param string $kind   {@see self::INSERT}, {@see self::UPDATE} or {@see self::DELETE}.
	 * @param mixed  $before The value before the change; null for an insert.
	 * @param mixed  $after  The value now stored; null for a delete.
	 *
	 * @return void
	 */
	public function announce( string $option, string $kind, $before, $after ): void;
}
