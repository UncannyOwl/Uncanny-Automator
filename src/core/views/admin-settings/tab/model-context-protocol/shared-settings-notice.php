<?php
/**
 * The box on each MCP settings tab that says a change here applies to every
 * AI app connected to the site, and names each one and who connected it.
 * Several administrators can each connect their own AI, and these switches
 * are saved once for the whole site.
 *
 * @package Uncanny_Automator
 * @since 8.1.2
 */

use Uncanny_Automator\Admin_Ai_Settings;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\Hosted_Bridge\Hosted_Ai_Dashboard;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Server\Direct_Ai_Clients;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Included inside a method; these variables are local to that call.

// Who connected which AI app is shown only to someone who can manage AI, as on the Connection tab and the Dashboard:
// a site can let other roles into Automator settings. Everyone else gets the box without the lists.
$can_list_ais = Admin_Ai_Settings::current_user_can_manage_ai();
// Only kept reads: this page must not wait on the hosted service. The kept copy lasts five minutes,
// so shared-settings.js reads the current list after the page loads; with neither, the box shows without the list.
$connected_ais = $can_list_ais ? Hosted_Ai_Dashboard::instance()->kept_connections() : array();
$connected_ais = is_array( $connected_ais ) ? $connected_ais : array();
// AI apps connected straight to this site, without the hosted service: read here, so always listed.
$direct_ais = $can_list_ais ? ( new Direct_Ai_Clients() )->connected() : array();
/* translators: 1: The AI app's name, such as Claude. 2: The name of the administrator who connected it. */
$connected_ai_format = esc_html_x( '%1$s, connected by %2$s', 'MCP shared settings connected AI', 'uncanny-automator' );

if ( $can_list_ais ) {
	wp_enqueue_script(
		'automator-mcp-shared-settings',
		plugins_url( 'src/core/admin/admin-settings/tabs/model-context-protocol-assets/shared-settings.js', AUTOMATOR_BASE_FILE ),
		array(),
		\Uncanny_Automator\Utilities::automator_get_version(),
		true
	);
}
?>
<uo-alert class="uap-spacing-top uap-spacing-bottom automator-mcp-shared-settings" type="info" heading="<?php echo esc_attr_x( 'Settings for all connected AI apps', 'MCP shared settings heading', 'uncanny-automator' ); ?>">
	<p><?php echo esc_html_x( 'Changes apply to every AI app connected to this site, including apps other administrators connected.', 'MCP shared settings help', 'uncanny-automator' ); ?></p>
	<?php if ( array() !== $direct_ais ) : ?>
	<ul class="automator-mcp-shared-settings__list automator-mcp-shared-settings__list--direct">
		<?php foreach ( $direct_ais as $direct_ai ) : ?>
		<li><?php echo wp_kses( sprintf( $connected_ai_format, esc_html( $direct_ai['name'] ), esc_html( $direct_ai['connected_by'] ) ), array() ); ?></li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
	<?php if ( $can_list_ais ) : ?>
	<ul class="automator-mcp-shared-settings__list" data-automator-mcp-shared-ais data-endpoint="<?php echo esc_url( rest_url( AUTOMATOR_REST_API_END_POINT . '/ai/connections' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-item-format="<?php echo esc_attr( $connected_ai_format ); ?>"<?php echo array() === $connected_ais ? ' hidden' : ''; ?>>
		<?php foreach ( $connected_ais as $connected_ai ) : ?>
		<li><?php echo wp_kses( sprintf( $connected_ai_format, esc_html( $connected_ai['name'] ), esc_html( $connected_ai['connected_by']['name'] ) ), array() ); ?></li>
		<?php endforeach; ?>
	</ul>
	<?php endif; ?>
</uo-alert>
