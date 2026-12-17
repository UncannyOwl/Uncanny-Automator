<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use InvalidArgumentException;
use RuntimeException;
use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use wpdb;

/**
 * The Google files the site's Google apps offer, per Google account and per
 * app: the one owner of the lists every Google app's file and folder fields
 * read.
 *
 * Under `drive.file` a connection reaches only what the person picked in the
 * platform's picker and what an integration created. Each app lists only its
 * own files: the ones picked on its settings page and the ones its steps made
 * (Saad, 2026-11-18). A file picked on two apps' pages is on both lists, as two
 * entries. The folders on Drive's list, picked on its page or made by its
 * steps, are the ones every app's folder fields offer: Drive is the only app
 * with a folder picker. A list holds only the files its app works on
 * ({@see Google_Account_Apps::mime_type()}; Drive works on every file), so a
 * step of another app that makes a file of another type (an export to PDF)
 * puts it on Drive's list. Accounts are kept apart, never merged by site: a
 * site may hold a different Google account for one app than for another.
 *
 * Each stored entry names the app whose list it is on (`app`); an entry that
 * names no app whose list takes it is skipped.
 *
 * A pick stays until it is removed from its app's list ({@see self::remove()}),
 * the file is trashed or deleted ({@see self::remove_everywhere()}), or the
 * account's files are forgotten. A file moved to the trash in Google Drive
 * stays on its lists in the trash ({@see self::move_to_trash()}): no field
 * offers it ({@see self::files()}, {@see self::folders()}), but a trigger
 * watching it still knows it is a file or a folder ({@see self::trashed_files()},
 * {@see self::trashed_folders()}),
 * so its "is restored" trigger keeps watching it. It comes out of the trash
 * when it is restored ({@see self::take_out_of_trash()}), picked or made
 * again, and leaves the lists when it is gone for good. A file a recipe made stays among the newest
 * {@see self::CREATED_CAP} made on its app's list (the filter
 * {@see self::CREATED_CAP_FILTER} changes the number); older ones go first. A
 * file both made and later picked on the same app counts as picked.
 *
 * Writes read and write the lists under a MySQL lock, so two recipe runs that
 * each create a file both keep theirs.
 *
 * @since 8.3.0
 */
final class Google_Picked_Files {

	/**
	 * The option the lists are kept in.
	 */
	public const OPTION = 'automator_google_picked_files';

	/**
	 * How many created files each app's list keeps, newest first.
	 */
	public const CREATED_CAP = 200;

	/**
	 * Filters {@see self::CREATED_CAP}: a whole number, 0 or more.
	 */
	public const CREATED_CAP_FILTER = 'automator_google_created_files_cap';

	/**
	 * The stored shape: version 2 entries name their app.
	 */
	private const VERSION = 2;

	/**
	 * Google Drive: its list takes every file and holds the folders every app
	 * offers.
	 */
	private const DRIVE = 'google_drive';

	/**
	 * @var wpdb
	 */
	private $wpdb;

	/**
	 * @var callable(): int
	 */
	private $clock;

	/**
	 * @param wpdb|null     $wpdb  The database the lock is taken on; WordPress's by default.
	 * @param callable|null $clock The Unix time now; `time()` by default.
	 */
	public function __construct( ?wpdb $wpdb = null, ?callable $clock = null ) {

		if ( null === $wpdb ) {
			global $wpdb;
		}

		$this->wpdb  = $wpdb;
		$this->clock = $clock ?? 'time';
	}

	/**
	 * Keep files the person picked on an app's settings page, on that app's list.
	 *
	 * @param Google_Account                   $account The account they were picked with.
	 * @param string                           $app     The app whose page they were picked on: one of the four apps' slugs.
	 * @param array<int, array<string, mixed>> $files   Each file as the platform's picker reports it: `id`, `name`, `mime_type`, `url`.
	 *
	 * @return array<int, Google_File> The files kept.
	 *
	 * @throws InvalidArgumentException When the app keeps no list, an entry is not a file, or the app does not work on its type; nothing is kept.
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	public function remember_picked( Google_Account $account, string $app, array $files ): array {

		$app  = self::list_app( $app );
		$now  = $this->now();
		$kept = array();

		foreach ( $files as $file ) {
			$picked = Google_File::picked( (array) $file, $now );

			if ( ! self::takes( $app, $picked ) ) {
				throw new InvalidArgumentException( sprintf( 'The %1$s list keeps no Google file of type "%2$s".', esc_html( $app ), esc_html( $picked->mime_type() ) ) );
			}

			$kept[] = $picked;
		}

		$this->write(
			$account,
			static function ( array $lists ) use ( $app, $kept ): array {
				$lists[ $app ] = self::with_files( $lists[ $app ] ?? array(), $kept );
				return $lists;
			}
		);

		return $kept;
	}

	/**
	 * Keep a file an app's recipe step made with the account, on that app's list,
	 * so its fields offer it; on Drive's list when the app does not work on the
	 * file's type.
	 *
	 * @param Google_Account       $account The account the step made it with.
	 * @param string               $app     The app whose step made it: one of the four apps' slugs.
	 * @param array<string, mixed> $file    `id`, `name`, `mime_type`, `url`.
	 *
	 * @return Google_File The file kept.
	 *
	 * @throws InvalidArgumentException When the app keeps no list or the entry is not a file.
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	public function remember_created( Google_Account $account, string $app, array $file ): Google_File {

		$app     = self::list_app( $app );
		$created = Google_File::created( $file, $this->now() );
		$home    = self::takes( $app, $created ) ? $app : self::DRIVE;
		$cap     = $this->created_cap();

		$this->write(
			$account,
			static function ( array $lists ) use ( $home, $created, $cap ): array {
				$lists[ $home ] = self::capped( self::with_files( $lists[ $home ] ?? array(), array( $created ) ), $cap );
				return $lists;
			}
		);

		return $created;
	}

	/**
	 * Take one file out of an app's list of the account, so that app no longer
	 * offers it; the other apps' lists keep
	 * theirs. A recipe that already saved the file's id keeps it; only the list
	 * forgets it.
	 *
	 * @param Google_Account $account The account.
	 * @param string         $app     The app whose list it leaves.
	 * @param string         $file_id The file's Google id.
	 *
	 * @return Google_File|null The file taken out; null when the app's list did not hold it.
	 *
	 * @throws InvalidArgumentException When the app keeps no list or the file id is empty.
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	public function remove( Google_Account $account, string $app, string $file_id ): ?Google_File {

		$app     = self::list_app( $app );
		$file_id = self::file_id( $file_id );
		$removed = null;

		$this->locked(
			function ( array $accounts ) use ( $account, $app, $file_id, &$removed ): array {

				$key   = $account->key();
				$lists = $this->files_of( $accounts[ $key ] ?? array() );

				if ( isset( $lists[ $app ][ $file_id ] ) ) {
					$removed = $lists[ $app ][ $file_id ];
					unset( $lists[ $app ][ $file_id ] );
					$accounts[ $key ]['files'] = self::stored( $lists );
				}

				return $accounts;
			}
		);

		return $removed;
	}

	/**
	 * Take one file out of every app's list of the account, so no Google app of
	 * the account offers it: the file
	 * was moved to the trash or deleted. A recipe that already saved the file's
	 * id keeps it.
	 *
	 * @since 8.3.0
	 *
	 * @param Google_Account $account The account.
	 * @param string         $file_id The file's Google id.
	 *
	 * @return bool Whether any list held the file.
	 *
	 * @throws InvalidArgumentException When the file id is empty.
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	public function remove_everywhere( Google_Account $account, string $file_id ): bool {

		$file_id = self::file_id( $file_id );
		$removed = false;

		$this->locked(
			function ( array $accounts ) use ( $account, $file_id, &$removed ): array {

				$key   = $account->key();
				$lists = $this->files_of( $accounts[ $key ] ?? array() );

				foreach ( array_keys( $lists ) as $app ) {
					if ( isset( $lists[ $app ][ $file_id ] ) ) {
						unset( $lists[ $app ][ $file_id ] );
						$removed = true;
					}
				}

				if ( $removed ) {
					$accounts[ $key ]['files'] = self::stored( $lists );
				}

				return $accounts;
			}
		);

		return $removed;
	}

	/**
	 * Give a file the account's lists hold its new name, on every app's list,
	 * so every Google app's
	 * dropdowns and settings page show the name the file has now. A file no list
	 * holds is left out.
	 *
	 * @since 8.3.0
	 *
	 * @param Google_Account $account The account.
	 * @param string         $file_id The file's Google id.
	 * @param string         $name    The file's new name.
	 *
	 * @return bool Whether any list held the file.
	 *
	 * @throws InvalidArgumentException When the file id or the name is empty.
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	public function rename( Google_Account $account, string $file_id, string $name ): bool {

		$file_id = self::file_id( $file_id );

		if ( '' === sanitize_text_field( $name ) ) {
			throw new InvalidArgumentException( 'A Google file needs its name.' );
		}

		return $this->change_everywhere(
			$account,
			$file_id,
			static function ( Google_File $file ) use ( $name ): Google_File {
				return $file->with_name( $name );
			}
		);
	}

	/**
	 * A file moved to the trash in Google Drive stays on every app's list of
	 * the account that holds it, in the trash: no field offers it, and a
	 * trigger watching it keeps watching it, so its "is restored" trigger runs
	 * when it comes back. A file no list holds is left out.
	 *
	 * @since 8.3.0
	 *
	 * @param Google_Account $account The account.
	 * @param string         $file_id The file's Google id.
	 *
	 * @return bool Whether any list held the file.
	 *
	 * @throws InvalidArgumentException When the file id is empty.
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	public function move_to_trash( Google_Account $account, string $file_id ): bool {

		$now = $this->now();

		return $this->change_everywhere(
			$account,
			self::file_id( $file_id ),
			static function ( Google_File $file ) use ( $now ): Google_File {
				return $file->in_trash( $now );
			}
		);
	}

	/**
	 * A file restored from the trash in Google Drive: every app's list of the
	 * account that holds it offers it again. A file no list holds is left out.
	 *
	 * @since 8.3.0
	 *
	 * @param Google_Account $account The account.
	 * @param string         $file_id The file's Google id.
	 *
	 * @return bool Whether any list held the file.
	 *
	 * @throws InvalidArgumentException When the file id is empty.
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	public function take_out_of_trash( Google_Account $account, string $file_id ): bool {

		return $this->change_everywhere(
			$account,
			self::file_id( $file_id ),
			static function ( Google_File $file ): Google_File {
				return $file->out_of_trash();
			}
		);
	}

	/**
	 * An app's files, folders and files in the trash left out, sorted by name.
	 *
	 * @param Google_Account $account The account.
	 * @param string         $app     The app: one of the four apps' slugs.
	 *
	 * @return array<int, Google_File>
	 *
	 * @throws InvalidArgumentException When the app keeps no list.
	 */
	public function files( Google_Account $account, string $app ): array {

		$app   = self::list_app( $app );
		$files = array_filter(
			$this->read( $account )[ $app ] ?? array(),
			static function ( Google_File $file ): bool {
				return ! $file->is_folder() && ! $file->is_trashed();
			}
		);

		return self::by_name( $files );
	}

	/**
	 * The account's folders: the ones on Drive's list, which every app's folder
	 * fields offer, folders in the trash left out, sorted by name.
	 *
	 * @param Google_Account $account The account.
	 *
	 * @return array<int, Google_File>
	 */
	public function folders( Google_Account $account ): array {

		$folders = array_filter(
			$this->read( $account )[ self::DRIVE ] ?? array(),
			static function ( Google_File $file ): bool {
				return $file->is_folder() && ! $file->is_trashed();
			}
		);

		return self::by_name( $folders );
	}

	/**
	 * An app's files in the trash, which no field offers, folders left out,
	 * sorted by name: what a trigger watching one needs to keep watching it.
	 *
	 * @since 8.3.0
	 *
	 * @param Google_Account $account The account.
	 * @param string         $app     The app: one of the four apps' slugs.
	 *
	 * @return array<int, Google_File>
	 *
	 * @throws InvalidArgumentException When the app keeps no list.
	 */
	public function trashed_files( Google_Account $account, string $app ): array {

		$app   = self::list_app( $app );
		$files = array_filter(
			$this->read( $account )[ $app ] ?? array(),
			static function ( Google_File $file ): bool {
				return ! $file->is_folder() && $file->is_trashed();
			}
		);

		return self::by_name( $files );
	}

	/**
	 * The account's folders in the trash, on Drive's list, which no field
	 * offers, sorted by name: what a trigger watching one needs to keep
	 * watching it.
	 *
	 * @since 8.3.0
	 *
	 * @param Google_Account $account The account.
	 *
	 * @return array<int, Google_File>
	 */
	public function trashed_folders( Google_Account $account ): array {

		$folders = array_filter(
			$this->read( $account )[ self::DRIVE ] ?? array(),
			static function ( Google_File $file ): bool {
				return $file->is_folder() && $file->is_trashed();
			}
		);

		return self::by_name( $folders );
	}

	/**
	 * Forget every file of the account, on every app's list.
	 *
	 * @param Google_Account $account The account.
	 *
	 * @return void
	 *
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	public function forget( Google_Account $account ): void {

		$this->locked(
			function ( array $accounts ) use ( $account ): array {

				unset( $accounts[ $account->key() ] );

				return $accounts;
			}
		);
	}

	/**
	 * The platform moved the account's connections to another identity of the
	 * same Google account (a license change joined them to the new license's
	 * own sign-in of it): every app's list kept under the old identity moves to
	 * the new one, and the old identity keeps none. Lists the new identity
	 * already holds are joined app by app: a file on both takes the newer
	 * entry's name, type and link, counts as picked when either list picked it,
	 * and keeps when the site first learned of it ({@see Google_File::merged_with()});
	 * each app then keeps its newest {@see self::CREATED_CAP} created files and
	 * every pick.
	 *
	 * @since 8.3.0
	 *
	 * @param string $from_identity_id The identity the account's lists are kept under.
	 * @param string $to_identity_id   The identity the platform moved the account to.
	 *
	 * @return bool Whether the old identity had lists to move; true only once the moved lists are written.
	 *
	 * @throws InvalidArgumentException When either identity is empty or they are the same.
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long, or the write was not kept.
	 */
	public function move_identity( string $from_identity_id, string $to_identity_id ): bool {

		$from = Google_Account::for_identity( $from_identity_id )->key();
		$to   = Google_Account::for_identity( $to_identity_id )->key();

		if ( $from === $to ) {
			throw new InvalidArgumentException( 'An account moves between two different identities.' );
		}

		$moved = false;
		$cap   = $this->created_cap();

		$this->locked(
			function ( array $accounts ) use ( $from, $to, $to_identity_id, $cap, &$moved ): array {

				if ( ! isset( $accounts[ $from ] ) ) {
					return $accounts;
				}

				$lists = self::newer_joined( $this->files_of( $accounts[ $to ] ?? array() ), $this->files_of( $accounts[ $from ] ) );

				foreach ( $lists as $app => $files ) {
					$lists[ $app ] = self::capped( $files, $cap );
				}

				$accounts[ $to ] = array(
					'identity_id' => $to_identity_id,
					'files'       => self::stored( $lists ),
				);

				unset( $accounts[ $from ] );
				$moved = true;

				return $accounts;
			}
		);

		return $moved;
	}

	// ── the apps' lists ──

	/**
	 * The apps that keep a list, each with the Google type its list takes ('' for
	 * Drive, which takes every file and the folders).
	 *
	 * @return array<string, string>
	 */
	private static function list_types(): array {

		$types = array();

		foreach ( Google_Account_Apps::slugs() as $slug ) {
			$types[ $slug ] = Google_Account_Apps::mime_type( $slug );
		}

		return $types;
	}

	/**
	 * An app that keeps a list, lower-cased.
	 *
	 * @param string $app The app's slug, in any case.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the app keeps no list.
	 */
	private static function list_app( string $app ): string {

		$app = strtolower( trim( $app ) );

		if ( ! isset( self::list_types()[ $app ] ) ) {
			throw new InvalidArgumentException( sprintf( '"%s" keeps no list of Google files.', esc_html( $app ) ) );
		}

		return $app;
	}

	/**
	 * Whether an app's list takes the file: the app keeps a list, and works on
	 * the file's type.
	 *
	 * @param string      $app  The app's slug, lower-cased.
	 * @param Google_File $file The file.
	 *
	 * @return bool
	 */
	private static function takes( string $app, Google_File $file ): bool {

		$types = self::list_types();

		return isset( $types[ $app ] ) && ( '' === $types[ $app ] || $types[ $app ] === $file->mime_type() );
	}

	/**
	 * The app whose list a stored entry is on: the app it names, when that app's
	 * list takes it; '' when it names none that does.
	 *
	 * @param array<string, mixed> $entry The stored entry.
	 * @param Google_File          $file  The entry's file.
	 *
	 * @return string
	 */
	private static function app_of( array $entry, Google_File $file ): string {

		$app = isset( $entry['app'] ) && is_string( $entry['app'] ) ? strtolower( $entry['app'] ) : '';

		return self::takes( $app, $file ) ? $app : '';
	}

	/**
	 * A file id, trimmed.
	 *
	 * @param string $file_id The file's Google id.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the id is empty.
	 */
	private static function file_id( string $file_id ): string {

		$file_id = trim( $file_id );

		if ( '' === $file_id ) {
			throw new InvalidArgumentException( 'A Google file id is required.' );
		}

		return $file_id;
	}

	// ── reading ──

	/**
	 * Every app's list of the account.
	 *
	 * @param Google_Account $account The account.
	 *
	 * @return array<string, array<string, Google_File>> By app, then by file id.
	 */
	private function read( Google_Account $account ): array {

		return $this->files_of( $this->accounts()[ $account->key() ] ?? array() );
	}

	/**
	 * The stored lists, by account key.
	 *
	 * @param bool $force Read past the option cache (under the write lock).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function accounts( bool $force = false ): array {

		return self::accounts_in( automator_get_option( self::OPTION, array(), $force ) );
	}

	/**
	 * The accounts in a stored value.
	 *
	 * @param mixed $stored The stored value.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function accounts_in( $stored ): array {

		return is_array( $stored ) && isset( $stored['accounts'] ) && is_array( $stored['accounts'] ) ? $stored['accounts'] : array();
	}

	/**
	 * A stored account's files, by the app whose list each is on; an entry that
	 * is not a file, or names no app whose list takes it, is skipped.
	 *
	 * @param array<string, mixed> $bucket The stored account.
	 *
	 * @return array<string, array<string, Google_File>> By app, then by file id.
	 */
	private function files_of( array $bucket ): array {

		$lists = array();

		foreach ( (array) ( $bucket['files'] ?? array() ) as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			try {
				$file = Google_File::from_array( $entry );
			} catch ( InvalidArgumentException $e ) {
				unset( $e );
				continue;
			}

			$app = self::app_of( $entry, $file );

			if ( '' !== $app ) {
				$lists[ $app ] = self::with_files( $lists[ $app ] ?? array(), array( $file ) );
			}
		}

		return $lists;
	}

	/**
	 * Files sorted by name, then id.
	 *
	 * @param array<int|string, Google_File> $files The files.
	 *
	 * @return array<int, Google_File>
	 */
	private static function by_name( array $files ): array {

		$files = array_values( $files );

		usort(
			$files,
			static function ( Google_File $a, Google_File $b ): int {
				$by_name = strnatcasecmp( $a->name(), $b->name() );
				return 0 !== $by_name ? $by_name : strcmp( $a->id(), $b->id() );
			}
		);

		return $files;
	}

	// ── writing ──

	/**
	 * Change the account's lists under the lock.
	 *
	 * @param Google_Account $account The account.
	 * @param callable       $change  Takes the account's lists (by app, then by file id) and returns them.
	 *
	 * @return void
	 *
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	private function write( Google_Account $account, callable $change ): void {

		$this->locked(
			function ( array $accounts ) use ( $account, $change ): array {

				$key = $account->key();

				$accounts[ $key ] = array(
					'identity_id' => $account->identity_id(),
					'files'       => self::stored( $change( $this->files_of( $accounts[ $key ] ?? array() ) ) ),
				);

				return $accounts;
			}
		);
	}

	/**
	 * Change one file on every app's list of the account that holds it.
	 *
	 * @param Google_Account                     $account The account.
	 * @param string                             $file_id The file's Google id, trimmed.
	 * @param callable(Google_File): Google_File $change  The change.
	 *
	 * @return bool Whether any list held the file.
	 *
	 * @throws InvalidArgumentException When the change refuses the file.
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long.
	 */
	private function change_everywhere( Google_Account $account, string $file_id, callable $change ): bool {

		$changed = false;

		$this->locked(
			function ( array $accounts ) use ( $account, $file_id, $change, &$changed ): array {

				$key   = $account->key();
				$lists = $this->files_of( $accounts[ $key ] ?? array() );

				foreach ( array_keys( $lists ) as $app ) {
					if ( isset( $lists[ $app ][ $file_id ] ) ) {
						$lists[ $app ][ $file_id ] = $change( $lists[ $app ][ $file_id ] );
						$changed                   = true;
					}
				}

				if ( $changed ) {
					$accounts[ $key ]['files'] = self::stored( $lists );
				}

				return $accounts;
			}
		);

		return $changed;
	}

	/**
	 * The apps' lists as the option keeps them: one entry per app a file is on,
	 * naming that app.
	 *
	 * @param array<string, array<int|string, Google_File>> $lists The files, by app.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function stored( array $lists ): array {

		$entries = array();

		foreach ( $lists as $app => $files ) {
			foreach ( $files as $file ) {
				$entries[] = array_merge( $file->to_array(), array( 'app' => (string) $app ) );
			}
		}

		return $entries;
	}

	/**
	 * The apps' lists with another identity's lists of the same account joined
	 * in, app by app: a file on both is the older entry merged with the newer
	 * one, the newer by when the site first learned of it; on a tie the lists
	 * joined into win.
	 *
	 * @param array<string, array<string, Google_File>> $lists The lists joined into, by app.
	 * @param array<string, array<string, Google_File>> $more  The lists to join in, by app.
	 *
	 * @return array<string, array<string, Google_File>>
	 */
	private static function newer_joined( array $lists, array $more ): array {

		foreach ( $more as $app => $files ) {
			foreach ( $files as $id => $file ) {
				$kept = $lists[ $app ][ $id ] ?? null;

				if ( null === $kept ) {
					$lists[ $app ][ $id ] = $file;
					continue;
				}

				$lists[ $app ][ $id ] = $file->added_at() > $kept->added_at() ? $kept->merged_with( $file ) : $file->merged_with( $kept );
			}
		}

		return $lists;
	}

	/**
	 * Files with more files added: one learned of again merges with the one kept.
	 *
	 * @param array<string, Google_File>  $files The files kept, by id.
	 * @param array<int|string, Google_File> $more  The files to add.
	 *
	 * @return array<string, Google_File>
	 */
	private static function with_files( array $files, array $more ): array {

		foreach ( $more as $file ) {
			$files[ $file->id() ] = isset( $files[ $file->id() ] ) ? $files[ $file->id() ]->merged_with( $file ) : $file;
		}

		return $files;
	}

	/**
	 * One app's files with only the newest `$cap` created files left; picks all stay.
	 *
	 * @param array<string, Google_File> $files The files, by id.
	 * @param int                        $cap   How many created files stay.
	 *
	 * @return array<string, Google_File>
	 */
	private static function capped( array $files, int $cap ): array {

		$created = array_filter(
			$files,
			static function ( Google_File $file ): bool {
				return ! $file->is_picked();
			}
		);

		if ( count( $created ) <= $cap ) {
			return $files;
		}

		uasort(
			$created,
			static function ( Google_File $a, Google_File $b ): int {
				return 0 !== ( $b->added_at() <=> $a->added_at() ) ? $b->added_at() <=> $a->added_at() : strcmp( $a->id(), $b->id() );
			}
		);

		foreach ( array_slice( array_keys( $created ), $cap ) as $id ) {
			unset( $files[ $id ] );
		}

		return $files;
	}

	/**
	 * How many created files each app's list keeps.
	 *
	 * @return int
	 */
	private function created_cap(): int {

		$cap = Dispatcher::filter( self::CREATED_CAP_FILTER, self::CREATED_CAP );

		return is_int( $cap ) && $cap >= 0 ? $cap : self::CREATED_CAP;
	}

	/**
	 * Read, change and write the lists while holding the lock. A write the database did not keep is no change: it
	 * throws, so a caller that reports or settles on the change (a move of an account's lists) never does so for a
	 * list that was not written.
	 *
	 * @param callable $change Takes the lists by account key and returns them.
	 *
	 * @return void
	 *
	 * @throws Google_Picked_Files_Busy_Exception When another write held the list too long, the list could not be read, or the write was not kept.
	 */
	private function locked( callable $change ): void {

		try {
			( new Locked_Option_Change( $this->wpdb ) )->change(
				self::OPTION,
				function ( $stored ) use ( $change ): array {
					$accounts = $change( self::accounts_in( $stored ) );

					return array() === $accounts ? array() : array(
						'version'  => self::VERSION,
						'accounts' => $accounts,
					);
				},
				array()
			);
		} catch ( RuntimeException $unchanged ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The previous exception is chained, not output; its message is escaped where it is thrown.
			throw new Google_Picked_Files_Busy_Exception( esc_html( 'The list of picked Google files could not be read or written, so it was not changed: ' . $unchanged->getMessage() ), 0, $unchanged );
		}
	}

	/**
	 * @return int The Unix time now.
	 */
	private function now(): int {
		return (int) call_user_func( $this->clock );
	}
}
