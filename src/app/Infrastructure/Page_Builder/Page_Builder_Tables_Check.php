<?php
/**
 * Page Builder table check.
 *
 * @package Uncanny_Automator
 * @since 8.1.2
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Infrastructure\Page_Builder;

use UncannyPageBuilder\Infrastructure\Persistence\SchemaManager;
use UncannyPageBuilder\Infrastructure\Persistence\SourceTransactionsUnavailableException;

/**
 * Says whether the WordPress tables Page Builder writes to use InnoDB, and
 * lets a person ask the database again.
 *
 * Page Builder stores the answer once it is "yes" and stops asking. A person
 * who converted a table, or restored a database, can run the check again from
 * Settings > Advanced > Cache and saved checks.
 */
final class Page_Builder_Tables_Check {

	public const READY       = 'ready';
	public const NOT_READY   = 'not_ready';
	public const NOT_RUNNING = 'not_running';
	public const FAILED      = 'failed';

	/**
	 * @var callable(): bool
	 */
	private $runtime_is_loaded;

	/**
	 * @var callable(bool): void
	 */
	private $check_engines;

	/**
	 * @param callable|null $runtime_is_loaded Whether Page Builder's code is loaded in this request.
	 * @param callable|null $check_engines     Checks the engines; receives whether to ask the database now.
	 */
	public function __construct( ?callable $runtime_is_loaded = null, ?callable $check_engines = null ) {
		// Page Builder's classes need PHP 8.1 and are loaded only when Automator
		// booted it. This file must still parse and run on Automator's PHP 7.4
		// floor, so no Page Builder class is touched before this says yes.
		$this->runtime_is_loaded = $runtime_is_loaded ?? static function (): bool {
			return PHP_VERSION_ID >= 80100
				&& ! ( defined( 'AUTOMATOR_PAGE_BUILDER_DISABLED' ) && AUTOMATOR_PAGE_BUILDER_DISABLED )
				&& defined( 'AUTOMATOR_PAGE_BUILDER_OWNS_RUNTIME' )
				&& AUTOMATOR_PAGE_BUILDER_OWNS_RUNTIME;
		};
		// The engines only. Installing or upgrading Page Builder's tables belongs
		// to Page Builder's own start, never to a screen that reports on them.
		$this->check_engines = $check_engines ?? static function ( bool $read_engines_now ): void {
			SchemaManager::assertTransactionalWordPressTables( $read_engines_now );
		};
	}

	/**
	 * Get where the tables stand now, for a screen that reports it.
	 *
	 * The database is asked every time. Page Builder's saved "yes" spares every
	 * other page three queries; on the one screen that says where the tables
	 * stand, an answer that might be out of date is not good enough. A table
	 * found on another engine also deletes the saved answer, so Page Builder
	 * stops on the next request too.
	 *
	 * @return array{status: string, table: string, engine: string}
	 */
	public function current(): array {
		return $this->check( false );
	}

	/**
	 * Run the check a person asked for.
	 *
	 * The saved answer is deleted first, whatever the database then says. What
	 * is reported never depends on that delete having worked.
	 *
	 * @return array{status: string, table: string, engine: string}
	 */
	public function recheck(): array {
		return $this->check( true );
	}

	/**
	 * @param bool $forget_saved_answer_first Whether to delete the saved answer before asking.
	 *
	 * @return array{status: string, table: string, engine: string}
	 */
	private function check( bool $forget_saved_answer_first ): array {
		if ( ! ( $this->runtime_is_loaded )() ) {
			return self::result( self::NOT_RUNNING );
		}

		try {
			if ( $forget_saved_answer_first ) {
				SchemaManager::forgetConfirmedTransactionalTables();
			}

			// Always "now": never the saved answer, never this request's earlier reads.
			( $this->check_engines )( true );
		} catch ( SourceTransactionsUnavailableException $not_transactional ) {
			// A saved "yes" is now known to be wrong. Deleting it can fail; the
			// result returned here does not depend on it.
			SchemaManager::forgetConfirmedTransactionalTables();

			return self::result( self::NOT_READY, $not_transactional->table(), $not_transactional->engine() );
		} catch ( \Throwable $error ) {
			// The check itself broke, for example because the database did not
			// answer. That is neither "ready" nor a named table on another engine,
			// and it must not take the settings page down.
			unset( $error );

			return self::result( self::FAILED );
		}

		return self::result( self::READY );
	}

	/**
	 * @param string $status One of READY, NOT_READY, NOT_RUNNING, FAILED.
	 * @param string $table  The table that is not on InnoDB.
	 * @param string $engine The engine that table uses.
	 *
	 * @return array{status: string, table: string, engine: string}
	 */
	private static function result( string $status, string $table = '', string $engine = '' ): array {
		return array(
			'status' => $status,
			'table'  => $table,
			'engine' => $engine,
		);
	}
}
