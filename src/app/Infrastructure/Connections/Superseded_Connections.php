<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use RuntimeException;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

/**
 * The connections a newer login of their app replaced, by registry row id,
 * while the platform still holds them.
 *
 * An app that keeps one login per site ({@see \Uncanny_Automator\App_Integrations\App_One_Login})
 * ends every other login on the platform; until that is done the other rows
 * stay in the registry, and a row this marks must never act for the site:
 * the registry resolves no default from it and never makes it the sole
 * default ({@see Connection_Registry::lookup_default()},
 * {@see Connection_Registry::default_sole_connections()}).
 *
 * A mark is kept by row id, never by connection id: a sign-in that brings an
 * ended account back stores a new row (the platform can reactivate the same
 * connection id), and that row is not marked. Row ids are never reused, so a
 * mark left on a deleted row resolves nothing; the app's keeper forgets it.
 *
 * Every app's marks share one setting, so each change is made under its lock
 * and from a strict read ({@see Locked_Option_Change}): two apps' keepers can
 * change their marks at the same time, and a read the database did not answer
 * changes nothing.
 *
 * @since 8.3.0
 */
final class Superseded_Connections {

	private const OPTION = 'automator_superseded_connections';

	/**
	 * @var Locked_Option_Change
	 */
	private $changes;

	/**
	 * @param Locked_Option_Change|null $changes Changes the option under its lock.
	 */
	public function __construct( ?Locked_Option_Change $changes = null ) {
		$this->changes = $changes ?? new Locked_Option_Change();
	}

	/**
	 * The marked row ids: one app's, or every app's.
	 *
	 * @param string $integration The app's slug; '' for every app.
	 * @param bool   $fresh       Read the database, not the cache: for a decision made under a lock.
	 *
	 * @return int[]
	 */
	public function ids( string $integration = '', bool $fresh = false ): array {
		$marks = $this->read( $fresh );
		if ( '' !== $integration ) {
			return $marks[ strtolower( $integration ) ] ?? array();
		}

		$ids = array();
		foreach ( $marks as $app_ids ) {
			$ids = array_merge( $ids, $app_ids );
		}

		return $ids;
	}

	/**
	 * Whether a row is marked.
	 *
	 * @param Connection $row The row.
	 *
	 * @return bool
	 */
	public function is_superseded( Connection $row ): bool {
		return in_array( $row->id(), $this->ids( $row->integration() ), true );
	}

	/**
	 * Mark rows of one app.
	 *
	 * @param string $integration The app's slug.
	 * @param int[]  $ids         Their row ids.
	 *
	 * @return void
	 * @throws RuntimeException When the marks can't be read or changed now: nothing is marked.
	 */
	public function mark( string $integration, array $ids ): void {
		$this->change(
			$integration,
			static function ( array $marked ) use ( $ids ) {
				return array_merge( $marked, array_map( 'intval', $ids ) );
			}
		);
	}

	/**
	 * Forget the marks of rows of one app.
	 *
	 * @param string $integration The app's slug.
	 * @param int[]  $ids         Their row ids.
	 *
	 * @return void
	 * @throws RuntimeException When the marks can't be read or changed now: nothing is forgotten.
	 */
	public function forget( string $integration, array $ids ): void {
		$ids = array_map( 'intval', $ids );
		$this->change(
			$integration,
			static function ( array $marked ) use ( $ids ) {
				return array_diff( $marked, $ids );
			}
		);
	}

	/**
	 * Change one app's marks under the lock, from the stored value.
	 *
	 * @param string   $integration The app's slug.
	 * @param callable $change      ( int[] $marked ): int[].
	 *
	 * @return void
	 * @throws RuntimeException When the marks can't be read or changed now.
	 */
	private function change( string $integration, callable $change ): void {
		$integration = strtolower( $integration );

		$this->changes->change(
			self::OPTION,
			function ( $stored ) use ( $integration, $change ): array {
				$marks = self::marks( $stored );
				$ids   = array_values( array_unique( array_map( 'intval', $change( $marks[ $integration ] ?? array() ) ) ) );
				sort( $ids );
				if ( array() === $ids ) {
					unset( $marks[ $integration ] );
				} else {
					$marks[ $integration ] = $ids;
				}

				return $marks;
			},
			array()
		);
	}

	/**
	 * The stored marks, by app.
	 *
	 * @param bool $fresh Read the database, not the cache.
	 *
	 * @return array<string, int[]>
	 */
	private function read( bool $fresh = false ): array {
		return self::marks( automator_get_option( self::OPTION, array(), $fresh ) );
	}

	/**
	 * The marks in a stored value, by app.
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return array<string, int[]>
	 */
	private static function marks( $stored ): array {
		if ( ! is_array( $stored ) ) {
			return array();
		}

		$marks = array();
		foreach ( $stored as $integration => $ids ) {
			if ( is_string( $integration ) && is_array( $ids ) ) {
				$marks[ $integration ] = array_values( array_filter( array_map( 'intval', $ids ) ) );
			}
		}

		return $marks;
	}
}
