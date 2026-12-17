<?php
namespace Uncanny_Automator\Settings;

/**
 * Connect and Disconnect as every Google app's settings page draws them.
 *
 * Connect is "Sign in with Google" in Google's button. Disconnect is
 * "Disconnect {App}" and asks first, saying what it does on this site
 * ({@see self::google_disconnect_confirmation()}; the Google file apps, which
 * share one account, say their other apps stay connected).
 *
 * Connect's label and button come through get_connect_button_label() and
 * get_connect_button_args(), which OAuth_App_Integration's
 * output_oauth_connect_button() reads, so a page that uses both traits draws
 * Google's button without overriding that method.
 *
 * @package Uncanny_Automator\Settings
 *
 * @since 8.3.0
 */
trait Google_Sign_In_Buttons {

	/**
	 * @return string
	 */
	public function get_connect_button_label() {
		return esc_html_x( 'Sign in with Google', 'Google account connection', 'uncanny-automator' );
	}

	/**
	 * Google's button: its style and its logo.
	 *
	 * @return array
	 */
	public function get_connect_button_args() {
		return array(
			'class' => 'uap-settings-button-google',
			'brand' => 'google',
		);
	}

	/**
	 * @return string
	 */
	public function get_disconnect_button_label() {
		return sprintf(
			/* translators: %s: app name, e.g. "Gmail" */
			esc_html_x( 'Disconnect %s', 'Google account connection', 'uncanny-automator' ),
			esc_html( $this->google_app_name() )
		);
	}

	/**
	 * "Disconnect <App>", asking first.
	 *
	 * @return void
	 */
	protected function output_disconnect_button() {
		$this->output_action_button(
			'disconnect',
			$this->get_disconnect_button_label(),
			array(
				'color'   => 'danger',
				'icon'    => 'right-from-bracket',
				'confirm' => array(
					'heading' => $this->get_disconnect_button_label(),
					'content' => $this->google_disconnect_confirmation(),
					'button'  => $this->get_disconnect_button_label(),
				),
			)
		);
	}

	/**
	 * What Disconnect does, as it asks first.
	 *
	 * @return string
	 */
	protected function google_disconnect_confirmation() {
		return sprintf(
			/* translators: %s: app name, e.g. "Gmail" */
			esc_html_x( 'Disconnects %s on this site. Its recipes stop until you sign in again.', 'Google account connection', 'uncanny-automator' ),
			esc_html( $this->google_app_name() )
		);
	}

	/**
	 * The app's name, for example "Gmail".
	 *
	 * @return string
	 */
	protected function google_app_name() {
		return (string) $this->get_name();
	}

	/**
	 * On the sign-in page: when Google refused the account the site's connection
	 * was on (the platform revoked it), say so above the sign-in, so the page
	 * says why it is asking (seen live, 2026-11-21: it went to "Sign in with
	 * Google" without a word). A first sign-in, or any other state, says nothing.
	 *
	 * @since 8.3.0
	 *
	 * @param string $platform_slug The platform's slug for the app, for example `google_calendar`.
	 *
	 * @return void
	 */
	protected function output_revoked_connection_notice( $platform_slug ) {

		$row = \Uncanny_Automator\App\Infrastructure\automator_connection_registry()->lookup_default( (string) $platform_slug )->connection();

		if ( null === $row || ! $row->is_revoked() ) {
			return;
		}

		$this->alert_html(
			array(
				'type'    => 'warning',
				'heading' => esc_html_x( 'Reconnection required', 'Google account connection', 'uncanny-automator' ),
				'content' => esc_html_x( 'Google no longer accepts the account this site was connected to. Sign in with Google again to reconnect it.', 'Google account connection', 'uncanny-automator' ),
				'class'   => 'uap-spacing-bottom',
			)
		);
	}

	/**
	 * The connected account, as every Google app's settings page shows it: the
	 * account's photo, else the app's own icon; the name with Google's mark, and
	 * the address under it. The apps' account reads name the photo `picture`,
	 * `avatar_url` or `avatar_uri`; each is read. An account the page can't read
	 * now draws no name (the page's alert says why), never an error.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	protected function get_formatted_account_info() {

		try {
			$account = $this->helpers->get_account_info();
		} catch ( \Exception $e ) {
			$account = array();
		}

		$account = is_array( $account ) ? $account : array();
		$email   = (string) ( $account['email'] ?? '' );
		$name    = (string) ( $account['name'] ?? '' );
		$picture = '';

		foreach ( array( 'picture', 'avatar_url', 'avatar_uri' ) as $key ) {
			if ( '' === $picture && ! empty( $account[ $key ] ) && is_string( $account[ $key ] ) ) {
				$picture = $account[ $key ];
			}
		}

		$shown = '' !== $name ? $name : $email;

		return array(
			'avatar_type'  => '' !== $picture ? 'image' : 'icon',
			'avatar_value' => '' !== $picture ? $picture : $this->get_icon(),
			'main_info'    => '' === $shown ? '' : esc_html( $shown ) . ' <uas-icon brand="google"></uas-icon>',
			'additional'   => '' !== $name && '' !== $email ? esc_html( $email ) : '',
		);
	}
}
