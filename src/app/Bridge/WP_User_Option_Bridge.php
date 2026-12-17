<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Bridge;

use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

/**
 * User_Option_Bridge over get_user_option() / update_user_option().
 *
 * @since 8.0.0
 */
final class WP_User_Option_Bridge implements User_Option_Bridge {

	/**
	 * @param int    $user_id The user.
	 * @param string $key     The option.
	 *
	 * @return mixed
	 */
	public function get( int $user_id, string $key ) {

		return get_user_option( $key, $user_id );
	}

	/**
	 * @param int    $user_id The user.
	 * @param string $key     The option.
	 * @param mixed  $value   The value.
	 *
	 * @return void
	 */
	public function update( int $user_id, string $key, $value ): void {

		update_user_option( $user_id, $key, $value );
	}

	/**
	 * @param int      $user_id The user.
	 * @param string   $key     The option.
	 * @param callable $change  Takes the stored value (null when none) and returns the new one.
	 *
	 * @return void
	 */
	public function change( int $user_id, string $key, callable $change ): void {

		global $wpdb;

		// update_user_option() stores a site option under the blog prefix.
		Locked_Option_Change::change_meta( 'user', $user_id, $wpdb->get_blog_prefix() . $key, $change );
	}
}
