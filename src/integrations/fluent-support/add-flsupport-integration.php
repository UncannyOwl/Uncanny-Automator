<?php

namespace Uncanny_Automator;

/**
 * Class Add_Flsupport_Integration
 *
 * @package Uncanny_Automator
 */
class Add_Flsupport_Integration {

	/**
	 * Integration code
	 *
	 * @var string
	 */
	public static $integration = 'FLSUPPORT';

	/**
	 * Add_Integration constructor.
	 */
	public function __construct() {
	}

	/**
	 * The plugin this integration needs, as data the loader reads without loading the integration.
	 *
	 * @since 8.3.0
	 *
	 * @return Integration_Dependency
	 */
	public static function dependency() {
		return Integration_Dependency::any_of( array( 'constant' => 'FLUENT_SUPPORT_VERSION' ) );
	}

	/**
	 * Only load this integration and its triggers and actions if the related plugin is active
	 *
	 * @param $status
	 * @param $code
	 *
	 * @return bool
	 */
	public function plugin_active() {
		return self::dependency()->is_met();
	}

	/**
	 * Set the directories that the auto loader will run in
	 *
	 * @param $directory
	 *
	 * @return array
	 */
	public function add_integration_directory_func( $directory ) {

		$directory[] = __DIR__ . '/helpers';
		$directory[] = __DIR__ . '/tokens';
		$directory[] = __DIR__ . '/actions';
		$directory[] = __DIR__ . '/triggers';

		return $directory;
	}

	/**
	 * Register the integration by pushing it into the global automator object
	 */
	public function add_integration_func() {

		Automator()->register->integration(
			self::$integration,
			array(
				'name'     => 'Fluent Support',
				'icon_svg' => Utilities::automator_get_integration_icon( __DIR__ . '/img/fluent-support-icon.svg' ),
			)
		);
	}
}
