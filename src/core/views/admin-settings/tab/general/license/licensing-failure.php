<?php
/**
 * Failed licensing request
 * Settings > General > License
 *
 * @since 8.1.2
 *
 * @var string $notice The sentence for the owner.
 */

namespace Uncanny_Automator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>

<uas-alert
	type="error"
	heading="<?php esc_attr_e( 'License request failed', 'uncanny-automator' ); ?>"
	role="alert"
	class="uap-spacing-top uap-spacing-bottom"
>
	<p><?php echo esc_html( $notice ); ?></p>
</uas-alert>
