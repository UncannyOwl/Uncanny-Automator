<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

/**
 * The runners of the work apps owe, registered on every request from what is owed.
 *
 * Work an app owes (an empty trigger intent after its last live recipe is unpublished or deleted) is sent by a
 * WP-Cron event or an administrator's page, and that request may load no integration at all: targeted loading
 * includes an integration only for its live recipes. So the work is never run from the integration. While work with a
 * runner ({@see Owed_Work}'s third argument) is owed, it is enrolled here, in one autoloaded option that holds, by the
 * work's name, its cron hook and its runner's class. Core registers the hooks of what is enrolled on every request
 * ({@see register()}), and a request with nothing owed reads that one cached option and registers nothing.
 *
 * Work settled by any path is dismissed with it ({@see Owed_Work::settle()}); an entry whose work is no longer owed
 * is dropped on an administrator's page.
 *
 * @since 8.3.0
 */
final class Owed_Work_Runners {

	/**
	 * The autoloaded option that holds what is enrolled.
	 */
	public const OPTION = 'automator_platform_owed_work_runners';

	/**
	 * How often a change that the lock or the database refused is tried again.
	 */
	private const WRITE_TRIES = 3;

	/**
	 * Register the cron hook of each enrolled work and, when any is enrolled, the administrator's page run.
	 *
	 * @return void
	 */
	public function register(): void {

		$entries = $this->usable( $this->read() );
		if ( array() === $entries ) {
			return;
		}

		foreach ( $entries as $name => $entry ) {
			add_action(
				$entry['hook'],
				static function () use ( $name, $entry ): void {
					if ( ( new Owed_Work( $name, $entry['hook'] ) )->is_due() ) {
						( new $entry['runner']() )->run();
					}
				}
			);
		}

		add_action(
			'admin_init',
			function () use ( $entries ): void {
				foreach ( $entries as $name => $entry ) {
					$owed = new Owed_Work( $name, $entry['hook'] );
					if ( ! $owed->is_owed() ) {
						$this->dismiss( $name );
					} elseif ( $owed->is_due() ) {
						( new $entry['runner']() )->on_admin();
					}
				}
			}
		);
	}

	/**
	 * Keep the work's runner registered on every request until the work is settled.
	 *
	 * @param string $name   The work's name.
	 * @param string $hook   Its cron hook.
	 * @param string $runner The class of its {@see Owed_Work_Runner}.
	 *
	 * @return bool Whether the work is enrolled when this returns.
	 */
	public function enroll( string $name, string $hook, string $runner ): bool {

		$entry = array(
			'hook'   => $hook,
			'runner' => $runner,
		);

		if ( ( $this->read()[ $name ] ?? null ) === $entry ) {
			return true;
		}

		return $this->write(
			static function ( array $entries ) use ( $name, $entry ): array {
				$entries[ $name ] = $entry;

				return $entries;
			}
		);
	}

	/**
	 * The work is settled: its runner need not be registered.
	 *
	 * @param string $name The work's name.
	 *
	 * @return void
	 */
	public function dismiss( string $name ): void {

		if ( ! array_key_exists( $name, $this->read() ) ) {
			return;
		}

		$this->write(
			static function ( array $entries ) use ( $name ): array {
				unset( $entries[ $name ] );

				return $entries;
			}
		);
	}

	/**
	 * Change the index under its lock, from what the database holds now ({@see Locked_Option_Change}): a request that
	 * enrolls other work at the same time has its change kept too. A change the lock or the database refuses is tried
	 * again, then given up on with nothing written: the caller says so to its own caller ({@see enroll()}).
	 *
	 * The index stays autoloaded, and an empty one stays stored: {@see register()} reads it on every request.
	 *
	 * @param callable(array): array $change Returns the index with the change made.
	 *
	 * @return bool Whether the change was made.
	 */
	private function write( callable $change ): bool {

		for ( $try = 1; $try <= self::WRITE_TRIES; ++$try ) {
			try {
				( new Locked_Option_Change() )->change(
					self::OPTION,
					static function ( $stored ) use ( $change ): array {
						return $change( is_array( $stored ) ? $stored : array() );
					},
					array(),
					true,
					false
				);

				return true;
			} catch ( \RuntimeException $unchanged ) {
				automator_log( 'The runners of owed work could not be changed (try ' . $try . ' of ' . self::WRITE_TRIES . '): ' . $unchanged->getMessage(), 'Owed_Work_Runners', false );
			}
		}

		return false;
	}

	/**
	 * @param bool $fresh Read from the database, not the request's cache.
	 *
	 * @return array<string, mixed> The index as stored.
	 */
	private function read( bool $fresh = false ): array {

		$stored = automator_get_option( self::OPTION, array(), $fresh );

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * The entries that name a cron hook and a runner that can be built.
	 *
	 * @param array<string, mixed> $entries The index as stored.
	 *
	 * @return array<string, array{hook: string, runner: class-string<Owed_Work_Runner>}>
	 */
	private function usable( array $entries ): array {

		$usable = array();
		foreach ( $entries as $name => $entry ) {
			if ( ! is_array( $entry ) || ! is_string( $entry['hook'] ?? null ) || '' === $entry['hook'] || ! is_string( $entry['runner'] ?? null ) ) {
				continue;
			}
			if ( ! is_subclass_of( $entry['runner'], Owed_Work_Runner::class ) ) {
				continue;
			}
			$usable[ (string) $name ] = array(
				'hook'   => $entry['hook'],
				'runner' => $entry['runner'],
			);
		}

		return $usable;
	}
}
