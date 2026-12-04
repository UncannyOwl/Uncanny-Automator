<?php
/**
 * Settings > Advanced > Cache and saved checks
 *
 * @since   4.2
 * @version 4.2
 * @package Uncanny_Automator
 * @author  Ajay Verma.
 */

namespace Uncanny_Automator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>

<div class="uap-settings-panel">
	<div class="uap-settings-panel-top">
		<div class="uap-settings-panel-title">
			<?php esc_html_e( 'Cache and saved checks', 'uncanny-automator' ); ?>
		</div>
		<div class="uap-settings-panel-content">

			<?php
			// The switch and its Save button are one form. Everything printed after
			// it acts at once and has forms of its own, so it must stay outside.
			?>
			<form method="POST" action="options.php">
				<?php settings_fields( self::SETTINGSGROUP ); ?>

				<div class="uap-settings-panel-content-subtitle uap-spacing-top--none">
					<?php esc_html_e( 'Recipe cache', 'uncanny-automator' ); ?>
				</div>

				<?php do_action( 'automator_settings_advanced_tab_view_automator_cache', self::SETTINGSGROUP ); ?>

				<uas-button type="submit" class="uap-spacing-top">
					<?php esc_html_e( 'Save cache setting', 'uncanny-automator' ); ?>
				</uas-button>
			</form>

			<?php
			/**
			 * Prints the results Automator saved so pages load faster, each with
			 * the button that runs its check again.
			 *
			 * @since 8.1.2
			 */
			do_action( 'automator_settings_advanced_automator_cache_saved_checks' );
			?>

		</div>
	</div>
</div><!--.uap-settings-panel-->
