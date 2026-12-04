<?php

declare(strict_types=1);

namespace UncannyPageBuilder\Infrastructure\Persistence;

final class SchemaManager
{
    private const OPTION_KEY = 'uncanny_page_builder_db_version';
    // 2.4.1 verifies immutable editable-source JSON with a canonical hash.
    private const DB_VERSION = '2.4.1';
    private const SCHEMA_NOT_READY = 'Page Builder database schema is not ready.';

    /** @var array<string, string> */
    private static array $tableEngines = [];

    /**
     * Schema checks completed during this request, keyed by options table.
     * Keep the result alongside the locally cached version so later checks
     * cannot treat a failed install as ready or rerun it in the same request.
     *
     * @var array<string, array{version: mixed, ready: bool}>
     */
    private static array $settledForThisRequest = [];

    private static ?ConfirmedTransactionalTablesInterface $confirmedTables = null;

    /**
     * Choose where the confirmed engine answer is kept.
     *
     * The Kernel chooses it when Page Builder boots. Until then, and with
     * null, no answer is kept and every request reads the engines.
     */
    public static function useConfirmedTransactionalTables(?ConfirmedTransactionalTablesInterface $confirmedTables): void
    {
        self::$confirmedTables = $confirmedTables;
    }

    /**
     * Delete the engine answer, both the stored one and the engines this
     * request has already read.
     *
     * A transaction calls this when it reads a non-transactional engine before
     * it starts. The next engine check, in this request or a later one, then
     * reads the database and refuses to run.
     */
    public static function forgetConfirmedTransactionalTables(): void
    {
        // Engines read earlier in this request are part of the same answer. If
        // they stayed, the next check would store them again without a read.
        self::$tableEngines = [];

        try {
            self::$confirmedTables?->forget();
        } catch (\Throwable) {
            // The caller is already refusing a write. A failed delete must not
            // replace that refusal with a storage error.
        }
    }

    public static function tableName(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'upb_sections';
    }

    public static function globalSectionsTableName(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'upb_global_sections';
    }

    public static function operationsTableName(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'upb_operations';
    }

    public static function pageStateTableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'upb_page_state';
    }

    public static function pageArtifactsTableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'upb_page_artifacts';
    }

    public static function pageSourceSnapshotsTableName(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'upb_page_source_snapshots';
    }

    public static function install(bool $networkWide = false): void
    {
        if (
            $networkWide
            && function_exists('is_multisite')
            && is_multisite()
            && function_exists('get_sites')
            && function_exists('switch_to_blog')
            && function_exists('restore_current_blog')
        ) {
            $sites = get_sites(['fields' => 'ids', 'number' => 0]);
            if (is_array($sites)) {
                foreach ($sites as $siteId) {
                    switch_to_blog((int) $siteId);
                    try {
                        self::installForCurrentSite();
                    } finally {
                        restore_current_blog();
                    }
                }
                return;
            }
        }

        self::installForCurrentSite();
    }

    private static function installForCurrentSite(): bool
    {
        global $wpdb;

        $charset = $wpdb->get_charset_collate();

        $sectionsTable = self::tableName();
        $sql = "CREATE TABLE {$sectionsTable} (
            id          bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            page_id     bigint(20) unsigned NOT NULL,
            position    int unsigned NOT NULL DEFAULT 0,
            name        varchar(255) NOT NULL DEFAULT '',
            html        longtext NOT NULL,
            css         longtext NOT NULL,
            element_styles longtext NULL,
            created_at  datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at  datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY page_id_position (page_id, position)
        ) ENGINE=InnoDB {$charset};";

        $globalSectionsTable = self::globalSectionsTableName();
        $sql .= "CREATE TABLE {$globalSectionsTable} (
            id              bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            global_part_id  bigint(20) unsigned NOT NULL,
            position        int unsigned NOT NULL DEFAULT 0,
            name            varchar(255) NOT NULL DEFAULT '',
            html            longtext NOT NULL,
            css             longtext NOT NULL,
            element_styles  longtext NULL,
            created_at      datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at      datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY global_part_id_position (global_part_id, position)
        ) ENGINE=InnoDB {$charset};";

        $operationsTable = self::operationsTableName();
        $sql .= "CREATE TABLE {$operationsTable} (
            id              bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            scope_type      varchar(32) NOT NULL,
            scope_id        bigint(20) unsigned NOT NULL,
            actor_user_id   bigint(20) unsigned NOT NULL,
            operation       varchar(128) NOT NULL,
            label           varchar(255) NOT NULL DEFAULT '',
            before_payload  longtext NOT NULL,
            after_payload   longtext NOT NULL,
            created_at      datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            undone_at       datetime NULL,
            PRIMARY KEY (id),
            KEY scope_created (scope_type, scope_id, created_at),
            KEY scope_undone (scope_type, scope_id, undone_at),
            KEY scope_active (scope_type, scope_id, undone_at, id)
        ) ENGINE=InnoDB {$charset};";

        $pageStateTable = self::pageStateTableName();
        $sql .= "CREATE TABLE {$pageStateTable} (
            page_id               bigint(20) unsigned NOT NULL,
            draft_title           text NOT NULL,
            draft_slug            varchar(200) NOT NULL DEFAULT '',
            published_artifact_id bigint(20) unsigned NULL,
            published_source_snapshot_id bigint(20) unsigned NULL,
            draft_resume_policy   varchar(16) NOT NULL DEFAULT 'active',
            updated_by            bigint(20) unsigned NOT NULL DEFAULT 0,
            updated_at            datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            published_by          bigint(20) unsigned NULL,
            published_at          datetime NULL,
            PRIMARY KEY (page_id),
            KEY published_artifact (published_artifact_id),
            KEY published_source_snapshot (published_source_snapshot_id)
        ) ENGINE=InnoDB {$charset};";

        $snapshotsTable = self::pageSourceSnapshotsTableName();
        $sql .= "CREATE TABLE {$snapshotsTable} (
            id                   bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            page_id              bigint(20) unsigned NOT NULL,
            snapshot_version     int unsigned NOT NULL DEFAULT 1,
            source_revision_hash varchar(128) NOT NULL,
            source_content_hash  char(64) NULL,
            page_generation      bigint(20) unsigned NOT NULL DEFAULT 0,
            source_json          longtext NOT NULL,
            created_by           bigint(20) unsigned NOT NULL,
            created_at           datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY page_created (page_id, created_at, id),
            KEY source_revision (page_id, source_revision_hash)
        ) ENGINE=InnoDB {$charset};";

        $artifactsTable = self::pageArtifactsTableName();
        $sql .= "CREATE TABLE {$artifactsTable} (
            id                        bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            page_id                   bigint(20) unsigned NOT NULL,
            artifact_version          int unsigned NOT NULL DEFAULT 1,
            source_snapshot_id        bigint(20) unsigned NULL,
            source_revision_hash      varchar(128) NOT NULL,
            content_hash              char(64) NOT NULL,
            dependency_hash           char(64) NOT NULL,
            dependencies_json         longtext NOT NULL,
            page_section_count        int unsigned NOT NULL,
            title                     text NOT NULL,
            slug                      varchar(200) NOT NULL,
            shell_mode                varchar(32) NOT NULL,
            html                      longtext NOT NULL,
            css                       longtext NOT NULL,
            custom_javascript         longtext NOT NULL,
            assets_manifest_json      longtext NOT NULL,
            static_safety_status      varchar(32) NOT NULL,
            static_safety_report_json longtext NULL,
            created_by                bigint(20) unsigned NOT NULL,
            created_at                datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY page_created (page_id, created_at, id),
            KEY source_snapshot (source_snapshot_id),
            KEY dependency_hash (dependency_hash),
            KEY content_hash (content_hash)
        ) ENGINE=InnoDB {$charset};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        self::ensureTransactionalEngines();

        // dbDelta reports many failures only through wpdb and may return an
        // empty result even when a CREATE/ALTER did not complete. Never mark a
        // migration complete until the schema needed by runtime repositories
        // can be read back from the database.
        if (
            self::hasRequiredSchema()
            && self::initializeUnpublishedPageStates()
            && self::purgeOrphanedPageSourceRows()
        ) {
            update_option(self::OPTION_KEY, self::DB_VERSION);
            return true;
        }

        return false;
    }

    /**
     * Bring the tables to this version's schema, one request at a time.
     *
     * Page Builder runs only on a schema whose version is stored, which the
     * install does only after it has read the schema back. Two decisions
     * follow from that:
     *
     * - A request that finds another request installing does not wait for it.
     *   Waiting held every PHP worker for as long as the install took, and a
     *   worker that waited could still start on tables that were not there
     *   when the install died half-way. It goes on without Page Builder
     *   instead. A published page still reaches its visitor, because
     *   publishing stores a complete copy of the page in the post's content
     *   and WordPress serves that copy through the theme.
     * - A request whose own install could not be verified does not start Page
     *   Builder either, and does not run the install again in the same
     *   request. The next request tries again.
     *
     * @throws SourceTransactionsUnavailableException When a table does not use InnoDB.
     * @throws TableEngineUnreadableException When the database did not answer for a table.
     * @throws SchemaInstallInProgressException When another request is installing the tables.
     * @throws \RuntimeException When this request installed the tables and could not verify them.
     */
    public static function ensureSchema(): void
    {
        if (self::schemaIsSettledForThisRequest() || !self::installUnderTheSchemaLock()) {
            self::assertTransactionalWordPressTables();
        }
    }

    /**
     * Install, unless another request is installing or has installed.
     *
     * @return bool Whether this request ran the install, and with it the
     *              forced engine check that comes before it.
     */
    private static function installUnderTheSchemaLock(): bool
    {
        $lockTaken = self::acquireSchemaLock();

        try {
            if (self::versionInTheDatabase() === self::DB_VERSION) {
                self::settleForThisRequest(true);

                return false;
            }
            if ($lockTaken === false) {
                // Not remembered for the rest of the request: Page Builder
                // does not start, so nothing asks again.
                throw new SchemaInstallInProgressException();
            }

            // A schema change is the scheduled point where the stored engine
            // answer is checked against the database again.
            self::forgetConfirmedTransactionalTables();

            // The migration below must never start on a stored answer. The
            // delete above can fail, so the read is forced instead of relying
            // on it.
            self::assertTransactionalWordPressTables(true);

            $ready = self::installForCurrentSite();
            self::settleForThisRequest($ready);
            if (!$ready) {
                throw new \RuntimeException(self::SCHEMA_NOT_READY);
            }

            return true;
        } finally {
            if ($lockTaken === true) {
                self::releaseSchemaLock();
            }
        }
    }

    private static function schemaIsSettledForThisRequest(): bool
    {
        $installed = get_option(self::OPTION_KEY, '');
        if ($installed === self::DB_VERSION) {
            return true;
        }

        $settled = self::$settledForThisRequest[self::optionsTable()] ?? null;
        if ($settled === null || $settled['version'] !== $installed) {
            return false;
        }
        if (!$settled['ready']) {
            throw new \RuntimeException(self::SCHEMA_NOT_READY); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The message is a private constant string.
        }

        return true;
    }

    private static function settleForThisRequest(bool $ready): void
    {
        self::$settledForThisRequest[self::optionsTable()] = [
            'version' => get_option(self::OPTION_KEY, ''),
            'ready' => $ready,
        ];
    }

    /**
     * Read the installed version from the options table itself.
     *
     * get_option() answers from what this request read before it took the
     * lock. Only the table shows what another request stored meanwhile.
     */
    private static function versionInTheDatabase(): mixed
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'prepare') || !method_exists($wpdb, 'get_var')) {
            return get_option(self::OPTION_KEY, '');
        }

        $optionsTable = self::optionsTable();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The option cache is what this read must not use; the table name is WordPress's own.
        return $wpdb->get_var(
            $wpdb->prepare(
                "SELECT option_value FROM {$optionsTable} WHERE option_name = %s LIMIT 1",
                self::OPTION_KEY,
            )
        );
    }

    /**
     * Take the schema lock without waiting.
     *
     * The lock is the database server's named lock, so it holds across PHP
     * processes and web servers, and the server frees it if the request dies.
     *
     * @return bool|null True when taken. False when another request holds it.
     *                   Null when the server cannot
     *                   take named locks; the install then runs without one,
     *                   as it did before the lock existed.
     */
    private static function acquireSchemaLock(): ?bool
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'prepare') || !method_exists($wpdb, 'get_var')) {
            return null;
        }

        // A server that refuses named locks answers with an error. That is
        // the "cannot take named locks" case below, not something to log on
        // every request.
        $errorsWereSuppressed = method_exists($wpdb, 'suppress_errors') ? $wpdb->suppress_errors() : null;
        try {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Named MySQL lock; there is no WordPress API for it.
            $result = $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT GET_LOCK(%s, 0)',
                    self::schemaLockName(),
                )
            );
        } finally {
            if ($errorsWereSuppressed !== null) {
                $wpdb->suppress_errors($errorsWereSuppressed);
            }
        }

        if ($result === '1' || $result === 1) {
            return true;
        }

        if ($result === '0' || $result === 0) {
            return false;
        }

        return null;
    }

    private static function releaseSchemaLock(): void
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'prepare') || !method_exists($wpdb, 'get_var')) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Named MySQL lock; there is no WordPress API for it.
        $wpdb->get_var(
            $wpdb->prepare(
                'SELECT RELEASE_LOCK(%s)',
                self::schemaLockName(),
            )
        );
    }

    /**
     * Named locks are shared by every database on the server, so the name
     * carries this site's database and table prefix. MySQL allows 64
     * characters.
     */
    private static function schemaLockName(): string
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $prefix = is_object($wpdb) && isset($wpdb->prefix) ? (string) $wpdb->prefix : '';
        $database = defined('DB_NAME') ? (string) constant('DB_NAME') : '';

        return 'upb_schema_' . md5($database . '|' . $prefix);
    }

    private static function optionsTable(): string
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (is_object($wpdb) && isset($wpdb->options)) {
            return (string) $wpdb->options;
        }

        return (is_object($wpdb) && isset($wpdb->prefix) ? (string) $wpdb->prefix : '') . 'options';
    }

    /**
     * Page Builder must not boot when WordPress source tables cannot honor
     * the row locks and rollbacks that protect source mutations.
     *
     * This checks the engines and nothing else: it never installs or changes
     * a table. A caller that only reports where the tables stand, such as a
     * settings screen, calls this and leaves the schema to ensureSchema().
     *
     * @param bool $readEnginesNow True asks the database, whatever is stored
     *                             and whatever this request has already read.
     *
     * @throws SourceTransactionsUnavailableException When a table does not use InnoDB.
     * @throws TableEngineUnreadableException When the database did not answer for a table.
     */
    public static function assertTransactionalWordPressTables(bool $readEnginesNow = false): void
    {
        global $wpdb;

        $tables = array_values(array_unique([
            isset($wpdb->posts) ? (string) $wpdb->posts : (string) $wpdb->prefix . 'posts',
            isset($wpdb->postmeta) ? (string) $wpdb->postmeta : (string) $wpdb->prefix . 'postmeta',
            isset($wpdb->options) ? (string) $wpdb->options : (string) $wpdb->prefix . 'options',
        ]));

        /*
         * The three engine reads run until they pass once; the answer is then
         * stored for exactly these tables and later requests skip the reads.
         * An engine changed outside WordPress is not seen here. It is seen by
         * the code that would depend on it: each repository reads the engines
         * of its own tables before its first transaction in a request,
         * refuses to write, and deletes the stored answer, so the next check
         * refuses as well.
         */
        if ($readEnginesNow) {
            // "Now" also means not from this request's earlier reads.
            self::$tableEngines = array_diff_key(self::$tableEngines, array_flip($tables));
        } elseif (self::storedAnswerCovers($tables)) {
            return;
        }

        foreach ($tables as $table) {
            $engine = self::tableEngine($table);
            if (strcasecmp($engine, 'InnoDB') === 0) {
                continue;
            }

            throw new SourceTransactionsUnavailableException(
                esc_html($table),
                esc_html($engine !== '' ? $engine : 'unknown'),
            );
        }

        try {
            self::$confirmedTables?->confirm($tables);
        } catch (\Throwable) {
            // The engines were read as transactional. A failed save only means
            // the next request reads them again.
        }
    }

    /**
     * @param string[] $tables
     */
    private static function storedAnswerCovers(array $tables): bool
    {
        try {
            return self::$confirmedTables?->tables() === $tables;
        } catch (\Throwable) {
            return false;
        }
    }

    private static function hasRequiredSchema(): bool
    {
        global $wpdb;

        $requiredColumns = [
            self::tableName() => [
                'id', 'page_id', 'position', 'name', 'html', 'css',
                'element_styles', 'created_at', 'updated_at',
            ],
            self::globalSectionsTableName() => [
                'id', 'global_part_id', 'position', 'name', 'html', 'css',
                'element_styles', 'created_at', 'updated_at',
            ],
            self::operationsTableName() => [
                'id', 'scope_type', 'scope_id', 'actor_user_id', 'operation', 'label',
                'before_payload', 'after_payload', 'created_at', 'undone_at',
            ],
            self::pageStateTableName() => [
                'page_id', 'draft_title', 'draft_slug', 'published_artifact_id',
                'published_source_snapshot_id', 'draft_resume_policy',
                'updated_by', 'updated_at', 'published_by', 'published_at',
            ],
            self::pageSourceSnapshotsTableName() => [
                'id', 'page_id', 'snapshot_version', 'source_revision_hash',
                'source_content_hash', 'page_generation', 'source_json', 'created_by', 'created_at',
            ],
            self::pageArtifactsTableName() => [
                'id', 'page_id', 'artifact_version', 'source_snapshot_id', 'source_revision_hash',
                'content_hash', 'dependency_hash', 'dependencies_json',
                'page_section_count', 'title', 'slug', 'shell_mode', 'html',
                'css', 'custom_javascript', 'assets_manifest_json',
                'static_safety_status', 'static_safety_report_json',
                'created_by', 'created_at',
            ],
        ];

        foreach ($requiredColumns as $table => $columns) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema read; must not be cached.
            $actualColumns = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', $table), 0);
            if (!is_array($actualColumns)) {
                return false;
            }

            $actual = array_fill_keys(array_map('strval', $actualColumns), true);
            foreach ($columns as $column) {
                if (!isset($actual[$column])) {
                    return false;
                }
            }

            if (strcasecmp(self::tableEngine($table), 'InnoDB') !== 0) {
                return false;
            }
        }

        return true;
    }

    private static function purgeOrphanedPageSourceRows(): bool
    {
        global $wpdb;

        $posts = $wpdb->posts;
        $sections = self::tableName();
        $operations = self::operationsTableName();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration.
        $sectionsDeleted = $wpdb->query($wpdb->prepare(
            'DELETE sections FROM %i AS sections
             LEFT JOIN %i AS posts ON posts.ID = sections.page_id
             WHERE posts.ID IS NULL',
            $sections,
            $posts,
        ));
        if ($sectionsDeleted === false) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration.
        return $wpdb->query($wpdb->prepare(
            "DELETE operations FROM %i AS operations
             LEFT JOIN %i AS posts ON posts.ID = operations.scope_id
             WHERE operations.scope_type = 'page' AND posts.ID IS NULL",
            $operations,
            $posts,
        )) !== false;
    }

    /**
     * dbDelta does not reliably convert an existing table's storage engine.
     * Source persistence relies on row locks and rollback, so a schema version
     * is complete only after every plugin-owned table is transactional.
     */
    private static function ensureTransactionalEngines(): void
    {
        global $wpdb;

        foreach (self::pluginTables() as $table) {
            if (strcasecmp(self::tableEngine($table), 'InnoDB') === 0) {
                continue;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema migration.
            $wpdb->query($wpdb->prepare('ALTER TABLE %i ENGINE=InnoDB', $table));
            // The ALTER can fail without throwing. Force the verification
            // read to observe the database instead of this request cache.
            unset(self::$tableEngines[$table]);
        }
    }

    /** @return string[] */
    private static function pluginTables(): array
    {
        return [
            self::tableName(),
            self::globalSectionsTableName(),
            self::operationsTableName(),
            self::pageStateTableName(),
            self::pageSourceSnapshotsTableName(),
            self::pageArtifactsTableName(),
        ];
    }

    /**
     * Existing editable work starts unpublished. INSERT IGNORE makes this safe
     * to retry without clearing a pointer created after the migration.
     */
    private static function initializeUnpublishedPageStates(): bool
    {
        global $wpdb;

        $postsTable = $wpdb->prefix . 'posts';
        $postmetaTable = $wpdb->prefix . 'postmeta';
        $sectionsTable = self::tableName();
        $pageStateTable = self::pageStateTableName();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration.
        $initialized = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO %i
                (page_id, draft_title, draft_slug, published_artifact_id, published_source_snapshot_id, draft_resume_policy, updated_by, updated_at, published_by, published_at)
             SELECT DISTINCT posts.ID, posts.post_title, posts.post_name, NULL, NULL, 'active', 0, CURRENT_TIMESTAMP, NULL, NULL
             FROM %i AS posts
             LEFT JOIN %i AS owned
               ON owned.post_id = posts.ID AND owned.meta_key = %s AND owned.meta_value = '1'
             LEFT JOIN %i AS sections ON sections.page_id = posts.ID
             WHERE posts.post_type = 'page'
               AND (owned.post_id IS NOT NULL OR sections.page_id IS NOT NULL)",
            $pageStateTable,
            $postsTable,
            $postmetaTable,
            WpPageOwnershipRepository::META_OWNED,
            $sectionsTable,
        ));

        return $initialized !== false;
    }

    private static function tableEngine(string $table): string
    {
        global $wpdb;

        if (array_key_exists($table, self::$tableEngines)) {
            return self::$tableEngines[$table];
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema read; must not be cached.
        $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS WHERE Name = %s', $table));

        // A query the database refused is not a table on another engine. It is
        // not remembered either, so the next check asks again.
        if (!is_object($status) && isset($wpdb->last_error) && trim((string) $wpdb->last_error) !== '') {
            throw new TableEngineUnreadableException(esc_html($table));
        }

        $engine = is_object($status) && isset($status->Engine) ? (string) $status->Engine : '';
        self::$tableEngines[$table] = $engine;

        return $engine;
    }
}
