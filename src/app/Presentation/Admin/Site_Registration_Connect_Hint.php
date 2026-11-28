<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Presentation\Admin;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure_Message;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Site_Registration;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration_Status;

/**
 * On a `/v3` app's settings page, says the app will not work until the site
 * registration is done, and links to the page that checks it.
 *
 * It is the one place a refused connect is told: the connect action sends the
 * admin back here with {@see self::REFUSED_PARAM}, and the message then says
 * the app was not connected.
 *
 * Reads {@see Platform_Site_Registration::status()} and writes nothing:
 * looking at the page is no new need for the registration. Silent while the
 * license is what stands in the way, which has its own notices, and while a
 * copy is registering, which {@see Switched_Off_Connection_Hint} says.
 *
 * Shown through the settings page's own alert, where the panel prints its
 * alerts (`automator_settings_premium_integration_alerts`).
 *
 * @since 8.1.1
 */
final class Site_Registration_Connect_Hint {

	/**
	 * In the settings page's address after a connect the registration refused.
	 */
	public const REFUSED_PARAM = 'automator_registration_refused';

	/**
	 * @var Platform_Site_Registration
	 */
	private $registration;

	/**
	 * @param Platform_Site_Registration $registration Where the registration stands.
	 */
	public function __construct( Platform_Site_Registration $registration ) {

		$this->registration = $registration;
	}

	/**
	 * @return void
	 */
	public function register(): void {

		add_action( 'automator_settings_premium_integration_alerts', array( $this, 'render' ) );
	}

	/**
	 * @param object $settings The app's settings page; its `alert_html()` prints the page's alert.
	 *
	 * @return void
	 */
	public function render( $settings ): void {

		if ( ! $this->is_v3_page( $settings ) ) {
			return;
		}

		$status = $this->registration->status();
		if ( $status->is_registered() || $status->is_waiting_on_license() || Registration_Status::COPY_PENDING === $status->state() ) {
			return;
		}

		$app       = (string) $settings->get_name();
		$connected = (bool) $settings->get_is_connected();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Chooses the wording only; nothing is changed.
		$refused = isset( $_GET[ self::REFUSED_PARAM ] );

		$type = $status->needs_attention() ? 'warning' : 'info';

		$settings->alert_html(
			array(
				'type'    => $refused ? 'error' : $type,
				'heading' => $this->heading( $status, $app, $connected, $refused ),
				'content' => $this->explanation( $status, $app, $connected )
					. ' <a href="' . esc_url( App_Platform_Status_Tab::url() ) . '">' . esc_html_x( 'Check site registration', 'Automator App Platform', 'uncanny-automator' ) . '</a>',
			)
		);
	}

	/**
	 * What the registration costs the app now.
	 *
	 * @param Registration_Status $status    Where the registration stands.
	 * @param string              $app       The app's name.
	 * @param bool                $connected Whether the app is connected.
	 * @param bool                $refused   Whether a connect was just refused.
	 *
	 * @return string Plain text.
	 */
	private function heading( Registration_Status $status, string $app, bool $connected, bool $refused ): string {

		if ( $refused ) {
			/* translators: %s: app name, e.g. "Dropbox" */
			return sprintf( _x( "%s wasn't connected", 'Automator App Platform', 'uncanny-automator' ), $app ); // phpcs:ignore Uncanny_Automator.Strings.AutoContextTranslation.MissingContext -- Plain text; alert_html() escapes the heading with esc_attr().
		}

		if ( $connected ) {
			return $status->needs_attention()
				/* translators: %s: app name, e.g. "Dropbox" */
				? sprintf( _x( '%s may not work until site registration is fixed', 'Automator App Platform', 'uncanny-automator' ), $app ) // phpcs:ignore Uncanny_Automator.Strings.AutoContextTranslation.MissingContext -- Plain text; alert_html() escapes the heading with esc_attr().
				/* translators: %s: app name, e.g. "Dropbox" */
				: sprintf( _x( '%s may not work until site registration finishes', 'Automator App Platform', 'uncanny-automator' ), $app ); // phpcs:ignore Uncanny_Automator.Strings.AutoContextTranslation.MissingContext -- Plain text; alert_html() escapes the heading with esc_attr().
		}

		return $status->needs_attention()
			/* translators: %s: app name, e.g. "Dropbox" */
			? sprintf( _x( "%s won't work until site registration is fixed", 'Automator App Platform', 'uncanny-automator' ), $app ) // phpcs:ignore Uncanny_Automator.Strings.AutoContextTranslation.MissingContext -- Plain text; alert_html() escapes the heading with esc_attr().
			/* translators: %s: app name, e.g. "Dropbox" */
			: sprintf( _x( "%s won't work until site registration finishes", 'Automator App Platform', 'uncanny-automator' ), $app ); // phpcs:ignore Uncanny_Automator.Strings.AutoContextTranslation.MissingContext -- Plain text; alert_html() escapes the heading with esc_attr().
	}

	/**
	 * Why, and what it stops. A site-address state keeps its own sentence,
	 * which says what to do.
	 *
	 * @param Registration_Status $status    Where the registration stands.
	 * @param string              $app       The app's name.
	 * @param bool                $connected Whether the app is connected.
	 *
	 * @return string Escaped for output.
	 */
	private function explanation( Registration_Status $status, string $app, bool $connected ): string {

		if ( $status->needs_attention() ) {
			$text = $connected
				/* translators: %s: app name, e.g. "Dropbox" */
				? esc_html_x( "This site's registration with the Automator App Platform isn't working. %s triggers and actions in your recipes may fail until it is fixed.", 'Automator App Platform', 'uncanny-automator' )
				/* translators: %s: app name, e.g. "Dropbox" */
				: esc_html_x( "This site's registration with the Automator App Platform isn't working. You can't connect %s, and its triggers and actions won't run, until it is fixed.", 'Automator App Platform', 'uncanny-automator' );

			return sprintf( $text, esc_html( $app ) );
		}

		$unfinished = array( Registration_Status::NOT_REGISTERED, Registration_Status::PENDING, Registration_Status::REVERIFYING );
		if ( ! in_array( $status->state(), $unfinished, true ) ) {
			return Platform_Failure_Message::for_registration( $status )->text();
		}

		$text = $connected
			/* translators: %s: app name, e.g. "Dropbox" */
			? esc_html_x( 'This site is still being registered with the Automator App Platform. %s triggers and actions in your recipes may fail until that finishes. Try again in a minute.', 'Automator App Platform', 'uncanny-automator' )
			/* translators: %s: app name, e.g. "Dropbox" */
			: esc_html_x( "This site is still being registered with the Automator App Platform. You can't connect %s, and its triggers and actions won't run, until that finishes. Try again in a minute.", 'Automator App Platform', 'uncanny-automator' );

		return sprintf( $text, esc_html( $app ) );
	}

	/**
	 * @param mixed $settings What the hook passed.
	 *
	 * @return bool Whether it is the settings page of an app on the `/v3` surface.
	 */
	private function is_v3_page( $settings ): bool {

		return is_object( $settings )
			&& method_exists( $settings, 'alert_html' )
			&& method_exists( $settings, 'get_name' )
			&& method_exists( $settings, 'get_is_connected' )
			&& isset( $settings->helpers )
			&& is_object( $settings->helpers )
			&& method_exists( $settings->helpers, 'supports_v3' )
			&& $settings->helpers->supports_v3();
	}
}
