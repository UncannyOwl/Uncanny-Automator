<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use Uncanny_Automator\Integration;

/**
 * Class Profilepress_Integration
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 */
class Profilepress_Integration extends Integration {

	/**
	 * Integration setup. Metadata only.
	 *
	 * @return void
	 */
	protected function setup() {

		$this->helpers = new Profilepress_Helpers();

		$this->set_integration( 'PROFILEPRESS' );
		$this->set_name( 'ProfilePress' );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/profilepress-icon.svg' );

		// The scope doc's Integration manifest. Identical in Pro (R19).
		$this->set_plugin_file_path( 'wp-user-avatar/wp-user-avatar.php' );
		$this->set_developer_name( 'ProfilePress Membership Team' );
		$this->set_integration_type( 'plugin' );
		$this->set_distribution_type( 'wp_org' );
	}

	/**
	 * Run-time listeners (R17).
	 *
	 * @return void
	 */
	protected function load_shared_hooks() {
		Profilepress_Subscription_Dispatcher::boot();
	}

	/**
	 * Load the triggers and the action.
	 *
	 * @return void
	 */
	public function load() {

		$this->load_shared_hooks();

		new Profilepress_User_Registers( $this->helpers );
		new Profilepress_User_Subscribes( $this->helpers );
		new Profilepress_Subscription_Cancelled( $this->helpers );
		new Profilepress_Order_Completed( $this->helpers );
		new Profilepress_Profile_Updated( $this->helpers );

		new Profilepress_Add_User_To_Plan( $this->helpers );
	}

	/**
	 * @return bool
	 */
	public function plugin_active() {
		return defined( 'PPRESS_VERSION_NUMBER' ) && self::supports_version( PPRESS_VERSION_NUMBER );
	}

	/**
	 * ProfilePress 4.18.1 or newer, the approved minimum (CR1 a).
	 *
	 * @param mixed $version
	 *
	 * @return bool
	 */
	public static function supports_version( $version ) {
		return is_scalar( $version ) && version_compare( (string) $version, '4.18.1', '>=' );
	}
}
