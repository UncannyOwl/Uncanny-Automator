<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform\Registration;

use RuntimeException;
use Uncanny_Automator\App\Infrastructure\Connections\Connection_Registry;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;

/**
 * Whether anything on this site depends on its registration with the
 * Automator App Platform — what decides whether an admin is told it failed.
 *
 * A site depends on it while it holds a platform (`/v3`) connection, while an
 * app says it does ({@see depend()}), and after a new need was noted: an admin
 * starting a connection, or an app use refused because of the registration. A
 * noted need lasts until a registration succeeds ({@see answered()}).
 *
 * Each new need also changes the marker, which a dismissal of the registration
 * notice is given for: the next new need shows the notice again.
 *
 * Every write replaces a whole value, so two requests noting at once cannot
 * lose a need.
 *
 * @since 8.1.1
 */
final class Registration_Need {

	/**
	 * The latest noted need's marker.
	 */
	private const MARKER_OPTION = 'automator_platform_registration_need';

	/**
	 * The marker a successful registration last answered.
	 */
	private const ANSWERED_OPTION = 'automator_platform_registration_need_answered';

	/**
	 * The apps that depend on the registration without a platform connection.
	 */
	private const DEPENDENTS_OPTION = 'automator_platform_registration_dependents';

	/**
	 * @var Connection_Registry
	 */
	private $connections;

	/**
	 * @param Connection_Registry|null $connections This site's connections; the shared registry by default.
	 */
	public function __construct( ?Connection_Registry $connections = null ) {

		$this->connections = $connections ?? automator_connection_registry() ?? new Connection_Registry();
	}

	/**
	 * Note a new need.
	 *
	 * @return void
	 */
	public function note(): void {

		automator_update_option( self::MARKER_OPTION, wp_generate_uuid4(), false );
	}

	/**
	 * A registration succeeded: the noted need is met.
	 *
	 * @return void
	 */
	public function answered(): void {

		$marker = $this->marker();
		if ( '' !== $marker ) {
			automator_update_option( self::ANSWERED_OPTION, $marker, false );
		}
	}

	/**
	 * An app depends on the registration while it has no platform connection
	 * to show it, e.g. accounts still waiting to be moved to the platform.
	 *
	 * @param string $app The app's slug.
	 *
	 * @return void
	 */
	public function depend( string $app ): void {

		$this->change_dependents(
			static function ( array $apps ) use ( $app ): array {
				if ( ! in_array( $app, $apps, true ) ) {
					$apps[] = $app;
				}

				return $apps;
			}
		);
	}

	/**
	 * The app no longer depends on the registration.
	 *
	 * @param string $app The app's slug.
	 *
	 * @return void
	 */
	public function release( string $app ): void {

		$this->change_dependents(
			static function ( array $apps ) use ( $app ): array {
				return array_values( array_diff( $apps, array( $app ) ) );
			}
		);
	}

	/**
	 * Whether anything on this site depends on the registration now.
	 *
	 * @return bool
	 */
	public function exists(): bool {

		return $this->is_open()
			|| array() !== $this->dependents()
			|| $this->connections->may_hold_platform_connections();
	}

	/**
	 * @return string The latest noted need; '' when none was ever noted.
	 */
	public function marker(): string {

		return (string) automator_get_option( self::MARKER_OPTION, '' );
	}

	/**
	 * @return bool Whether a noted need still waits for a registration.
	 */
	private function is_open(): bool {

		$marker = $this->marker();

		return '' !== $marker && (string) automator_get_option( self::ANSWERED_OPTION, '' ) !== $marker;
	}

	/**
	 * @return string[]
	 */
	private function dependents(): array {

		$apps = automator_get_option( self::DEPENDENTS_OPTION, array() );

		return is_array( $apps ) ? $apps : array();
	}

	/**
	 * Change the dependents under the option's lock, from the list the database holds now: two apps depending at
	 * once both stay, and a read that did not answer is never taken for an empty list. When the change cannot be
	 * made nothing is written: the caller's next run asks again.
	 *
	 * @param callable $change Takes the app slugs, returns them changed.
	 *
	 * @return void
	 */
	private function change_dependents( callable $change ): void {

		$apply = static function ( $stored ) use ( $change ) {
			$apps = is_array( $stored ) ? $stored : array();
			$new  = $change( $apps );

			return $new === $apps ? $stored : $new;
		};

		// Two tries: a dependency left behind after an app is gone keeps a registration warning on the site.
		for ( $try = 1; $try <= 2; ++$try ) {
			try {
				( new Locked_Option_Change() )->change( self::DEPENDENTS_OPTION, $apply, array() );
				return;
			} catch ( RuntimeException $unchanged ) {
				$failure = $unchanged;
			}
		}

		automator_log( 'The registration dependents were not changed: ' . $failure->getMessage(), 'Registration_Need', false );
	}
}
