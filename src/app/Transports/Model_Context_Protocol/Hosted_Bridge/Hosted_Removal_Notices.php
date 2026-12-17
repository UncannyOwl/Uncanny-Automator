<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Model_Context_Protocol\Hosted_Bridge;

use RuntimeException;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

/**
 * Remembers, for each WordPress user, when the person who holds the site's
 * license removed their AI connection at mcp.automatorplugin.com. The hosted
 * service says so when it hands the removed sign-in back to WordPress; the
 * Dashboard then tells that user why their AI stopped working.
 *
 * Kept in one non-autoloaded option. Connecting the AI again clears it.
 *
 * @since 8.1.2
 */
final class Hosted_Removal_Notices {

	public const OPTION = 'automator_mcp_license_holder_removals';

	/**
	 * Remember that the license holder removed this user's connection now.
	 *
	 * Changed under the option's lock from what the database holds, so two removals at once keep both, and a
	 * read the database did not answer keeps what is stored and remembers nothing.
	 *
	 * @param int $user_id   WordPress user.
	 * @param int $timestamp When it happened.
	 *
	 * @return bool Whether the removal is remembered. When it is not, the person sees no Dashboard notice; the
	 *              connection itself is already removed.
	 */
	public function record( int $user_id, int $timestamp ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		return $this->change(
			static function ( array $removals ) use ( $user_id, $timestamp ): array {
				$removals[ $user_id ] = $timestamp;

				return $removals;
			}
		);
	}

	/**
	 * When the license holder removed this user's connection, or null.
	 *
	 * @param int $user_id WordPress user.
	 */
	public function removed_at( int $user_id ): ?int {
		$removals = $this->all();

		return isset( $removals[ $user_id ] ) ? (int) $removals[ $user_id ] : null;
	}

	/**
	 * Forget it: the user connected their AI again.
	 *
	 * @param int $user_id WordPress user.
	 *
	 * @return bool Whether the notice is gone. When it is not, the Dashboard may show the removal again; the next
	 *              delivery for this person forgets it.
	 */
	public function clear( int $user_id ): bool {
		return $this->change(
			static function ( array $removals ) use ( $user_id ): array {
				unset( $removals[ $user_id ] );

				return $removals;
			}
		);
	}

	/**
	 * Save the removals the callback returns for what the database holds now, under the option's lock.
	 *
	 * @param callable $next Takes the stored removals and returns the ones to save.
	 */
	private function change( callable $next ): bool {
		try {
			( new Locked_Option_Change() )->change(
				self::OPTION,
				static function ( $stored ) use ( $next ): array {
					return $next( self::normalize( $stored ) );
				},
				array(),
				false
			);
		} catch ( RuntimeException $not_saved ) {
			return false;
		}

		return true;
	}

	/**
	 * @return array<int,int>
	 */
	private function all(): array {
		return self::normalize( automator_get_option( self::OPTION, array() ) );
	}

	/**
	 * @param mixed $saved The stored value.
	 *
	 * @return array<int,int>
	 */
	private static function normalize( $saved ): array {
		return is_array( $saved ) ? array_map( 'intval', $saved ) : array();
	}
}
