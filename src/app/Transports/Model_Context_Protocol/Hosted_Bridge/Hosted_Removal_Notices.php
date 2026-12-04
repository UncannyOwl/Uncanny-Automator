<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Model_Context_Protocol\Hosted_Bridge;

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
	 * @param int $user_id   WordPress user.
	 * @param int $timestamp When it happened.
	 */
	public function record( int $user_id, int $timestamp ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		$removals             = $this->all();
		$removals[ $user_id ] = $timestamp;
		automator_update_option( self::OPTION, $removals, false );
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
	 */
	public function clear( int $user_id ): void {
		$removals = $this->all();
		if ( ! isset( $removals[ $user_id ] ) ) {
			return;
		}
		unset( $removals[ $user_id ] );
		automator_update_option( self::OPTION, $removals, false );
	}

	/**
	 * @return array<int,int>
	 */
	private function all(): array {
		$saved = automator_get_option( self::OPTION, array() );

		return is_array( $saved ) ? array_map( 'intval', $saved ) : array();
	}
}
