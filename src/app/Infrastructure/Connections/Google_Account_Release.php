<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * An explicit disconnect of a Google app forgets its account's picked and
 * created files, on every app's list, only when it was the last Google app on
 * the site holding that account (Saad, 2026-11-13): while Drive, Docs, Slides
 * or Forms still holds the account, the lists stay for them.
 *
 * A `/v3` app holds the account while this site has a connection row of it
 * with the account's `identity_id`, whatever its status: a connection marked
 * for reconnecting still comes back to the same files.
 *
 * @since 8.3.0
 */
final class Google_Account_Release {

	/**
	 * @var Connection_Registry
	 */
	private $registry;

	/**
	 * @var Google_Picked_Files
	 */
	private $files;

	/**
	 * @param Connection_Registry|null $registry The site's connection rows.
	 * @param Google_Picked_Files|null $files    The picked files.
	 */
	public function __construct( ?Connection_Registry $registry = null, ?Google_Picked_Files $files = null ) {

		$this->registry = $registry ?? \Uncanny_Automator\App\Infrastructure\automator_connection_registry();
		$this->files    = $files ?? \Uncanny_Automator\App\Infrastructure\automator_google_picked_files();
	}

	/**
	 * The app named by `$leaving` was disconnected from the account: forget the
	 * account's files when no other Google app on the site holds it.
	 *
	 * @param Google_Account $account The account the app was connected to.
	 * @param string         $leaving The app that left.
	 *
	 * @return bool Whether the files were forgotten. False too when the site's
	 *              connection rows could not be read: nothing proves that no
	 *              other app holds the account, so the lists are kept (they
	 *              cost the customer only picking again; the platform keeps no
	 *              copy and no access depends on them) and the read is logged.
	 *
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	public function release( Google_Account $account, string $leaving ): bool {

		try {
			if ( $this->is_held( $account, strtolower( $leaving ) ) ) {
				return false;
			}
		} catch ( Registry_Read_Failed_Exception $e ) {
			automator_log( 'A Google app was disconnected, but the site could not tell whether another Google app holds the account, so its Google file list was kept: ' . $e->getMessage(), 'Google_Account_Release', false );

			return false;
		}

		$this->files->forget( $account );

		return true;
	}

	/**
	 * Whether a Google app other than the one leaving holds the account.
	 *
	 * @param Google_Account $account The account.
	 * @param string         $leaving The app that left.
	 *
	 * @return bool
	 *
	 * @throws Registry_Read_Failed_Exception When the database does not answer.
	 */
	private function is_held( Google_Account $account, string $leaving ): bool {

		if ( ! $account->has_identity() ) {
			return false;
		}

		foreach ( Google_Account_Apps::slugs() as $slug ) {
			if ( $slug !== $leaving && null !== $this->registry->read_by_identity( $slug, $account->identity_id() ) ) {
				return true;
			}
		}

		return false;
	}
}
