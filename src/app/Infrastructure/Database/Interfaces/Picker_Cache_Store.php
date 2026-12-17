<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Interfaces;

/**
 * Where the site keeps which caches hold each app's picker options, and when
 * the app's caches were last emptied ({@see \Uncanny_Automator\App\Infrastructure\Cache\Picker_Caches}).
 *
 * A cache is named with its kind: `transient:{name}` or `option:{name}`.
 *
 * @since 8.3.0
 */
interface Picker_Cache_Store {

	/**
	 * The caches the app declares in code, as the table holds them now.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return array<int, string>
	 */
	public function declared( string $integration ): array;

	/**
	 * Keep the caches the app declares in code alongside the ones kept before.
	 * Every request writes the same declared names, so a list another request
	 * writes at the same time holds them too.
	 *
	 * @param string             $integration The app's slug.
	 * @param array<int, string> $names       The kind-tagged names.
	 *
	 * @return array<int, string> The names the list did not hold before.
	 */
	public function declare( string $integration, array $names ): array;

	/**
	 * Record that a cache the app names at run time (a key per list, team or
	 * template) was written. One row per cache, written atomically, so two
	 * requests filing different caches at once both keep theirs.
	 *
	 * @param string $integration The app's slug.
	 * @param string $name        The kind-tagged name.
	 *
	 * @return void
	 */
	public function file( string $integration, string $name ): void;

	/**
	 * The run-time caches recorded for the app since they were last forgotten,
	 * read from the database.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return array<int, string>
	 */
	public function written( string $integration ): array;

	/**
	 * Forget run-time caches the app's purge emptied.
	 *
	 * @param string             $integration The app's slug.
	 * @param array<int, string> $names       The kind-tagged names.
	 *
	 * @return void
	 */
	public function forget( string $integration, array $names ): void;

	/**
	 * Record the app's latest purge.
	 *
	 * @param string $integration The app's slug.
	 * @param float  $at          When, a unix time with microseconds.
	 * @param string $id          Which purge it was.
	 *
	 * @return void
	 */
	public function stamp( string $integration, float $at, string $id ): void;

	/**
	 * The app's latest purge, read from the database: `at` and `id`; null when
	 * none was recorded.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return array{at: float, id: string}|null
	 */
	public function last_purge( string $integration ): ?array;
}
