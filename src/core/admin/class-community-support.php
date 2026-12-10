<?php

namespace Uncanny_Automator;

use function Uncanny_Automator\App\Infrastructure\automator_license_manager;

/**
 * Points sites without an active Pro license to the plugin's support forum
 * on WordPress.org.
 *
 * A site with Automator Pro loaded and a valid Pro license has priority
 * support, so it sees none of the links. Every other site sees them: Lite,
 * and Pro with a missing, expired, disabled or invalid license.
 *
 * @since 8.2.0
 */
class Community_Support {

	/**
	 * The plugin's support forum on WordPress.org.
	 *
	 * @var string
	 */
	const FORUM_URL = 'https://wordpress.org/support/plugin/uncanny-automator/';

	/**
	 * Hook the links that have no screen of their own.
	 *
	 * @since 8.2.0
	 */
	public function __construct() {

		$plugin = plugin_basename( AUTOMATOR_BASE_FILE );

		// Priority 98 puts the link right after "Upgrade to Pro", which is unshifted at 99.
		add_filter( 'plugin_action_links_' . $plugin, array( $this, 'add_plugin_action_link' ), 98 );

		// A network's Plugins screen builds its rows through a hook of its own.
		add_filter( 'network_admin_plugin_action_links_' . $plugin, array( $this, 'add_plugin_action_link' ), 98 );
		add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ) );
	}

	/**
	 * Whether this site is sent to the support forum.
	 *
	 * Reads only the stored license status, so it is safe on every request.
	 *
	 * @since 8.2.0
	 *
	 * @return bool False when Automator Pro is loaded with a valid Pro license.
	 */
	public static function is_offered() {

		$manager = automator_license_manager();

		return null === $manager || 'pro' !== $manager->get_type();
	}

	/**
	 * A link to the support forum that opens in a new tab.
	 *
	 * @since 8.2.0
	 *
	 * @param string $text The link text. Escaping it where it is translated is fine: it is not encoded twice.
	 *
	 * @return string Escaped HTML.
	 */
	public static function link( $text ) {

		return sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( self::FORUM_URL ),
			esc_html( $text )
		);
	}

	/**
	 * Add "Support" to the plugin's row on the Plugins page of a site and of a
	 * network.
	 *
	 * @since 8.2.0
	 *
	 * @param array $links The plugin's action links.
	 *
	 * @return array
	 */
	public function add_plugin_action_link( $links ) {

		$links = (array) $links;

		if ( ! self::is_offered() ) {
			return $links;
		}

		array_unshift( $links, self::link( esc_html_x( 'Support', 'Plugins page link to the support forum', 'uncanny-automator' ) ) );

		return $links;
	}

	/**
	 * Replace the admin footer text on Automator's own pages.
	 *
	 * @since 8.2.0
	 *
	 * @param string $text The footer text.
	 *
	 * @return string
	 */
	public function admin_footer_text( $text ) {

		if ( ! is_automator_admin_page() || ! self::is_offered() ) {
			return $text;
		}

		return sprintf(
			/* translators: %s: Link to the support forum */
			esc_html_x( 'Questions about Uncanny Automator? %s', 'Admin footer', 'uncanny-automator' ),
			self::link( esc_html_x( 'Ask in the support forum', 'Admin footer', 'uncanny-automator' ) )
		);
	}
}
